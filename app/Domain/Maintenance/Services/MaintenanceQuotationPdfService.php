<?php

namespace App\Domain\Maintenance\Services;

use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceClientQuote;
use Barryvdh\DomPDF\Facade\Pdf;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MaintenanceQuotationPdfService
{
    public function generatePdf(MaintenanceClientQuote $quote): Media
    {
        $quote->refresh();
        $quote->loadMissing(['maintenanceRequest.property', 'maintenanceRequest.owner', 'maintenanceRequest.tenant', 'items']);

        if ($quote->items()->count() === 0) {
            throw new \Exception("Cannot generate quotation PDF: At least one quotation line item is required.");
        }

        // Recalculate financial totals (subtotal, margin, tax, grand total)
        $quote->recalculateTotals();
        $quote->refresh();

        // If a PDF already exists, increment version for revision history
        if ($quote->hasMedia('generated_quote_pdf')) {
            $quote->increment('version');
            $quote->refresh();
        }

        $pdf = Pdf::loadView('pdf.maintenance_quotation', [
            'quote' => $quote,
            'ticket' => $quote->maintenanceRequest,
        ]);

        $tempFileName = $quote->quote_number . '-v' . $quote->version . '.pdf';
        $tempPath = sys_get_temp_dir() . '/' . $tempFileName;
        $pdf->save($tempPath);

        $media = $quote->addMedia($tempPath)
            ->withCustomProperties([
                'version' => $quote->version,
                'generated_at' => now()->toDateTimeString(),
                'generated_by' => auth()->id(),
                'generated_by_name' => auth()->user()?->name ?? 'System',
                'total_amount' => (float) $quote->total_amount,
            ])
            ->toMediaCollection('generated_quote_pdf');

        $quote->update([
            'generated_at' => now(),
            'status' => $quote->status === 'draft' ? 'pending_approval' : $quote->status,
        ]);

        if ($quote->maintenanceRequest) {
            $request = $quote->maintenanceRequest;
            $updateRequestData = [
                'quotation_amount' => $quote->total_amount,
            ];
            if (in_array($request->status, [
                MaintenanceStatus::DRAFT,
                MaintenanceStatus::CREATED,
                MaintenanceStatus::REPAIR_ITEMS_ADDED,
                MaintenanceStatus::VENDOR_ASSIGNED,
                MaintenanceStatus::VENDOR_QUOTES_COLLECTION,
                MaintenanceStatus::QUOTED,
            ])) {
                $updateRequestData['status'] = MaintenanceStatus::QUOTATION_PENDING;
            }
            $request->update($updateRequestData);
            $request->syncQuotationTotals();
        }

        return $media;
    }
}
