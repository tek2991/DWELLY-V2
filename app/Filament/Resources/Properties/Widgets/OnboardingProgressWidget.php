<?php

namespace App\Filament\Resources\Properties\Widgets;

use App\Domain\Property\Services\PropertyOnboardingValidator;
use App\Filament\Resources\Properties\PropertyResource;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;

class OnboardingProgressWidget extends Widget implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    protected string $view = 'filament.resources.properties.pages.onboarding-dashboard';

    public ?Model $record = null;

    protected int|string|array $columnSpan = 'full';

    protected $listeners = [
        'refresh-onboarding-progress' => 'refreshProgress',
        'refresh-page' => 'refreshProgress',
        'refreshOnboardingProgress' => 'refreshProgress',
        'updateRelationManagerList' => 'refreshProgress',
        'saved' => 'refreshProgress',
    ];

    #[On('refresh-onboarding-progress')]
    #[On('refresh-page')]
    #[On('refreshOnboardingProgress')]
    #[On('updateRelationManagerList')]
    #[On('saved')]
    public function refreshProgress(): void
    {
        if ($this->record) {
            $this->record = $this->record->fresh(['rooms', 'inventories.inventoryType', 'furnishingType', 'photos', 'utilities', 'pricingVersions', 'establishments', 'onboardingProject']);
        }
    }

    public function canUserReview(): bool
    {
        $user = auth()->user();
        if (! $user || ! $this->record) {
            return false;
        }

        return $user->can('review', $this->record);
    }

    public function canUserActivate(): bool
    {
        $user = auth()->user();
        if (! $user || ! $this->record) {
            return false;
        }

        return $user->can('activate', $this->record);
    }

    public function submitForReviewAction(): Action
    {
        return Action::make('submitForReview')
            ->label('Submit for Review')
            ->icon('heroicon-o-paper-airplane')
            ->color('primary')
            ->visible(fn (): bool => (bool) $this->record && (auth()->user()?->can('update', $this->record) ?? false))
            ->authorize(fn (): bool => (bool) $this->record && (auth()->user()?->can('update', $this->record) ?? false))
            ->requiresConfirmation()
            ->modalHeading('Submit for Operations Review')
            ->modalDescription('Are you sure all operational onboarding checklist steps are complete and ready for operations review?')
            ->modalIcon('heroicon-o-paper-airplane')
            ->modalSubmitActionLabel('Yes, Submit for Review')
            ->disabled(function (): bool {
                if (! $this->record) {
                    return true;
                }

                $validationData = app(PropertyOnboardingValidator::class)->validate($this->record);
                $status = $this->record->onboardingProject?->status;

                return ! ($validationData['is_operationally_ready'] ?? false) || in_array($status, ['Pending Review', 'Activated']);
            })
            ->action(function () {
                if (! $this->record) {
                    return;
                }

                Gate::authorize('update', $this->record);

                $validationData = app(PropertyOnboardingValidator::class)->validate($this->record);
                if (! ($validationData['is_operationally_ready'] ?? false)) {
                    Notification::make()
                        ->danger()
                        ->title('Operational Setup Incomplete')
                        ->body('Complete all operational checklist steps before submitting for review.')
                        ->send();

                    return;
                }

                $this->record->onboardingProject()->update([
                    'status' => 'Pending Review',
                    'submitted_at' => now(),
                ]);

                activity()
                    ->performedOn($this->record)
                    ->causedBy(auth()->user())
                    ->log('Onboarding: Submitted for Operations Review');

                $this->record->refresh();

                Notification::make()
                    ->success()
                    ->title('Submitted for Review')
                    ->body('Onboarding checklist submitted. Awaiting Operations Manager review and website pricing confirmation.')
                    ->send();
            });
    }

    public function activatePropertyAction(): Action
    {
        return Action::make('activateProperty')
            ->label('Approve & Activate Property')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (): bool => $this->canUserActivate())
            ->authorize(fn (): bool => $this->canUserActivate())
            ->requiresConfirmation()
            ->modalHeading('Approve & Activate Property')
            ->modalDescription('Are you sure you want to approve and activate this property? It will be marked as Vacant and available for operations.')
            ->modalIcon('heroicon-o-check-badge')
            ->modalSubmitActionLabel('Yes, Approve & Activate')
            ->disabled(function (): bool {
                if (! $this->record) {
                    return true;
                }

                if ($this->record->onboardingProject?->status === 'Activated') {
                    return true;
                }

                $validationData = app(PropertyOnboardingValidator::class)->validate($this->record);

                return ! ($validationData['is_ready'] ?? false);
            })
            ->action(function () {
                if (! $this->record) {
                    return;
                }

                Gate::authorize('activate', $this->record);

                $validationData = app(PropertyOnboardingValidator::class)->validate($this->record);
                if (! ($validationData['is_ready'] ?? false)) {
                    Notification::make()
                        ->danger()
                        ->title('Cannot Activate Property')
                        ->body('All 7 onboarding steps—including Website Pricing (Pricing Versions)—must be completed before activation.')
                        ->send();

                    return;
                }

                $this->record->onboardingProject()->update([
                    'status' => 'Activated',
                    'reviewer_id' => auth()->id(),
                    'reviewed_at' => now(),
                ]);

                $this->record->update([
                    'status' => 'Vacant',
                ]);

                activity()
                    ->performedOn($this->record)
                    ->causedBy(auth()->user())
                    ->log('Onboarding: Approved & Activated Property (Status updated to Vacant)');

                Notification::make()
                    ->success()
                    ->title('Property Activated')
                    ->body('All onboarding steps approved. Property is now Vacant.')
                    ->send();

                $this->redirect(PropertyResource::getUrl('index'));
            });
    }

    public function requestChangesAction(): Action
    {
        return Action::make('requestChanges')
            ->label('Request Changes')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (): bool => $this->canUserReview())
            ->authorize(fn (): bool => $this->canUserReview())
            ->modalHeading('Request Onboarding Revisions')
            ->modalDescription('Provide feedback describing what needs correction before property activation.')
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->form([
                Textarea::make('review_notes')
                    ->label('Revision Notes / Feedback')
                    ->placeholder('Specify missing photos, incorrect utility data, or missing documents...')
                    ->required()
                    ->rows(3),
            ])
            ->action(function (array $data) {
                if (! $this->record) {
                    return;
                }

                Gate::authorize('review', $this->record);

                $reviewNotes = $data['review_notes'] ?? '';

                $this->record->onboardingProject()->update([
                    'status' => 'Changes Requested',
                    'review_notes' => $reviewNotes,
                    'reviewer_id' => auth()->id(),
                    'reviewed_at' => now(),
                ]);

                activity()
                    ->performedOn($this->record)
                    ->causedBy(auth()->user())
                    ->withProperties(['review_notes' => $reviewNotes])
                    ->log('Onboarding: Revisions Requested — Feedback: '.$reviewNotes);

                $this->record->refresh();

                Notification::make()
                    ->warning()
                    ->title('Revisions Requested')
                    ->body('Onboarding status updated to Changes Requested. Feedback sent to team.')
                    ->send();
            });
    }
}
