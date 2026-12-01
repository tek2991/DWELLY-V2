<?php

namespace Database\Seeders;

use App\Domain\Auth\Enums\RoleName;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Tek2991\Accounting\Models\Organization;
use Tek2991\Accounting\Models\State;

class UserSeeder extends Seeder
{
    /**
     * Seed application branches, users (one for each role), roles, and branch assignments.
     */
    public function run(): void
    {
        if (Role::whereIn('name', RoleName::values())->count() < count(RoleName::cases())) {
            $this->call(RolesAndPermissionsSeeder::class);
        }

        $org = Organization::first();
        $assamState = State::where('name', 'Assam')->first();
        $karnatakaState = State::where('name', 'Karnataka')->first();

        // 1. Ensure core operational branches exist
        $ghyBranch = Branch::firstOrCreate(
            ['code' => 'GHY'],
            [
                'organization_id' => $org?->id ?? 1,
                'name' => 'Guwahati Operations Branch',
                'city' => 'Guwahati',
                'state_id' => $assamState?->id,
                'is_active' => true,
            ]
        );

        $blrBranch = Branch::firstOrCreate(
            ['code' => 'BLR'],
            [
                'organization_id' => $org?->id ?? 1,
                'name' => 'Bangalore Operations Branch',
                'city' => 'Bangalore',
                'state_id' => $karnatakaState?->id,
                'is_active' => true,
            ]
        );

        $allBranchIds = array_values(array_filter([$ghyBranch?->id, $blrBranch?->id]));
        $ghyOnlyIds = $ghyBranch ? [$ghyBranch->id] : $allBranchIds;

        // 2. Seed one user account per system role (preserving legacy emails referenced by seeders/importers)
        $roleAccounts = [
            RoleName::BUSINESS_OWNER->value => [
                'name' => 'Dwelly Admin',
                'email' => 'admin@dwelly.in',
                'branches' => $allBranchIds,
                'default_branch_id' => null,
            ],
            RoleName::CITY_MANAGER->value => [
                'name' => 'City Manager',
                'email' => 'city.manager@dwelly.in',
                'branches' => $allBranchIds,
                'default_branch_id' => $ghyBranch?->id,
            ],
            RoleName::SUPPLY_MANAGER->value => [
                'name' => 'Supply Manager',
                'email' => 'supply.manager@dwelly.in',
                'branches' => $allBranchIds,
                'default_branch_id' => $ghyBranch?->id,
            ],
            RoleName::DEMAND_MANAGER->value => [
                'name' => 'Demand Manager',
                'email' => 'demand.manager@dwelly.in',
                'branches' => $allBranchIds,
                'default_branch_id' => $ghyBranch?->id,
            ],
            RoleName::OPERATIONS_MANAGER->value => [
                'name' => 'Operations Manager',
                'email' => 'ananya.reviewer@dwelly.in',
                'branches' => $allBranchIds,
                'default_branch_id' => $ghyBranch?->id,
            ],
            RoleName::OPERATIONS_EXECUTIVE->value => [
                'name' => 'Operations Executive',
                'email' => 'rahul.operations@dwelly.in',
                'branches' => $ghyOnlyIds,
                'default_branch_id' => $ghyBranch?->id,
            ],
            RoleName::ACCOUNTANT->value => [
                'name' => 'Accountant',
                'email' => 'accountant@dwelly.in',
                'branches' => $allBranchIds,
                'default_branch_id' => $ghyBranch?->id,
            ],
        ];

        foreach ($roleAccounts as $roleName => $account) {
            $user = User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => bcrypt('password'),
                    'is_active' => true,
                    'default_branch_id' => $account['default_branch_id'],
                ]
            );

            $updates = [
                'name' => $account['name'],
                'is_active' => true,
            ];

            if ($user->default_branch_id === null && $account['default_branch_id'] !== null) {
                $updates['default_branch_id'] = $account['default_branch_id'];
            }

            $user->update($updates);

            if (method_exists($user, 'syncRoles')) {
                $user->syncRoles([$roleName]);
            }

            if (! empty($account['branches'])) {
                $user->branches()->syncWithoutDetaching($account['branches']);
            }
        }

        // 3. Ensure any additional / custom roles also have at least one user account
        $extraRoles = Role::whereNotIn('name', array_keys($roleAccounts))->get();
        foreach ($extraRoles as $extraRole) {
            if ($extraRole->users()->exists()) {
                continue;
            }

            $slug = Str::slug($extraRole->name, '.');
            $user = User::firstOrCreate(
                ['email' => "{$slug}@dwelly.in"],
                [
                    'name' => $extraRole->display_name ?: $extraRole->name,
                    'password' => bcrypt('password'),
                    'is_active' => true,
                ]
            );

            $user->syncRoles([$extraRole->name]);

            if (! empty($allBranchIds)) {
                $user->branches()->syncWithoutDetaching($allBranchIds);
            }
        }
    }
}
