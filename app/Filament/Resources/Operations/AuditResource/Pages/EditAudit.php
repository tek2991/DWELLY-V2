<?php

namespace App\Filament\Resources\Operations\AuditResource\Pages;

use App\Domain\Audit\Enums\AuditExtensionStatus;
use App\Domain\Audit\Models\Audit;
use App\Domain\Audit\Models\AuditExtensionRequest;
use App\Filament\Resources\Operations\AuditResource;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditAudit extends EditRecord
{
    protected static string $resource = AuditResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('inspect')
                ->label('Perform Inspection')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('primary')
                ->size('sm')
                ->visible(fn () => auth()->user()?->can('inspect', $this->getRecord()) ?? false)
                ->disabled(fn () => blank($this->getRecord()->inspector_id))
                ->tooltip(fn () => blank($this->getRecord()->inspector_id) ? 'Please assign an inspector before performing inspection.' : null)
                ->url(fn () => blank($this->getRecord()->inspector_id) ? null : AuditResource::getUrl('inspect', ['record' => $this->getRecord()])),

            Action::make('review')
                ->label('Open Review')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('warning')
                ->size('sm')
                ->visible(fn () => $this->getRecord()->canReview() && (auth()->user()?->can('review', $this->getRecord()) ?? false))
                ->url(fn () => AuditResource::getUrl('review', ['record' => $this->getRecord()])),

            static::makeApproveExtensionAction(fn () => $this->getRecord(), fn () => $this->refreshFormData(['recommended_date', 'recommended_days'])),
            static::makeRejectExtensionAction(fn () => $this->getRecord()),

            ActionGroup::make([
                static::makeRequestExtensionAction(fn () => $this->getRecord()),

                Action::make('pdfReport')
                    ->label('PDF Report')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->modalHeading(fn () => "Inspection Report - {$this->getRecord()->audit_number}")
                    ->modalWidth(\Filament\Support\Enums\Width::SevenExtraLarge)
                    ->modalContent(fn () => view('components.audit-report-modal', ['audit' => $this->getRecord()]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Actions\DeleteAction::make(),
            ])
                ->label('More')
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button()
                ->size('sm'),
        ];
    }

    public static function makeRequestExtensionAction(\Closure $resolveAudit): Action
    {
        return Action::make('requestExtension')
            ->label('Request Time Extension')
            ->icon('heroicon-o-clock')
            ->color('warning')
            ->visible(fn () => auth()->user()?->can('requestExtension', $resolveAudit()) ?? false)
            ->disabled(fn () => $resolveAudit()->extensionRequests()
                ->where('status', AuditExtensionStatus::PENDING)
                ->exists())
            ->tooltip(fn () => $resolveAudit()->extensionRequests()
                ->where('status', AuditExtensionStatus::PENDING)
                ->exists()
                ? 'An extension request is already pending manager review.'
                : 'Request additional days to complete this audit.')
            ->modalHeading('Request Audit Time Extension')
            ->form(function () use ($resolveAudit) {
                /** @var Audit $audit */
                $audit = $resolveAudit();

                return [
                    Placeholder::make('current_timeline_info')
                        ->label('Current Target')
                        ->content(function () use ($audit) {
                            $target = $audit->recommended_date
                                ? $audit->recommended_date->format('d M Y')
                                : ($audit->recommended_days ? "{$audit->recommended_days} day(s)" : 'Not Set');
                            $remaining = $audit->getDaysRemainingLabel();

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
                        ->placeholder('Explain why additional time is needed...')
                        ->rows(3)
                        ->required(),
                ];
            })
            ->action(function (array $data) use ($resolveAudit) {
                /** @var Audit $audit */
                $audit = $resolveAudit();

                abort_unless(
                    auth()->user()?->can('requestExtension', $audit) ?? false,
                    403,
                    'Unauthorized to request an audit time extension.'
                );

                if ($audit->extensionRequests()->where('status', AuditExtensionStatus::PENDING)->exists()) {
                    Notification::make()
                        ->title('Extension Already Pending')
                        ->body('There is already a pending extension request for this audit.')
                        ->warning()
                        ->send();

                    return;
                }

                $extraDays = (int) $data['requested_extra_days'];
                $currentDays = $audit->recommended_days;

                AuditExtensionRequest::create([
                    'branch_id' => $audit->branch_id,
                    'audit_id' => $audit->id,
                    'current_recommended_days' => $currentDays,
                    'requested_extra_days' => $extraDays,
                    'proposed_total_days' => ($currentDays ?? 0) + $extraDays,
                    'reason' => $data['reason'],
                    'status' => AuditExtensionStatus::PENDING,
                    'requested_by_id' => auth()->id(),
                ]);

                Notification::make()
                    ->title('Extension Request Submitted')
                    ->body("Requested +{$extraDays} day(s) for audit #{$audit->audit_number}. Awaiting manager approval.")
                    ->success()
                    ->send();
            });
    }

    public static function makeApproveExtensionAction(\Closure $resolveAudit, ?\Closure $afterApprove = null): Action
    {
        return Action::make('approveExtension')
            ->label('Approve Ext.')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->size('sm')
            ->visible(fn () => $resolveAudit()->extensionRequests()
                ->where('status', AuditExtensionStatus::PENDING)
                ->exists()
                && (auth()->user()?->can('reviewExtension', $resolveAudit()) ?? false))
            ->modalHeading('Approve Audit Time Extension')
            ->form(function () use ($resolveAudit) {
                /** @var Audit $audit */
                $audit = $resolveAudit();
                $pending = $audit->extensionRequests()
                    ->where('status', AuditExtensionStatus::PENDING)
                    ->first();

                return [
                    Placeholder::make('request_details')
                        ->label('Inspector Request')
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
            ->action(function (array $data) use ($resolveAudit, $afterApprove) {
                /** @var Audit $audit */
                $audit = $resolveAudit();

                abort_unless(
                    auth()->user()?->can('reviewExtension', $audit) ?? false,
                    403,
                    'Unauthorized to approve audit extension requests.'
                );

                $pending = $audit->extensionRequests()
                    ->where('status', AuditExtensionStatus::PENDING)
                    ->first();

                if (! $pending) {
                    Notification::make()
                        ->title('No Pending Extension')
                        ->warning()
                        ->send();

                    return;
                }

                $pending->approve(auth()->user(), (int) $data['approved_extra_days'], $data['review_notes'] ?? null);

                $fresh = $audit->fresh();
                $updatedTarget = $fresh->recommended_date
                    ? $fresh->recommended_date->format('d M Y')
                    : "{$fresh->recommended_days} days";

                Notification::make()
                    ->title('Extension Approved')
                    ->body("Target audit resolution updated to {$updatedTarget}.")
                    ->success()
                    ->send();

                if ($afterApprove) {
                    $afterApprove();
                }
            });
    }

    public static function makeRejectExtensionAction(\Closure $resolveAudit): Action
    {
        return Action::make('rejectExtension')
            ->label('Reject Ext.')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->size('sm')
            ->visible(fn () => $resolveAudit()->extensionRequests()
                ->where('status', AuditExtensionStatus::PENDING)
                ->exists()
                && (auth()->user()?->can('reviewExtension', $resolveAudit()) ?? false))
            ->modalHeading('Reject Audit Time Extension')
            ->form([
                Textarea::make('review_notes')
                    ->label('Reason for Rejection')
                    ->required()
                    ->rows(3),
            ])
            ->action(function (array $data) use ($resolveAudit) {
                /** @var Audit $audit */
                $audit = $resolveAudit();

                abort_unless(
                    auth()->user()?->can('reviewExtension', $audit) ?? false,
                    403,
                    'Unauthorized to reject audit extension requests.'
                );

                $pending = $audit->extensionRequests()
                    ->where('status', AuditExtensionStatus::PENDING)
                    ->first();

                if (! $pending) {
                    return;
                }

                $pending->reject(auth()->user(), $data['review_notes']);

                Notification::make()
                    ->title('Extension Rejected')
                    ->body("Extension request for audit #{$audit->audit_number} has been rejected.")
                    ->warning()
                    ->send();
            });
    }

    public function getSubheading(): string|\Illuminate\Support\HtmlString|null
    {
        $record = $this->getRecord();
        if (! $record) {
            return null;
        }

        return new \Illuminate\Support\HtmlString(
            view('components.audit-header', ['audit' => $record->loadMissing(['property', 'inspector'])])->render()
        );
    }
}
