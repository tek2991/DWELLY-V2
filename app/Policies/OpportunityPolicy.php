<?php

namespace App\Policies;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Opportunity\Enums\OpportunityStatus;
use App\Domain\Opportunity\Models\Opportunity;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class OpportunityPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        // Opportunities cannot be deleted under any circumstances; they must be marked close lost if lost.
        if (in_array($ability, ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny'])) {
            return false;
        }

        // Opportunities with an active MOU cannot have core fields edited even by super-admin
        if (in_array($ability, ['update'])) {
            return null;
        }

        if ($user->hasRole(RoleName::BUSINESS_OWNER)) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('opportunity.viewAny');
    }

    public function view(User $user, Opportunity $opportunity): bool
    {
        return $user->can('opportunity.view');
    }

    public function create(User $user): bool
    {
        return $user->can('opportunity.create');
    }

    public function update(User $user, Opportunity $opportunity): bool
    {
        // Closed lost opportunities cannot be edited
        if ($opportunity->status === OpportunityStatus::CLOSED_LOST) {
            return false;
        }

        // Opportunities with an active MOU cannot have core fields edited directly
        if ($opportunity->mou()->exists()) {
            return false;
        }

        if ($user->hasRole(RoleName::BUSINESS_OWNER)) {
            return true;
        }

        return $user->can('opportunity.update');
    }

    public function delete(User $user, Opportunity $opportunity): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Opportunity $opportunity): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
