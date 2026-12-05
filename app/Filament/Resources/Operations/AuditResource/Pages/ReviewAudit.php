<?php

namespace App\Filament\Resources\Operations\AuditResource\Pages;

use App\Filament\Resources\Operations\AuditResource;
use App\Domain\Audit\Models\Audit;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Filament\Actions\Action;

class ReviewAudit extends Page
{
    protected static string $resource = AuditResource::class;

    protected string $view = 'filament.resources.operations.audit-resource.pages.review-audit';

    public Audit $record;

    public function mount(Audit $record): void
    {
        abort_unless(auth()->user()?->can('review', $record) ?? false, 403);

        $this->record = $record->load('categories.items.evidence', 'reviewer', 'inspector', 'completedBy', 'property');
        
        // Let's use the service to make sure if we need to set in review, we do it properly
        app(\App\Domain\Audit\Services\AuditReviewService::class)->evaluateWorkflowState($this->record);
    }

    public function getTitle(): string | Htmlable
    {
        return 'Review Audit: ' . ($this->record->audit_number ?? $this->record->property?->code ?? $this->record->id);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdfReport')
                ->label('PDF Report')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->modalHeading(fn () => "Inspection Report - {$this->record->audit_number}")
                ->modalWidth(\Filament\Support\Enums\Width::SevenExtraLarge)
                ->modalContent(fn () => view('components.audit-report-modal', ['audit' => $this->record]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),

            Action::make('backToInspection')
                ->label('Inspection Page')
                ->color('gray')
                ->icon('heroicon-o-clipboard-document-list')
                ->visible(fn (): bool => auth()->user()?->can('inspect', $this->record) ?? false)
                ->url(fn () => AuditResource::getUrl('inspect', ['record' => $this->record])),
        ];
    }
}
