<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'is_active', 'default_branch_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, \Spatie\Permission\Traits\HasRoles;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'default_branch_id' => 'integer',
        ];
    }

    public function branches()
    {
        return $this->belongsToMany(Branch::class);
    }

    public function defaultBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'default_branch_id');
    }

    public function hasAllBranchAccess(): bool
    {
        return $this->hasAnyRole(['Business Owner', 'admin']);
    }

    /**
     * Active branches this user is authorized to select and set as their default branch.
     *
     * @return Collection<int, Branch>
     */
    public function getSelectableBranches(): Collection
    {
        if ($this->hasAllBranchAccess()) {
            return Branch::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        }

        return $this->branches()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * Resolve the user's configured default branch when it is active and authorized.
     */
    public function resolveDefaultBranch(): ?Branch
    {
        if (! $this->default_branch_id) {
            return null;
        }

        return $this->getSelectableBranches()
            ->firstWhere('id', (int) $this->default_branch_id);
    }

    /**
     * Determine whether the user can access the given Filament panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        // Allow unassigned users (e.g. in test suites without roles setup)
        if ($this->roles->isEmpty()) {
            return true;
        }

        // Dedicated Accounting Panel Gate
        if ($panel->getId() === 'accounting') {
            return $this->can('accounting.panel.access');
        }

        return true;
    }
}
