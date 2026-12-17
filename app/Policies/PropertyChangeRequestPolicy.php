<?php

namespace App\Policies;

use App\Domain\Property\Models\PropertyChangeRequest;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PropertyChangeRequestPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        if ($user->can('property.change.bypass')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('property.change.approve') || $user->can('property.viewAny');
    }

    public function view(User $user, PropertyChangeRequest $changeRequest): bool
    {
        return $user->can('property.change.approve')
            || $changeRequest->requested_by === $user->id
            || $user->can('property.view');
    }

    public function approve(User $user, PropertyChangeRequest $changeRequest): bool
    {
        return $changeRequest->status === 'pending'
            && $user->can('property.change.approve')
            && $changeRequest->requested_by !== $user->id;
    }

    public function reject(User $user, PropertyChangeRequest $changeRequest): bool
    {
        return $changeRequest->status === 'pending'
            && $user->can('property.change.approve')
            && $changeRequest->requested_by !== $user->id;
    }

    public function cancel(User $user, PropertyChangeRequest $changeRequest): bool
    {
        return $changeRequest->status === 'pending'
            && ($changeRequest->requested_by === $user->id || $user->can('property.change.approve'));
    }
}
