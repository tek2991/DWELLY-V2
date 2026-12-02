<?php

namespace App\Domain\Mou\Services;

use App\Domain\Audit\Models\Audit;
use App\Domain\Audit\Services\AuditReviewService;
use App\Domain\Mou\Enums\MouType;
use App\Domain\Mou\Models\Mou;
use App\Domain\Opportunity\Enums\MouStatus;
use App\Domain\Opportunity\Enums\OpportunityStatus;
use App\Domain\Opportunity\Services\OpportunityWorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class MouWorkflowService
{
    public function __construct(
        protected MouReadinessService $readinessService
    ) {}

    protected function authorizeMouMutation(Mou $mou): void
    {
        if (! auth()->check()) {
            return;
        }

        $isAddendum = $mou->type && $mou->type !== MouType::ONBOARDING;
        if ($isAddendum && $mou->property && Gate::allows('manageFinancials', $mou->property)) {
            return;
        }

        Gate::authorize('update', $mou);
    }

    public function generatePdf(Mou $mou): void
    {
        $this->authorizeMouMutation($mou);

        $readiness = $this->readinessService->canGeneratePdf($mou);
        if (! $readiness['is_ready']) {
            throw new \Exception('Cannot generate PDF: '.implode(' ', $readiness['errors']));
        }

        // Increment version if a PDF is being regenerated
        if ($mou->hasMedia('draft_pdf')) {
            $mou->increment('version');
            $mou->refresh();
        }

        // Archive existing signed PDF if present
        if ($mou->hasMedia('signed_pdf')) {
            $signedMedia = $mou->getMedia('signed_pdf');
            foreach ($signedMedia as $media) {
                $media->update(['collection_name' => 'archived_signed_pdf']);
            }
        }

        // Render the real PDF using DomPDF
        if (! empty($mou->agreement_content)) {
            $compiledHtml = app(MouTemplateService::class)->compileForPdf($mou, $mou->agreement_content);
            $pdf = Pdf::loadView('pdf.mou_custom', [
                'mou' => $mou,
                'content' => $compiledHtml,
            ]);
        } else {
            $view = ($mou->type && $mou->type !== MouType::ONBOARDING)
                ? 'pdf.mou_addendum'
                : 'pdf.mou';

            $pdf = Pdf::loadView($view, ['mou' => $mou]);
        }

        $tempPath = sys_get_temp_dir().'/'.$mou->number.'-draft-v'.$mou->version.'.pdf';
        $pdf->save($tempPath);

        // Generate KYC Documents PDF
        $kycPdfService = app(MouPdfService::class);
        $kycContent = $kycPdfService->generateKycPdf($mou);

        if ($kycContent) {
            // Write KYC content to temp file for merging
            $kycTempPath = sys_get_temp_dir().'/kyc_'.uniqid().'.pdf';
            file_put_contents($kycTempPath, $kycContent);

            // Merge MOU and KYC using Ghostscript
            $mergedTempPath = sys_get_temp_dir().'/merged_'.uniqid().'.pdf';
            $cmd = 'gs -q -dNOPAUSE -dBATCH -sDEVICE=pdfwrite -sOutputFile='.escapeshellarg($mergedTempPath).' '.escapeshellarg($tempPath).' '.escapeshellarg($kycTempPath);
            exec($cmd, $output, $returnVar);

            if ($returnVar === 0 && file_exists($mergedTempPath)) {
                // Replace the original MOU with the merged one
                copy($mergedTempPath, $tempPath);
                unlink($mergedTempPath);
            } else {
                Log::error('Failed to merge MOU and KYC PDFs via Ghostscript. Return var: '.$returnVar);
            }

            unlink($kycTempPath);
        }

        $mou->addMedia($tempPath)
            ->withCustomProperties(['version' => $mou->version])
            ->toMediaCollection('draft_pdf');

        // Clean up the separate kyc_documents collection if it exists, since it's now appended
        $mou->clearMediaCollection('kyc_documents');

        $mou->update([
            'status' => MouStatus::PDF_GENERATED,
            'generated_by' => auth()->id(),
        ]);
    }

    public function markAsDownloaded(Mou $mou): void
    {
        if ($mou->status === MouStatus::PDF_GENERATED) {
            $mou->update(['status' => MouStatus::DOWNLOADED]);
        }
    }

    public function uploadSignedCopy(Mou $mou, string $filePath): void
    {
        $this->authorizeMouMutation($mou);

        $fullPath = Storage::disk(config('filament.default_filesystem_disk'))->path($filePath);

        if (! file_exists($fullPath)) {
            // Fallback just in case
            $fullPath = Storage::disk('public')->path($filePath);
        }

        $mou->addMedia($fullPath)->toMediaCollection('signed_pdf');
        $mou->update(['status' => MouStatus::SIGNED_COPY_UPLOADED]);

        if ($mou->opportunity) {
            $mou->opportunity->update([
                'status' => OpportunityStatus::MOU_SIGNED,
            ]);
        }
    }

    public function verify(Mou $mou): void
    {
        if (auth()->check()) {
            Gate::authorize('verify', $mou);
        }

        if ($mou->status !== MouStatus::SIGNED_COPY_UPLOADED) {
            throw new \Exception('Cannot verify. Signed copy must be uploaded first.');
        }

        $mou->update([
            'status' => MouStatus::VERIFIED,
            'verified_at' => now(),
            'verified_by' => auth()->id(),
        ]);

        if ($mou->type && $mou->type !== MouType::ONBOARDING) {
            app(PropertyUpdateMouService::class)->commitUpdateMou($mou);
        }

        // Permanently lock audits associated with the property upon verifying signed MOU
        if ($mou->property_id) {
            $audits = Audit::where('property_id', $mou->property_id)
                ->where('is_locked', false)
                ->get();
            $reviewService = app(AuditReviewService::class);
            foreach ($audits as $audit) {
                $reviewService->lockAudit($audit, auth()->user());
            }
        }
    }

    public function convert(Mou $mou): void
    {
        if (auth()->check()) {
            Gate::authorize('convert', $mou);
        }

        if ($mou->status !== MouStatus::VERIFIED) {
            throw new \Exception('MOU must be verified before conversion.');
        }

        $mou->update(['status' => MouStatus::CONVERTED]);

        if ($mou->opportunity) {
            $mou->opportunity->update([
                'status' => OpportunityStatus::CONVERTED,
            ]);
        }
    }

    public function archive(Mou $mou, ?string $reason = null): void
    {
        if (auth()->check()) {
            Gate::authorize('archive', $mou);
        }

        if ($mou->verified_at !== null || in_array($mou->status, [MouStatus::VERIFIED, MouStatus::CONVERTED, MouStatus::COMPLETED])) {
            throw new \Exception('Cannot archive MOU once the agreement has been verified.');
        }

        DB::transaction(function () use ($mou, $reason) {
            $mou->update([
                'status' => MouStatus::CANCELLED,
                'cancelled_at' => now(),
            ]);

            if ($mou->opportunity) {
                app(OpportunityWorkflowService::class)->closeLost(
                    $mou->opportunity,
                    $reason ?? 'MOU archived.'
                );
            }

            $mou->delete();
        });
    }
}
