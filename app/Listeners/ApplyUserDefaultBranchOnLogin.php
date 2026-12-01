<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Tek2991\Accounting\Services\BranchContext;

class ApplyUserDefaultBranchOnLogin
{
    public function __construct(
        protected BranchContext $branchContext,
    ) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        if ($defaultBranch = $user->resolveDefaultBranch()) {
            $this->branchContext->set($defaultBranch);

            return;
        }

        if ($user->hasAllBranchAccess()) {
            $this->branchContext->setAllBranches();

            return;
        }

        if ($firstBranch = $user->getSelectableBranches()->first()) {
            $this->branchContext->set($firstBranch);

            return;
        }

        $this->branchContext->clear();
    }
}
