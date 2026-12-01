<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use SensitiveParameter;

class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account Details')
                ->description('Update your display name and login email address.')
                ->schema([
                    $this->getNameFormComponent(),
                    $this->getEmailFormComponent(),
                ]),

            Section::make('Access & Assignments')
                ->description('Roles and branch assignments are managed by an administrator. Choose which authorized branch is pre-selected each time you log in.')
                ->schema([
                    TextEntry::make('assigned_roles')
                        ->label('Assigned Role(s)')
                        ->state(function (): array {
                            $user = $this->getUser();
                            $user->loadMissing('roles');

                            $roles = $user->roles
                                ->map(fn ($role) => $role->display_name ?: $role->name)
                                ->values()
                                ->all();

                            return ! empty($roles) ? $roles : ['Unassigned'];
                        })
                        ->badge()
                        ->color('primary'),

                    TextEntry::make('assigned_branches')
                        ->label('Assigned Branch(es)')
                        ->state(function (): array {
                            $user = $this->getUser();
                            $user->loadMissing('branches');

                            $branches = $user->branches
                                ->map(fn ($branch) => filled($branch->code) ? "{$branch->name} ({$branch->code})" : $branch->name)
                                ->values()
                                ->all();

                            if (! empty($branches)) {
                                return $branches;
                            }

                            if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Business Owner', 'admin'])) {
                                return ['All Branches'];
                            }

                            return ['No Branch Assigned'];
                        })
                        ->badge()
                        ->color('gray'),

                    Select::make('default_branch_id')
                        ->label('Default / Primary Branch')
                        ->options(fn (): array => $this->getUser()
                            ->getSelectableBranches()
                            ->mapWithKeys(fn ($branch): array => [
                                $branch->id => filled($branch->code) ? "{$branch->name} ({$branch->code})" : $branch->name,
                            ])
                            ->all())
                        ->placeholder(fn (): string => $this->getUser()->hasAllBranchAccess()
                            ? 'All Branches (Default)'
                            : 'Auto (First Assigned Branch)')
                        ->helperText(fn (): string => $this->getUser()->hasAllBranchAccess()
                            ? 'Pre-selected automatically each time you log in. Leave empty to start in All Branches mode.'
                            : 'Pre-selected automatically each time you log in (limited to your assigned active branches).')
                        ->searchable()
                        ->nullable()
                        ->afterStateHydrated(function (Select $component, mixed $state): void {
                            if (blank($state)) {
                                $component->state(null);

                                return;
                            }

                            $allowedIds = $this->getUser()->getSelectableBranches()->pluck('id')->all();

                            if (! in_array((int) $state, $allowedIds, true)) {
                                $component->state(null);
                            }
                        })
                        ->rule(fn () => Rule::in($this->getUser()->getSelectableBranches()->pluck('id')->all())),

                    TextEntry::make('account_status')
                        ->label('Account Status')
                        ->state(fn (): string => ($this->getUser()->is_active ?? true) ? 'Active' : 'Inactive')
                        ->badge()
                        ->color(fn (): string => ($this->getUser()->is_active ?? true) ? 'success' : 'danger'),
                ]),

            Section::make('Update Password')
                ->description('Leave blank if you do not want to change your password.')
                ->schema([
                    $this->getPasswordFormComponent(),
                    $this->getPasswordConfirmationFormComponent(),
                    $this->getCurrentPasswordFormComponent(),
                ]),
        ]);
    }

    /**
     * Only permit self-service updates to account identity, authorized default branch, and password fields.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(#[SensitiveParameter] array $data): array
    {
        $filtered = Arr::only($data, ['name', 'email', 'password', 'default_branch_id']);

        $defaultBranchId = filled($filtered['default_branch_id'] ?? null)
            ? (int) $filtered['default_branch_id']
            : null;

        if ($defaultBranchId !== null) {
            $allowedIds = $this->getUser()->getSelectableBranches()->pluck('id')->all();

            if (! in_array($defaultBranchId, $allowedIds, true)) {
                $defaultBranchId = null;
            }
        }

        $filtered['default_branch_id'] = $defaultBranchId;

        return $filtered;
    }
}
