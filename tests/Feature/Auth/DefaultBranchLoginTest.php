<?php

namespace Tests\Feature\Auth;

use App\Domain\Auth\Enums\RoleName;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Administration\UserResource\Pages\CreateUser;
use App\Filament\Resources\Administration\UserResource\Pages\EditUser;
use App\Filament\Resources\Administration\UserResource\Pages\ListUsers;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tek2991\Accounting\Livewire\BranchSelector;
use Tek2991\Accounting\Models\Organization;
use Tek2991\Accounting\Services\BranchContext;
use Tests\TestCase;

class DefaultBranchLoginTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected Branch $alphaBranch;

    protected Branch $zetaBranch;

    protected Branch $extraBranch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->org = Organization::firstOrCreate([
            'slug' => 'dwelly-inc',
        ], [
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);

        $this->alphaBranch = Branch::create([
            'organization_id' => $this->org->id,
            'name' => 'Alpha Branch',
            'code' => 'ALP',
            'city' => 'Guwahati',
            'is_active' => true,
        ]);

        $this->zetaBranch = Branch::create([
            'organization_id' => $this->org->id,
            'name' => 'Zeta Branch',
            'code' => 'ZET',
            'city' => 'Bangalore',
            'is_active' => true,
        ]);

        $this->extraBranch = Branch::create([
            'organization_id' => $this->org->id,
            'name' => 'Extra Branch',
            'code' => 'EXT',
            'city' => 'Pune',
            'is_active' => true,
        ]);

        app(BranchContext::class)->clear();
    }

    public function test_filament_login_preselects_staff_default_branch_over_alphabetical_first(): void
    {
        $staff = User::factory()->create([
            'email' => 'staff.default@dwelly.in',
            'password' => Hash::make('password'),
            'is_active' => true,
            'default_branch_id' => $this->zetaBranch->id,
        ]);
        $staff->assignRole(RoleName::CITY_MANAGER);
        $staff->branches()->sync([$this->alphaBranch->id, $this->zetaBranch->id]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'staff.default@dwelly.in',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $branchContext = app(BranchContext::class);

        $this->assertFalse($branchContext->isAllBranches());
        $this->assertSame($this->zetaBranch->id, $branchContext->getCurrentId());

        Livewire::test(BranchSelector::class)
            ->assertSet('selectedBranchId', $this->zetaBranch->id);
    }

    public function test_business_owner_login_without_default_branch_selects_all_branches(): void
    {
        $owner = User::factory()->create([
            'is_active' => true,
            'default_branch_id' => null,
        ]);
        $owner->assignRole(RoleName::BUSINESS_OWNER);

        auth()->login($owner);

        $branchContext = app(BranchContext::class);

        $this->assertTrue($branchContext->isAllBranches());
        $this->assertNull($branchContext->getCurrentId());

        Livewire::test(BranchSelector::class)
            ->assertSet('selectedBranchId', 'all');
    }

    public function test_business_owner_login_with_default_branch_preselects_that_branch(): void
    {
        $owner = User::factory()->create([
            'is_active' => true,
            'default_branch_id' => $this->zetaBranch->id,
        ]);
        $owner->assignRole(RoleName::BUSINESS_OWNER);

        auth()->login($owner);

        $branchContext = app(BranchContext::class);

        $this->assertFalse($branchContext->isAllBranches());
        $this->assertSame($this->zetaBranch->id, $branchContext->getCurrentId());

        Livewire::test(BranchSelector::class)
            ->assertSet('selectedBranchId', $this->zetaBranch->id);
    }

    public function test_login_falls_back_when_default_branch_is_unauthorized_or_inactive(): void
    {
        $inactiveBranch = Branch::create([
            'organization_id' => $this->org->id,
            'name' => 'Inactive Branch',
            'code' => 'INA',
            'city' => 'Shillong',
            'is_active' => false,
        ]);

        // 1. Staff pointing to unassigned branch falls back to first authorized active branch
        $staff = User::factory()->create([
            'is_active' => true,
            'default_branch_id' => $this->extraBranch->id,
        ]);
        $staff->assignRole(RoleName::OPERATIONS_MANAGER);
        $staff->branches()->sync([$this->alphaBranch->id, $inactiveBranch->id]);

        auth()->login($staff);
        $this->assertSame($this->alphaBranch->id, app(BranchContext::class)->getCurrentId());

        // 2. Staff pointing to inactive assigned branch also falls back to active assigned branch
        $staff->update(['default_branch_id' => $inactiveBranch->id]);
        auth()->logout();
        app(BranchContext::class)->clear();

        auth()->login($staff->fresh());
        $this->assertSame($this->alphaBranch->id, app(BranchContext::class)->getCurrentId());
    }

    public function test_branch_selector_mount_uses_default_branch_when_session_is_empty(): void
    {
        $staff = User::factory()->create([
            'is_active' => true,
            'default_branch_id' => $this->zetaBranch->id,
        ]);
        $staff->assignRole(RoleName::CITY_MANAGER);
        $staff->branches()->sync([$this->alphaBranch->id, $this->zetaBranch->id]);

        $this->actingAs($staff);
        app(BranchContext::class)->clear();

        Livewire::test(BranchSelector::class)
            ->assertSet('selectedBranchId', $this->zetaBranch->id);

        $this->assertSame($this->zetaBranch->id, app(BranchContext::class)->getCurrentId());
    }

    public function test_staff_can_update_authorized_default_branch_on_profile_but_not_unauthorized_branch(): void
    {
        $staff = User::factory()->create([
            'name' => 'Branch Staff',
            'email' => 'branch.staff@dwelly.in',
            'is_active' => true,
            'default_branch_id' => $this->alphaBranch->id,
        ]);
        $staff->assignRole(RoleName::CITY_MANAGER);
        $staff->branches()->sync([$this->alphaBranch->id, $this->zetaBranch->id]);

        $this->actingAs($staff);
        Filament::setCurrentPanel('operations');

        Livewire::test(EditProfile::class)
            ->fillForm([
                'default_branch_id' => $this->zetaBranch->id,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->zetaBranch->id, $staff->fresh()->default_branch_id);

        // Selecting an unassigned branch fails validation and leaves saved default intact
        Livewire::test(EditProfile::class)
            ->fillForm([
                'default_branch_id' => $this->extraBranch->id,
            ])
            ->call('save')
            ->assertHasFormErrors(['default_branch_id']);

        $this->assertSame($this->zetaBranch->id, $staff->fresh()->default_branch_id);
    }

    public function test_business_owner_can_set_and_clear_default_branch_on_profile(): void
    {
        $owner = User::factory()->create([
            'name' => 'Owner User',
            'email' => 'owner.profile@dwelly.in',
            'is_active' => true,
            'default_branch_id' => null,
        ]);
        $owner->assignRole(RoleName::BUSINESS_OWNER);

        $this->actingAs($owner);
        Filament::setCurrentPanel('accounting');

        Livewire::test(EditProfile::class)
            ->fillForm([
                'default_branch_id' => $this->extraBranch->id,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->extraBranch->id, $owner->fresh()->default_branch_id);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'default_branch_id' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($owner->fresh()->default_branch_id);
    }

    public function test_admin_can_assign_default_branch_when_creating_user(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $owner->assignRole(RoleName::BUSINESS_OWNER);

        $cityManagerRole = Role::where('name', RoleName::CITY_MANAGER->value)->firstOrFail();

        $this->actingAs($owner);
        Filament::setCurrentPanel('operations');

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Managed Staff',
                'email' => 'managed.staff@dwelly.in',
                'password' => 'SecretPass123!',
                'is_active' => true,
                'roles' => [$cityManagerRole->id],
                'branches' => [$this->alphaBranch->id, $this->zetaBranch->id],
                'default_branch_id' => $this->zetaBranch->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::where('email', 'managed.staff@dwelly.in')->firstOrFail();
        $this->assertSame($this->zetaBranch->id, $created->default_branch_id);
    }

    public function test_admin_removing_branch_on_edit_user_clears_stale_default_branch(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $owner->assignRole(RoleName::BUSINESS_OWNER);

        $staff = User::factory()->create([
            'name' => 'Managed Edit Staff',
            'email' => 'managed.edit@dwelly.in',
            'is_active' => true,
            'default_branch_id' => $this->zetaBranch->id,
        ]);
        $staff->assignRole(RoleName::CITY_MANAGER);
        $staff->branches()->sync([$this->alphaBranch->id, $this->zetaBranch->id]);

        $this->actingAs($owner);
        Filament::setCurrentPanel('operations');

        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->set('data.branches', [$this->alphaBranch->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($staff->fresh()->default_branch_id);
    }

    public function test_user_resource_table_renders_default_branch_column(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $owner->assignRole(RoleName::BUSINESS_OWNER);

        $staff = User::factory()->create([
            'name' => 'Listed Staff',
            'is_active' => true,
            'default_branch_id' => $this->zetaBranch->id,
        ]);
        $staff->assignRole(RoleName::CITY_MANAGER);
        $staff->branches()->sync([$this->alphaBranch->id, $this->zetaBranch->id]);

        $this->actingAs($owner);
        Filament::setCurrentPanel('operations');

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$owner, $staff])
            ->assertSee($this->zetaBranch->name);
    }
}
