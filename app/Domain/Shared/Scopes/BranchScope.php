<?php

namespace App\Domain\Shared\Scopes;

use App\Domain\Auth\Enums\RoleName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Tek2991\Accounting\Services\BranchContext;

class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        // 1. If not running in an authenticated user session (CLI commands, seeders, queues), do not restrict
        if (! auth()->check()) {
            return;
        }

        $user = auth()->user();
        $table = $model->getTable();
        $column = "{$table}.branch_id";

        $branchContext = app(BranchContext::class);
        $currentBranchId = $branchContext->getCurrentId();
        $isAllBranches = $branchContext->isAllBranches();

        // 2. Business Owner (all-branch access)
        $isOwner = method_exists($user, 'hasAllBranchAccess')
            ? $user->hasAllBranchAccess()
            : (method_exists($user, 'hasRole') && $user->hasRole(RoleName::BUSINESS_OWNER->value));

        if ($isOwner) {
            // If the owner explicitly chose a specific branch in the switcher, scope to that branch
            if ($currentBranchId && ! $isAllBranches) {
                $builder->where($column, $currentBranchId);
            }
            // When "All Branches" is active or no branch is selected, Owner sees everything across all branches
            return;
        }

        // 3. Regular Branch Staff (all non-owner roles)
        $userBranchIds = method_exists($user, 'branches')
            ? $user->branches()->pluck('branches.id')->toArray()
            : [];

        // If staff user is not assigned to any branch
        if (empty($userBranchIds)) {
            // Any user with an assigned non-owner role (including custom roles) must have branch assignment
            $hasAssignedRoles = method_exists($user, 'roles') && $user->roles()->exists();
            if ($hasAssignedRoles) {
                $builder->whereRaw('1 = 0');

                return;
            }

            // Temporary compatibility for legacy non-onboarding feature tests running roleless users (Option A phased rollout)
            if ($currentBranchId && ! $isAllBranches) {
                $builder->where($column, $currentBranchId);
            }

            return;
        }

        // If user selected one of their assigned branches, scope to that branch
        if ($currentBranchId && in_array($currentBranchId, $userBranchIds, true)) {
            $builder->where($column, $currentBranchId);
        } else {
            // Default to all their authorized branches
            $builder->whereIn($column, $userBranchIds);
        }
    }
}
