<?php

namespace Tek2991\Accounting\Livewire;

use Livewire\Component;
use App\Models\Branch;
use Tek2991\Accounting\Services\BranchContext;

class BranchSelector extends Component
{
    public $branches = [];
    public $selectedBranchId = null;

    public function mount(BranchContext $branchContext)
    {
        $user = auth()->user();
        $isOwner = $user && (
            (method_exists($user, 'hasAllBranchAccess') && $user->hasAllBranchAccess())
            || (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('Business Owner')))
        );

        if ($isOwner) {
            $this->branches = method_exists($user, 'getSelectableBranches')
                ? $user->getSelectableBranches()
                : Branch::where('is_active', true)->orderBy('name')->get();

            $currentId = $branchContext->getCurrent()?->id;
            $selectableIds = $this->branches->pluck('id')->all();

            if ($branchContext->isAllBranches()) {
                $this->selectedBranchId = 'all';
            } elseif ($currentId && in_array($currentId, $selectableIds)) {
                $this->selectedBranchId = $currentId;
            } elseif ($defaultBranch = (method_exists($user, 'resolveDefaultBranch') ? $user->resolveDefaultBranch() : null)) {
                $this->selectedBranchId = $defaultBranch->id;
                $branchContext->set($defaultBranch);
            } else {
                $this->selectedBranchId = 'all';
            }
        } elseif ($user) {
            $this->branches = method_exists($user, 'getSelectableBranches')
                ? $user->getSelectableBranches()
                : $user->branches()->where('is_active', true)->orderBy('name')->get();
            $currentId = $branchContext->getCurrent()?->id;
            $userBranchIds = $this->branches->pluck('id')->all();

            if ($currentId && in_array($currentId, $userBranchIds)) {
                $this->selectedBranchId = $currentId;
            } else {
                $preferredBranch = (method_exists($user, 'resolveDefaultBranch') ? $user->resolveDefaultBranch() : null)
                    ?? $this->branches->first();

                if ($preferredBranch) {
                    $this->selectedBranchId = $preferredBranch->id;
                    $branchContext->set($preferredBranch);
                }
            }
        } else {
            $this->branches = collect();
        }
    }

    public function updatedSelectedBranchId($value)
    {
        $branchContext = app(BranchContext::class);
        $user = auth()->user();
        $isOwner = $user && method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('Business Owner'));

        if ($value === 'all') {
            if ($isOwner) {
                $branchContext->setAllBranches();
                $this->dispatch('branch-changed', branchId: 'all');
                return redirect(request()->header('Referer') ?? '/');
            }
            return;
        }

        $branch = Branch::find($value);
        if ($branch) {
            if ($isOwner || ($user && $user->branches()->where('branches.id', $branch->id)->exists())) {
                $branchContext->set($branch);
                $this->dispatch('branch-changed', branchId: $branch->id);
                return redirect(request()->header('Referer') ?? '/');
            }
        }
    }

    public function render()
    {
        return view('accounting::livewire.branch-selector');
    }
}
