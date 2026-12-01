<?php

namespace Tests\Feature\Auth;

use App\Domain\Auth\Enums\RoleName;
use App\Filament\Pages\Auth\EditProfile;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class UserProfilePageTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected User $executive;

    protected User $accountant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $org = Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);

        $this->branch = Branch::create([
            'organization_id' => $org->id,
            'name' => 'Guwahati Operations Branch',
            'code' => 'GHY',
            'city' => 'Guwahati',
        ]);

        $this->executive = User::factory()->create([
            'name' => 'Operations Executive',
            'email' => 'exec@dwelly.in',
            'password' => Hash::make('old-password-123'),
            'is_active' => true,
        ]);
        $this->executive->assignRole(RoleName::OPERATIONS_EXECUTIVE->value);
        $this->executive->branches()->attach($this->branch->id);

        $this->accountant = User::factory()->create([
            'name' => 'Accountant',
            'email' => 'acct@dwelly.in',
            'password' => Hash::make('acct-password-123'),
            'is_active' => true,
        ]);
        $this->accountant->assignRole(RoleName::ACCOUNTANT->value);
        $this->accountant->branches()->attach($this->branch->id);
    }

    public function test_executive_can_view_operations_profile_and_is_barred_from_accounting_profile(): void
    {
        $this->actingAs($this->executive)
            ->get('/operations/profile')
            ->assertOk()
            ->assertSee('Account Details')
            ->assertSee('Access &amp; Assignments', false)
            ->assertSee('Operations Executive')
            ->assertSee('Guwahati Operations Branch (GHY)')
            ->assertSee('Active');

        // Operations Executive cannot access the accounting panel profile
        $this->actingAs($this->executive)
            ->get('/accounting/profile')
            ->assertForbidden();
    }

    public function test_accountant_can_view_both_operations_and_accounting_profiles(): void
    {
        $this->actingAs($this->accountant)
            ->get('/operations/profile')
            ->assertOk()
            ->assertSee('Accountant')
            ->assertSee('Guwahati Operations Branch (GHY)');

        $this->actingAs($this->accountant)
            ->get('/accounting/profile')
            ->assertOk()
            ->assertSee('Accountant')
            ->assertSee('Guwahati Operations Branch (GHY)');
    }

    public function test_user_can_update_name_and_password_with_current_password_verification(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('operations'));

        // Update name only (no currentPassword required)
        Livewire::actingAs($this->executive)
            ->test(EditProfile::class)
            ->fillForm([
                'name' => 'Rahul Field Ops',
                'email' => 'exec@dwelly.in',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Rahul Field Ops', $this->executive->fresh()->name);

        // Changing password without valid currentPassword fails validation
        Livewire::actingAs($this->executive)
            ->test(EditProfile::class)
            ->fillForm([
                'name' => 'Rahul Field Ops',
                'email' => 'exec@dwelly.in',
                'password' => 'NewSecurePass123!',
                'passwordConfirmation' => 'NewSecurePass123!',
                'currentPassword' => 'wrong-password',
            ])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertTrue(Hash::check('old-password-123', $this->executive->fresh()->password));

        // Changing password with valid currentPassword succeeds
        Livewire::actingAs($this->executive)
            ->test(EditProfile::class)
            ->fillForm([
                'name' => 'Rahul Field Ops',
                'email' => 'exec@dwelly.in',
                'password' => 'NewSecurePass123!',
                'passwordConfirmation' => 'NewSecurePass123!',
                'currentPassword' => 'old-password-123',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('NewSecurePass123!', $this->executive->fresh()->password));
    }

    public function test_profile_save_ignores_tampered_is_active_or_role_fields(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('operations'));

        Livewire::actingAs($this->executive)
            ->test(EditProfile::class)
            ->set('data.name', 'Rahul Updated')
            ->set('data.is_active', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $this->executive->fresh();
        $this->assertSame('Rahul Updated', $fresh->name);
        $this->assertTrue((bool) $fresh->is_active);
        $this->assertTrue($fresh->hasRole(RoleName::OPERATIONS_EXECUTIVE->value));
        $this->assertFalse($fresh->hasRole(RoleName::BUSINESS_OWNER->value));
    }
}
