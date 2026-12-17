<?php

namespace App\Filament\Resources\Properties\RelationManagers\Traits;

use App\Domain\Property\Models\Property;
use App\Domain\Property\Services\PropertyChangeRequestService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

trait StagesPropertyRelationChanges
{
    protected function requiresApprovalForOwner(): bool
    {
        $owner = $this->getOwnerRecord();
        if (! $owner instanceof Property) {
            return false;
        }

        return app(PropertyChangeRequestService::class)->requiresApproval($owner, auth()->user());
    }

    protected function stageRelationChange(
        string $action,
        ?Model $record,
        array $data = [],
        ?string $summary = null,
    ): bool {
        $owner = $this->getOwnerRecord();
        $user = auth()->user();

        if (! $owner instanceof Property || ! $user) {
            return false;
        }

        $changeRequest = app(PropertyChangeRequestService::class)->stageRelationChange(
            property: $owner,
            targetType: static::$relationship,
            action: $action,
            targetRecord: $record,
            proposedData: $data,
            requester: $user,
            summary: $summary,
        );

        return $changeRequest !== null;
    }

    protected function configureCreateAction(CreateAction $action): CreateAction
    {
        return $action
            ->using(function (array $data): Model {
                $relation = $this->getRelationship();

                if ($this->requiresApprovalForOwner()) {
                    $this->stageRelationChange('create', null, $data);

                    return $relation->make($data);
                }

                return $relation->create($data);
            })
            ->successNotificationTitle(fn (): string => $this->requiresApprovalForOwner()
                ? 'Addition submitted for approval'
                : 'Created');
    }

    protected function configureEditAction(EditAction $action): EditAction
    {
        return $action
            ->using(function (Model $record, array $data): Model {
                if ($this->requiresApprovalForOwner()) {
                    $this->stageRelationChange('update', $record, $data);

                    return $record;
                }

                $record->update($data);

                return $record;
            })
            ->successNotificationTitle(fn (): string => $this->requiresApprovalForOwner()
                ? 'Edit submitted for approval'
                : 'Saved');
    }

    protected function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->using(function (Model $record): bool {
                if ($this->requiresApprovalForOwner()) {
                    $this->stageRelationChange('delete', $record);

                    return true;
                }

                return (bool) $record->delete();
            })
            ->successNotificationTitle(fn (): string => $this->requiresApprovalForOwner()
                ? 'Deletion submitted for approval'
                : 'Deleted');
    }

    protected function configureDeleteBulkAction(DeleteBulkAction $action): DeleteBulkAction
    {
        return $action
            ->using(function (Collection $records): void {
                if ($this->requiresApprovalForOwner()) {
                    foreach ($records as $record) {
                        $this->stageRelationChange('delete', $record);
                    }

                    return;
                }

                $records->each->delete();
            })
            ->successNotificationTitle(fn (): string => $this->requiresApprovalForOwner()
                ? 'Deletions submitted for approval'
                : 'Deleted');
    }

    protected function handleToggleColumnUpdate(Model $record, string $column, bool $state): void
    {
        if ($this->requiresApprovalForOwner()) {
            $staged = $this->stageRelationChange('toggle', $record, [$column => $state]);

            if ($staged) {
                Notification::make()
                    ->success()
                    ->title('Change Submitted for Approval')
                    ->body('Photo visibility/featured change has been staged for approval.')
                    ->send();
            }

            return;
        }

        $record->update([$column => $state]);
    }

    protected function createOrStageRelationRecord(array $data, ?string $summary = null): void
    {
        if ($this->requiresApprovalForOwner()) {
            $this->stageRelationChange('create', null, $data, $summary);

            return;
        }

        $this->getRelationship()->create($data);
    }

    protected function updateOrStageRelationRecord(Model $record, array $data, ?string $summary = null): void
    {
        if ($this->requiresApprovalForOwner()) {
            $this->stageRelationChange('update', $record, $data, $summary);

            return;
        }

        $record->update($data);
    }
}
