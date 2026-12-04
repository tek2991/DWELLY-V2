<?php

namespace Tests\Feature\Authorization;

use App\Domain\Auth\Enums\RoleName;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_seeder_creates_one_active_user_per_role_and_is_idempotent(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(UserSeeder::class);

        $expectedAccounts = [
            RoleName::BUSINESS_OWNER->value => ['name' => 'Dwelly Admin', 'email' => 'admin@dwelly.in'],
            RoleName::CITY_MANAGER->value => ['name' => 'City Manager', 'email' => 'city.manager@dwelly.in'],
            RoleName::SUPPLY_MANAGER->value => ['name' => 'Supply Manager', 'email' => 'supply.manager@dwelly.in'],
            RoleName::DEMAND_MANAGER->value => ['name' => 'Demand Manager', 'email' => 'demand.manager@dwelly.in'],
            RoleName::OPERATIONS_MANAGER->value => ['name' => 'Operations Manager', 'email' => 'operation.manager@dwelly.in'],
            RoleName::OPERATIONS_EXECUTIVE->value => ['name' => 'Operations Executive', 'email' => 'operation.executive@dwelly.in'],
            RoleName::ACCOUNTANT->value => ['name' => 'Accountant', 'email' => 'accountant@dwelly.in'],
        ];

        $ghyBranch = Branch::where('code', 'GHY')->first();
        $this->assertNotNull($ghyBranch);

        foreach ($expectedAccounts as $roleName => $expected) {
            $email = $expected['email'];
            $user = User::where('email', $email)->first();

            $this->assertNotNull($user, "Expected seeded user {$email} for role {$roleName}");
            $this->assertSame($expected['name'], $user->name);
            $this->assertTrue((bool) $user->is_active, "Expected {$email} to be active");
            $this->assertTrue($user->hasRole($roleName), "Expected {$email} to have role {$roleName}");
            $this->assertTrue($user->branches()->exists(), "Expected {$email} to be assigned to at least one branch");

            if ($roleName === RoleName::BUSINESS_OWNER->value) {
                $this->assertNull($user->default_branch_id);
            } else {
                $this->assertSame($ghyBranch->id, $user->default_branch_id);
            }
        }

        // Custom / extra roles should also receive a seeded user account
        Role::create([
            'name' => 'Quality Auditor',
            'display_name' => 'Quality Auditor',
            'guard_name' => 'web',
            'is_system' => false,
        ]);

        // Re-running UserSeeder should stay idempotent for core roles and seed the custom role
        $this->seed(UserSeeder::class);

        $this->assertEquals(8, User::count());

        $customUser = User::where('email', 'quality.auditor@dwelly.in')->first();
        $this->assertNotNull($customUser);
        $this->assertTrue($customUser->hasRole('Quality Auditor'));
        $this->assertTrue($customUser->branches()->exists());
    }
}
