<?php

namespace App\Filament\Resources\Operations\MaintenanceRequestResource\Pages;

use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Maintenance\Enums\MaintenanceExtensionStatus;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceClientQuote;
use App\Domain\Maintenance\Models\MaintenanceExtensionRequest;
use App\Filament\Resources\Billing\MaintenanceQuotationResource;
use App\Filament\Resources\Operations\AuditResource;
use App\Filament\Resources\Operations\MaintenanceRequestResource;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Schemas\MaintenanceRequestForm;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class EditMaintenanceRequest extends EditRecord
{
    protected static string $resource = MaintenanceRequestResource::class;

    public function getSubheading(): ?Htmlable
    {
        $status = $this->record->status ?? MaintenanceStatus::CREATED;
        $statusLabel = e($status->getLabel());

        $quoteBadge = '';
        if (auth()->user()?->can('viewAny', MaintenanceClientQuote::class) ?? false) {
            if (! $this->record->is_direct_vendor) {
                $quote = $this->record->currentClientQuote ?? $this->record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                if ($quote) {
                    if ($quote->status === 'approved') {
                        $quoteBadge = '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 600; background: rgba(16, 185, 129, 0.15); color: #047857; border: 1px solid rgba(16, 185, 129, 0.3);">✅ Quotation Approved</span>';
                    } elseif ($quote->status === 'rejected') {
                        $quoteBadge = '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 600; background: rgba(239, 68, 68, 0.15); color: #b91c1c; border: 1px solid rgba(239, 68, 68, 0.3);">❌ Quotation Rejected</span>';
                    } else {
                        $quoteBadge = '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 600; background: rgba(245, 158, 11, 0.15); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.3);">⏳ Quotation Approval Pending</span>';
                    }
                } elseif (filled($this->record->payer_type)) {
                    $quoteBadge = '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 600; background: rgba(37, 99, 235, 0.15); color: #1e40af; border: 1px solid rgba(37, 99, 235, 0.3);">📝 Quotation Required</span>';
                }
            } else {
                $quoteBadge = '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 600; background: rgba(100, 116, 139, 0.15); color: #334155; border: 1px solid rgba(100, 116, 139, 0.3);">🛠 Direct Repair Route</span>';
            }
        }

        $lockedBadge = '';
        if ($this->record->isLocked()) {
            $lockedBadge = '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 600; background: rgba(128, 128, 128, 0.15); color: #374151; border: 1px solid rgba(128, 128, 128, 0.3);">🔒 Ticket Locked</span>';
        }

        return new HtmlString(
            '<div style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; color: #6b7280; margin-top: 0.25rem; flex-wrap: wrap;">'.
            '<span>Status: <strong style="color: inherit; font-weight: 700;">'.$statusLabel.'</strong></span>'.
            ($quoteBadge ? '<span style="color: #cbd5e1;">&bull;</span>'.$quoteBadge : '').
            ($lockedBadge ? '<span style="color: #cbd5e1;">&bull;</span>'.$lockedBadge : '').
            '</div>'
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openFinancialWorkflow')
                ->label('Quotations')
                ->icon('heroicon-o-calculator')
                ->color('indigo')
                ->size('sm')
                ->visible(function () {
                    if ($this->record->is_direct_vendor) {
                        return false;
                    }
                    $quote = $this->record->currentClientQuote ?? $this->record->clientQuotes()->where('status', '!=', 'archived')->first();

                    return (bool) $quote && (auth()->user()?->can('update', $quote) ?? false);
                })
                ->url(fn () => MaintenanceQuotationResource::getUrl('edit', ['record' => $this->record->currentClientQuote ?? $this->record->clientQuotes()->where('status', '!=', 'archived')->first()]))
                ->openUrlInNewTab(),

            Action::make('createFinancialWorkflow')
                ->label('Prepare Quotation')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->size('sm')
                ->visible(fn () => ! $this->record->is_direct_vendor
                    && ! ($this->record->currentClientQuote ?? $this->record->clientQuotes()->where('status', '!=', 'archived')->first())
                    && (auth()->user()?->can('create', MaintenanceClientQuote::class) ?? false))
                ->disabled(fn () => blank($this->record->payer_type))
                ->tooltip(fn () => blank($this->record->payer_type) ? 'Please select Who Pays? in the form first.' : 'Launch quotation job in Maintenance & Field Ops')
                ->requiresConfirmation()
                ->modalHeading('Initialize Financial Quotation & Settlement')
                ->modalDescription('This will create a formal quotation & multi-vendor settlement job for this ticket and open the quotation workspace.')
                ->modalIcon('heroicon-o-calculator')
                ->modalSubmitActionLabel('Yes, Prepare Quotation')
                ->action(function () {
                    abort_unless(
                        auth()->user()?->can('create', MaintenanceClientQuote::class) ?? false,
                        403,
                        'Unauthorized to create maintenance quotations.'
                    );

                    $quote = MaintenanceClientQuote::create([
                        'maintenance_request_id' => $this->record->id,
                        'quote_number' => MaintenanceClientQuote::generateQuoteNumber(),
                        'status' => 'draft',
                        'total_amount' => 0.00,
                        'owner_amount' => 0.00,
                        'tenant_amount' => 0.00,
                        'dwelly_amount' => 0.00,
                    ]);

                    $this->record->update([
                        'current_client_quote_id' => $quote->id,
                        'status' => in_array($this->record->status, [MaintenanceStatus::DRAFT, MaintenanceStatus::CREATED, MaintenanceStatus::REPAIR_ITEMS_ADDED])
                            ? MaintenanceStatus::VENDOR_QUOTES_COLLECTION
                            : $this->record->status,
                    ]);

                    Notification::make()
                        ->title('Quotation Job Created')
                        ->body("Created Quotation #{$quote->quote_number} for ticket #{$this->record->ticket_number}.")
                        ->success()
                        ->send();

                    return redirect(MaintenanceQuotationResource::getUrl('edit', ['record' => $quote]));
                }),

            Action::make('startRepair')
                ->label('Start Repair')
                ->icon('heroicon-o-play')
                ->color('success')
                ->size('sm')
                ->visible(function () {
                    return in_array($this->record->status, [
                        MaintenanceStatus::CREATED,
                        MaintenanceStatus::REPAIR_ITEMS_ADDED,
                        MaintenanceStatus::VENDOR_ASSIGNED,
                        MaintenanceStatus::QUOTATION_APPROVED,
                        MaintenanceStatus::WORK_ORDER_ISSUED,
                    ]) && (auth()->user()?->can('superviseRepair', $this->record) ?? false);
                })
                ->disabled(function () {
                    if (blank($this->record->payer_type)) {
                        return true;
                    }

                    if ($this->record->is_direct_vendor) {
                        return ! in_array($this->record->status, [
                            MaintenanceStatus::CREATED,
                            MaintenanceStatus::REPAIR_ITEMS_ADDED,
                            MaintenanceStatus::VENDOR_ASSIGNED,
                        ]);
                    }

                    // Dwelly-coordinated route: disabled if quotation is not officially approved or work order is not issued
                    $quote = $this->record->currentClientQuote ?? $this->record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                    if (! $quote) {
                        return true;
                    }

                    if (empty($quote->awarded_vendor_quote_ids)) {
                        return true;
                    }

                    if (! $this->record->payer_type?->isDwellyAbsorbed() && $quote->status !== 'approved') {
                        return true;
                    }

                    return false;
                })
                ->tooltip(function () {
                    if (blank($this->record->payer_type)) {
                        return 'Select financial responsibility (Who Pays?) in the form first.';
                    }

                    if (! $this->record->is_direct_vendor) {
                        $quote = $this->record->currentClientQuote ?? $this->record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                        if (! $quote) {
                            return 'Quotation required: Prepare quotation and issue work orders before proceeding with repair.';
                        }
                        if (! $this->record->payer_type?->isDwellyAbsorbed() && $quote->status !== 'approved') {
                            return 'Quotation Approval Pending: Client must approve pricing before physical repairs can start.';
                        }
                        if (empty($quote->awarded_vendor_quote_ids)) {
                            return 'Work Order Required: Please award winning vendor quote(s) and issue Work Orders in the Quotation page before proceeding with repair.';
                        }
                    }

                    return 'Authorize & commence on-site physical repairs.';
                })
                ->requiresConfirmation()
                ->modalHeading('Authorize & Start On-Site Repairs')
                ->modalDescription(function () {
                    $ticketNumber = $this->record->ticket_number;
                    $payer = $this->record->payer_type?->getLabel() ?? ucfirst((string) $this->record->payer_type);

                    return "Confirm that technicians are authorized to commence on-site repair work for ticket #{$ticketNumber}. Financial responsibility: {$payer}.";
                })
                ->modalIcon('heroicon-o-play')
                ->modalSubmitActionLabel('Yes, Proceed with Repair')
                ->action(function () {
                    abort_unless(
                        auth()->user()?->can('superviseRepair', $this->record) ?? false,
                        403,
                        'Unauthorized to authorize or start repair work.'
                    );

                    if (! $this->record->is_direct_vendor) {
                        $quote = $this->record->currentClientQuote ?? $this->record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                        $isDwellyAbsorbed = (bool) $this->record->payer_type?->isDwellyAbsorbed();
                        if (! $quote || (! $isDwellyAbsorbed && $quote->status !== 'approved') || empty($quote->awarded_vendor_quote_ids)) {
                            Notification::make()
                                ->title('Work Order Required')
                                ->body('Work order must be awarded to at least one vendor quote in the quotation record before proceeding with repairs.')
                                ->warning()
                                ->persistent()
                                ->send();

                            return;
                        }
                    }

                    if (! $this->record->canTransitionTo(MaintenanceStatus::IN_PROGRESS)) {
                        Notification::make()
                            ->title('Invalid Status Transition')
                            ->body("Cannot transition ticket #{$this->record->ticket_number} from {$this->record->status?->getLabel()} to Repair In Progress.")
                            ->danger()
                            ->send();

                        return;
                    }

                    $this->record->update([
                        'status' => MaintenanceStatus::IN_PROGRESS,
                    ]);

                    Notification::make()
                        ->title('Repairs In Progress')
                        ->body("Ticket #{$this->record->ticket_number} marked as In Progress.")
                        ->success()
                        ->send();

                    $this->refreshFormData(['status']);
                }),

            ActionGroup::make([
                Action::make('requestExtension')
                    ->label('Request Time Extension')
                    ->icon('heroicon-o-clock')
                    ->color('warning')
                    ->visible(fn () => ! in_array($this->record->status, [
                        MaintenanceStatus::RESOLVED,
                        MaintenanceStatus::CLOSED,
                        MaintenanceStatus::CANCELLED,
                    ]) && (auth()->user()?->can('requestExtension', $this->record) ?? false))
                    ->disabled(fn () => $this->record->extensionRequests()
                        ->where('status', MaintenanceExtensionStatus::PENDING)
                        ->exists())
                    ->tooltip(fn () => $this->record->extensionRequests()
                        ->where('status', MaintenanceExtensionStatus::PENDING)
                        ->exists()
                        ? 'An extension request is already pending manager review.'
                        : 'Request additional days to complete this maintenance ticket.')
                    ->modalHeading('Request Resolution Time Extension')
                    ->form(fn () => [
                        Placeholder::make('current_timeline_info')
                            ->label('Current Target')
                            ->content(function () {
                                $target = $this->record->recommended_date
                                    ? $this->record->recommended_date->format('d M Y')
                                    : ($this->record->recommended_days ? "{$this->record->recommended_days} day(s)" : 'Not Set');
                                $remaining = $this->record->getDaysRemainingLabel();

                                return "{$target} ({$remaining})";
                            }),
                        TextInput::make('requested_extra_days')
                            ->label('Additional Days Requested')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(90)
                            ->suffix('days')
                            ->required(),
                        Textarea::make('reason')
                            ->label('Reason for Extension')
                            ->placeholder('Explain why additional time is needed (e.g. spare parts delay, vendor availability, tenant access)...')
                            ->rows(3)
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        abort_unless(
                            auth()->user()?->can('requestExtension', $this->record) ?? false,
                            403,
                            'Unauthorized to request a time extension.'
                        );

                        if ($this->record->extensionRequests()->where('status', MaintenanceExtensionStatus::PENDING)->exists()) {
                            Notification::make()
                                ->title('Extension Already Pending')
                                ->body('There is already a pending extension request for this ticket.')
                                ->warning()
                                ->send();

                            return;
                        }

                        $extraDays = (int) $data['requested_extra_days'];
                        $currentDays = $this->record->recommended_days;

                        MaintenanceExtensionRequest::create([
                            'branch_id' => $this->record->branch_id,
                            'maintenance_request_id' => $this->record->id,
                            'current_recommended_days' => $currentDays,
                            'requested_extra_days' => $extraDays,
                            'proposed_total_days' => ($currentDays ?? 0) + $extraDays,
                            'reason' => $data['reason'],
                            'status' => MaintenanceExtensionStatus::PENDING,
                            'requested_by_id' => auth()->id(),
                        ]);

                        Notification::make()
                            ->title('Extension Request Submitted')
                            ->body("Requested +{$extraDays} day(s) for ticket #{$this->record->ticket_number}. Awaiting manager approval.")
                            ->success()
                            ->send();
                    }),

                Action::make('viewAudit')
                    ->label(fn () => $this->record->triggeredAudit ? ('View Audit #'.$this->record->triggeredAudit->audit_number) : 'View Verification Audit')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('info')
                    ->visible(fn () => filled($this->record->triggered_audit_id)
                        && (bool) $this->record->triggeredAudit
                        && (auth()->user()?->can('inspect', $this->record->triggeredAudit) ?? false))
                    ->url(fn () => AuditResource::getUrl('inspect', ['record' => $this->record->triggeredAudit]))
                    ->openUrlInNewTab(),

                Action::make('closeTicket')
                    ->label('Close Ticket')
                    ->icon('heroicon-o-lock-closed')
                    ->color(fn () => $this->record->isWorkCompleted() ? 'success' : 'gray')
                    ->disabled(fn () => ! $this->record->isWorkCompleted())
                    ->tooltip(fn () => ! $this->record->isWorkCompleted()
                        ? 'Work must be marked completed with client acceptance before closing this ticket.'
                        : 'Close this completed maintenance ticket.')
                    ->visible(fn () => ! in_array($this->record->status, [MaintenanceStatus::CLOSED, MaintenanceStatus::CANCELLED])
                        && (auth()->user()?->can('signOff', $this->record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Close Maintenance Ticket')
                    ->modalDescription('Confirm that on-site repairs are verified, client acceptance is recorded, and the ticket is ready to be closed.')
                    ->action(function () {
                        $record = $this->getRecord();
                        abort_unless(
                            auth()->user()?->can('signOff', $record) ?? false,
                            403,
                            'Unauthorized to sign off or close maintenance tickets.'
                        );

                        $audit = $record->triggeredAudit;

                        // If an optional audit was initiated, ensure it is approved before closing
                        if ($audit && (! in_array($audit->status?->value ?? (string) $audit->status, ['approved', 'completed']) && ! $audit->is_locked)) {
                            Notification::make()
                                ->title('Audit Verification Incomplete')
                                ->body('The linked post-repair verification audit is currently in progress. Please approve or complete the audit before closing.')
                                ->warning()
                                ->persistent()
                                ->send();

                            return;
                        }

                        // Permanently lock the audit if present
                        if ($audit && ! $audit->is_locked) {
                            $audit->update([
                                'status' => AuditStatus::APPROVED,
                                'is_locked' => true,
                                'locked_at' => now(),
                                'locked_by_id' => auth()->id(),
                            ]);
                        }

                        $record->update([
                            'status' => MaintenanceStatus::CLOSED,
                            'resolved_at' => $record->resolved_at ?? now(),
                            'completed_at' => $record->completed_at ?? now(),
                        ]);

                        $auditMsg = $audit ? " and Verification Audit #{$audit->audit_number} is locked." : '.';

                        Notification::make()
                            ->title('Ticket Closed')
                            ->body("Maintenance ticket #{$record->ticket_number} has been closed successfully{$auditMsg}")
                            ->success()
                            ->send();

                        $this->refreshFormData(['status']);
                    }),
            ])
                ->label('More')
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button()
                ->size('sm'),

            Action::make('approveExtension')
                ->label('Approve Ext.')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->size('sm')
                ->visible(fn () => $this->record->extensionRequests()
                    ->where('status', MaintenanceExtensionStatus::PENDING)
                    ->exists()
                    && (auth()->user()?->can('reviewExtension', $this->record) ?? false))
                ->modalHeading('Approve Resolution Time Extension')
                ->form(function () {
                    $pending = $this->record->extensionRequests()
                        ->where('status', MaintenanceExtensionStatus::PENDING)
                        ->first();

                    return [
                        Placeholder::make('request_details')
                            ->label('Executive Request')
                            ->content(fn () => $pending
                                ? "Requested by {$pending->requestedBy?->name} (+{$pending->requested_extra_days} days): {$pending->reason}"
                                : 'No pending request'),
                        TextInput::make('approved_extra_days')
                            ->label('Approved Extra Days')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(90)
                            ->suffix('days')
                            ->default($pending?->requested_extra_days ?? 1)
                            ->required(),
                        Textarea::make('review_notes')
                            ->label('Manager Notes (Optional)')
                            ->rows(2),
                    ];
                })
                ->action(function (array $data) {
                    abort_unless(
                        auth()->user()?->can('reviewExtension', $this->record) ?? false,
                        403,
                        'Unauthorized to approve extension requests.'
                    );

                    $pending = $this->record->extensionRequests()
                        ->where('status', MaintenanceExtensionStatus::PENDING)
                        ->first();

                    if (! $pending) {
                        Notification::make()
                            ->title('No Pending Extension')
                            ->warning()
                            ->send();

                        return;
                    }

                    $pending->approve(auth()->user(), (int) $data['approved_extra_days'], $data['review_notes'] ?? null);

                    $fresh = $this->record->fresh();
                    $updatedTarget = $fresh->recommended_date
                        ? $fresh->recommended_date->format('d M Y')
                        : "{$fresh->recommended_days} days";

                    Notification::make()
                        ->title('Extension Approved')
                        ->body("Target resolution updated to {$updatedTarget}.")
                        ->success()
                        ->send();

                    $this->refreshFormData(['recommended_date', 'recommended_days']);
                }),

            Action::make('rejectExtension')
                ->label('Reject Ext.')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->size('sm')
                ->visible(fn () => $this->record->extensionRequests()
                    ->where('status', MaintenanceExtensionStatus::PENDING)
                    ->exists()
                    && (auth()->user()?->can('reviewExtension', $this->record) ?? false))
                ->modalHeading('Reject Resolution Time Extension')
                ->form([
                    Textarea::make('review_notes')
                        ->label('Reason for Rejection')
                        ->required()
                        ->rows(3),
                ])
                ->action(function (array $data) {
                    abort_unless(
                        auth()->user()?->can('reviewExtension', $this->record) ?? false,
                        403,
                        'Unauthorized to reject extension requests.'
                    );

                    $pending = $this->record->extensionRequests()
                        ->where('status', MaintenanceExtensionStatus::PENDING)
                        ->first();

                    if (! $pending) {
                        return;
                    }

                    $pending->reject(auth()->user(), $data['review_notes']);

                    Notification::make()
                        ->title('Extension Rejected')
                        ->body("Extension request for ticket #{$this->record->ticket_number} has been rejected.")
                        ->warning()
                        ->send();
                }),

            MaintenanceRequestResource::getRecordPaymentAction('recordPaymentHeader', $this->record),
        ];
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Ticket Overview';
    }

    public function getContentTabIcon(): ?string
    {
        return 'heroicon-o-information-circle';
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->visible(fn () => ! MaintenanceRequestForm::isOverviewReadOnlyForCurrentUser());
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (MaintenanceRequestForm::isOverviewReadOnlyForCurrentUser()) {
            return $record;
        }

        if (! (auth()->user()?->can('attributeFault', $record) ?? false)) {
            unset($data['payer_type'], $data['is_direct_vendor']);
        }

        $record->update($data);

        return $record;
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
