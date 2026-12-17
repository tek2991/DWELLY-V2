<?php

namespace App\Policies;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Property\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PropertyPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole(RoleName::BUSINESS_OWNER)) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('property.viewAny');
    }

    public function view(User $user, Property $property): bool
    {
        return $user->can('property.view');
    }

    public function create(User $user): bool
    {
        return $user->can('property.create');
    }

    public function update(User $user, Property $property): bool
    {
        $status = strtolower($property->status ?? 'draft');
        $onboardingStatus = $property->onboardingProject?->status ?? 'Draft';

        // When in draft or onboarding phase
        if (in_array($status, ['draft', 'onboarding']) || $onboardingStatus !== 'Activated') {
            return $user->can('property.update');
        }

        // Once Live / Active (Vacant or Occupied), require update permission plus operational review/activation authority
        return $user->can('property.update')
            && ($user->can('property.review') || $user->can('property.activate'));
    }

    public function review(User $user, Property $property): bool
    {
        return $user->can('property.review');
    }

    public function activate(User $user, Property $property): bool
    {
        return $user->can('property.activate');
    }

    public function manageListing(User $user, ?Property $property = null): bool
    {
        return $user->can('property.listing.manage');
    }

    public function updateStructure(User $user, Property $property): bool
    {
        return $user->can('property.structure.update');
    }

    public function viewFinancials(User $user, Property $property): bool
    {
        // Demand Managers and Operations Executives are strictly forbidden from viewing financials
        if ($user->hasAnyRole([RoleName::DEMAND_MANAGER, RoleName::OPERATIONS_EXECUTIVE]) && ! $user->hasRole(RoleName::BUSINESS_OWNER)) {
            return false;
        }

        return $user->can('property.financials.view') || $user->can('finance.access');
    }

    public function manageFinancials(User $user, Property $property): bool
    {
        return $user->can('property.financials.manage');
    }

    public function archive(User $user, Property $property): bool
    {
        return $user->can('property.archive');
    }

    public function delete(User $user, Property $property): bool
    {
        return false;
    }
}
