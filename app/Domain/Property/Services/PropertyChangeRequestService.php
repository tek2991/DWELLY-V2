<?php

namespace App\Domain\Property\Services;

use App\Domain\Property\Models\Property;
use App\Domain\Property\Models\PropertyChangeRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PropertyChangeRequestService
{
    public const ALLOWED_RELATIONS = [
        'rooms',
        'inventories',
        'amenities',
        'establishments',
        'photos',
        'utilities',
    ];

    /**
     * Determine whether edits to this property by the given user require 2-step approval.
     */
    public function requiresApproval(Property $property, ?User $user = null): bool
    {
        $status = strtolower((string) ($property->status ?? 'draft'));
        $onboardingStatus = $property->onboardingProject?->status ?? 'Draft';

        // Draft and Onboarding properties save directly
        if (in_array($status, ['draft', 'onboarding'], true) || $onboardingStatus !== 'Activated') {
            return false;
        }

        // Users with the bypass permission (e.g. Business Owner) save directly
        if ($user && $user->can('property.change.bypass')) {
            return false;
        }

        return true;
    }

    /**
     * Stage an update to the Property model's own attributes.
     */
    public function stagePropertyUpdate(
        Property $property,
        array $proposedData,
        User $requester,
        ?string $notes = null,
    ): ?PropertyChangeRequest {
        $currentValues = [];
        foreach (array_keys($proposedData) as $key) {
            $currentValues[$key] = $property->getAttribute($key);
        }

        $diff = $this->computeDiff($currentValues, $proposedData);
        if (empty($diff['proposed'])) {
            return null;
        }

        $changedFields = implode(', ', array_keys($diff['proposed']));

        return PropertyChangeRequest::create([
            'property_id' => $property->id,
            'target_type' => 'property',
            'target_id' => $property->id,
            'action' => 'update',
            'requested_by' => $requester->id,
            'status' => 'pending',
            'original_values' => $diff['original'],
            'proposed_values' => $diff['proposed'],
            'summary' => "Updated property fields: {$changedFields}",
            'submission_notes' => $notes,
            'submitted_at' => now(),
        ]);
    }

    /**
     * Stage a create, update, delete, or toggle change for a Property relation manager.
     */
    public function stageRelationChange(
        Property $property,
        string $targetType,
        string $action,
        ?Model $targetRecord,
        array $proposedData,
        User $requester,
        ?string $summary = null,
        ?string $notes = null,
    ): ?PropertyChangeRequest {
        if (! in_array($targetType, self::ALLOWED_RELATIONS, true)) {
            throw new InvalidArgumentException("Unsupported relation target type: {$targetType}");
        }

        $originalValues = null;
        $proposedValues = null;

        if ($action === 'create') {
            $proposedValues = $proposedData;
            $summary ??= 'Added new '.rtrim($targetType, 's');
        } elseif (in_array($action, ['update', 'toggle'], true)) {
            if (! $targetRecord) {
                throw new InvalidArgumentException("Target record is required for {$action} action.");
            }
            $currentValues = [];
            foreach (array_keys($proposedData) as $key) {
                $currentValues[$key] = $targetRecord->getAttribute($key);
            }
            $diff = $this->computeDiff($currentValues, $proposedData);
            if (empty($diff['proposed'])) {
                return null;
            }
            $originalValues = $diff['original'];
            $proposedValues = $diff['proposed'];
            $summary ??= 'Updated '.rtrim($targetType, 's')." #{$targetRecord->getKey()}";
        } elseif ($action === 'delete') {
            if (! $targetRecord) {
                throw new InvalidArgumentException('Target record is required for delete action.');
            }
            $originalValues = $targetRecord->toArray();
            $summary ??= 'Deleted '.rtrim($targetType, 's')." #{$targetRecord->getKey()}";
        } else {
            throw new InvalidArgumentException("Unsupported action: {$action}");
        }

        return PropertyChangeRequest::create([
            'property_id' => $property->id,
            'target_type' => $targetType,
            'target_id' => $targetRecord?->getKey(),
            'action' => $action,
            'requested_by' => $requester->id,
            'status' => 'pending',
            'original_values' => $originalValues,
            'proposed_values' => $proposedValues,
            'summary' => $summary,
            'submission_notes' => $notes,
            'submitted_at' => now(),
        ]);
    }

    /**
     * Approve a pending change request and apply it to the target model.
     */
    public function approve(PropertyChangeRequest $changeRequest, User $reviewer, ?string $notes = null): void
    {
        if (! $changeRequest->isPending()) {
            throw new InvalidArgumentException('Only pending change requests can be approved.');
        }

        if ($changeRequest->requested_by === $reviewer->id && ! $reviewer->can('property.change.bypass')) {
            throw new AuthorizationException('You cannot approve your own property change request.');
        }

        DB::transaction(function () use ($changeRequest, $reviewer, $notes) {
            /** @var Property $property */
            $property = Property::query()->whereKey($changeRequest->property_id)->lockForUpdate()->firstOrFail();

            if ($changeRequest->target_type === 'property') {
                $property->update($changeRequest->proposed_values ?? []);
            } elseif (in_array($changeRequest->target_type, self::ALLOWED_RELATIONS, true)) {
                $relation = $property->{$changeRequest->target_type}();

                match ($changeRequest->action) {
                    'create' => $relation->create($changeRequest->proposed_values ?? []),
                    'update', 'toggle' => $relation->findOrFail($changeRequest->target_id)->update($changeRequest->proposed_values ?? []),
                    'delete' => $relation->findOrFail($changeRequest->target_id)->delete(),
                    default => throw new InvalidArgumentException("Unsupported action: {$changeRequest->action}"),
                };
            } else {
                throw new InvalidArgumentException("Unsupported target type: {$changeRequest->target_type}");
            }

            $changeRequest->update([
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'review_notes' => $notes,
                'reviewed_at' => now(),
                'applied_at' => now(),
            ]);

            activity()
                ->performedOn($property)
                ->causedBy($reviewer)
                ->withProperties([
                    'change_request_id' => $changeRequest->id,
                    'requested_by' => $changeRequest->requested_by,
                    'target_type' => $changeRequest->target_type,
                    'action' => $changeRequest->action,
                    'original' => $changeRequest->original_values,
                    'proposed' => $changeRequest->proposed_values,
                ])
                ->log("Approved property change request #{$changeRequest->id}: {$changeRequest->summary}");
        });
    }

    /**
     * Reject a pending change request without applying any changes.
     */
    public function reject(PropertyChangeRequest $changeRequest, User $reviewer, string $notes): void
    {
        if (! $changeRequest->isPending()) {
            throw new InvalidArgumentException('Only pending change requests can be rejected.');
        }

        if ($changeRequest->requested_by === $reviewer->id && ! $reviewer->can('property.change.bypass')) {
            throw new AuthorizationException('You cannot reject your own property change request.');
        }

        $changeRequest->update([
            'status' => 'rejected',
            'reviewed_by' => $reviewer->id,
            'review_notes' => $notes,
            'reviewed_at' => now(),
        ]);

        activity()
            ->performedOn($changeRequest->property)
            ->causedBy($reviewer)
            ->withProperties([
                'change_request_id' => $changeRequest->id,
                'review_notes' => $notes,
            ])
            ->log("Rejected property change request #{$changeRequest->id}: {$changeRequest->summary}");
    }

    /**
     * Cancel a pending change request.
     */
    public function cancel(PropertyChangeRequest $changeRequest, User $user): void
    {
        if (! $changeRequest->isPending()) {
            throw new InvalidArgumentException('Only pending change requests can be cancelled.');
        }

        $changeRequest->update([
            'status' => 'cancelled',
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
        ]);
    }

    /**
     * Compute normalized field-level diff between current and proposed values.
     *
     * @return array{original: array<string, mixed>, proposed: array<string, mixed>}
     */
    public function computeDiff(array $currentValues, array $proposedValues): array
    {
        $original = [];
        $proposed = [];

        foreach ($proposedValues as $key => $newValue) {
            $oldValue = $currentValues[$key] ?? null;

            if (! $this->valuesAreEqual($oldValue, $newValue)) {
                $original[$key] = $oldValue;
                $proposed[$key] = $newValue;
            }
        }

        return [
            'original' => $original,
            'proposed' => $proposed,
        ];
    }

    protected function valuesAreEqual(mixed $a, mixed $b): bool
    {
        if ($a === '' || $a === []) {
            $a = null;
        }
        if ($b === '' || $b === []) {
            $b = null;
        }

        if (is_bool($a) || is_bool($b)) {
            return (bool) $a === (bool) $b;
        }

        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a === (float) $b;
        }

        if ($a instanceof \DateTimeInterface) {
            $a = $a->format('Y-m-d H:i:s');
        }
        if ($b instanceof \DateTimeInterface) {
            $b = $b->format('Y-m-d H:i:s');
        }

        return $a === $b;
    }
}
