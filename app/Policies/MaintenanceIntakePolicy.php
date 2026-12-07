<?php

namespace App\Policies;

use App\Domain\Maintenance\Models\MaintenanceIntake;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class MaintenanceIntakePolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('Supply Manager') && ! $user->hasAnyRole(['Business Owner', 'City Manager', 'admin'])) {
            return false;
        }

        if ($user->hasRole('Business Owner') || $user->hasRole('admin')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('maintenance_intake.viewAny')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager', 'Operations Executive', 'Demand Manager']);
    }

    public function view(User $user, MaintenanceIntake $intake): bool
    {
        return $user->can('maintenance_intake.view')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager', 'Operations Executive', 'Demand Manager']);
    }

    public function create(User $user): bool
    {
        return $user->can('maintenance_intake.create')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager', 'Operations Executive', 'Demand Manager']);
    }

    public function update(User $user, MaintenanceIntake $intake): bool
    {
        if (! $intake->isPendingReview()) {
            return false;
        }

        if ($user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])) {
            return true;
        }

        return $intake->submitted_by_id === $user->id
            && ($user->can('maintenance_intake.create') || $user->hasRole('Operations Executive'));
    }

    public function convert(User $user, MaintenanceIntake $intake): bool
    {
        if (! $intake->isPendingReview()) {
            return false;
        }

        return $user->can('maintenance_intake.convert')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager']);
    }

    public function reject(User $user, MaintenanceIntake $intake): bool
    {
        if (! $intake->isPendingReview()) {
            return false;
        }

        return $user->can('maintenance_intake.reject')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager']);
    }

    public function delete(User $user, MaintenanceIntake $intake): bool
    {
        return $user->hasRole('Business Owner') || $user->hasRole('admin');
    }
}
