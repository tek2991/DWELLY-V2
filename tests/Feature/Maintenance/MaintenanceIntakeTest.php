<?php

namespace Tests\Feature\Maintenance;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Auth\Services\PermissionCatalog;
use App\Domain\Maintenance\Enums\MaintenanceIntakeStatus;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceIntake;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Property\Models\Property;
use App\Filament\Resources\Operations\MaintenanceIntakeResource;
use App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages\CreateMaintenanceIntake;
use App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages\ListMaintenanceIntakes;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class MaintenanceIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected User $opsExecutive;

    protected User $opsManager;

    protected User $supplyManager;

    protected Property $property;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $org = Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Pvt Ltd',
            'currency_code' => 'INR',
        ]);

        $this->branch = Branch::create([
            'organization_id' => $org->id,
            'name' => 'Main Branch',
            'code' => 'MB-01',
            'is_active' => true,
        ]);

        $this->opsExecutive = User::factory()->create();
        $this->opsExecutive->assignRole(RoleName::OPERATIONS_EXECUTIVE->value);
        $this->opsExecutive->branches()->attach($this->branch->id);

        $this->opsManager = User::factory()->create();
        $this->opsManager->assignRole(RoleName::OPERATIONS_MANAGER->value);
        $this->opsManager->branches()->attach($this->branch->id);

        $this->supplyManager = User::factory()->create();
        $this->supplyManager->assignRole(RoleName::SUPPLY_MANAGER->value);
        $this->supplyManager->branches()->attach($this->branch->id);

        $this->property = Property::create([
            'building_name' => 'Maple Residency',
            'code' => 'PROP-MR1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);
    }

    public function test_operations_executive_cannot_create_maintenance_request_but_can_submit_intake(): void
    {
        $this->assertFalse($this->opsExecutive->can('create', MaintenanceRequest::class));
        $this->assertTrue($this->opsManager->can('create', MaintenanceRequest::class));

        $this->assertTrue($this->opsExecutive->can('create', MaintenanceIntake::class));
        $this->assertFalse($this->supplyManager->can('viewAny', MaintenanceIntake::class));
        $this->assertFalse($this->supplyManager->can('create', MaintenanceIntake::class));

        Livewire::actingAs($this->opsExecutive)
            ->test(CreateMaintenanceIntake::class)
            ->fillForm([
                'property_id' => $this->property->id,
                'title' => 'Water seepage in hallway',
                'reported_severity' => MaintenanceSeverity::HIGH->value,
                'reporter_type' => 'staff',
                'description' => 'Observed dampness near the main corridor.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $intake = MaintenanceIntake::first();
        $this->assertNotNull($intake);
        $this->assertEquals(MaintenanceIntakeStatus::PENDING_REVIEW, $intake->status);
        $this->assertEquals($this->opsExecutive->id, $intake->submitted_by_id);
        $this->assertEquals(MaintenanceSeverity::HIGH, $intake->reported_severity);
    }

    public function test_operations_executive_cannot_convert_or_reject_intake(): void
    {
        $intake = MaintenanceIntake::create([
            'property_id' => $this->property->id,
            'title' => 'Broken door lock',
            'reported_severity' => MaintenanceSeverity::MEDIUM,
            'reporter_type' => 'tenant',
            'description' => 'Main door latch is jammed.',
            'submitted_by_id' => $this->opsExecutive->id,
        ]);

        $this->assertFalse($this->opsExecutive->can('convert', $intake));
        $this->assertFalse($this->opsExecutive->can('reject', $intake));
        $this->assertTrue($this->opsManager->can('convert', $intake));
        $this->assertTrue($this->opsManager->can('reject', $intake));
    }

    public function test_manager_can_convert_intake_to_maintenance_request(): void
    {
        $intake = MaintenanceIntake::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'title' => 'AC compressor failure',
            'reported_severity' => MaintenanceSeverity::HIGH,
            'reporter_type' => 'tenant',
            'description' => 'Living room AC not cooling.',
            'submitted_by_id' => $this->opsExecutive->id,
        ]);

        Livewire::actingAs($this->opsManager)
            ->test(ListMaintenanceIntakes::class)
            ->callTableAction('convertToRequest', $intake, data: [
                'severity' => MaintenanceSeverity::EMERGENCY->value,
                'recommended_days' => 2,
                'assigned_inspector_id' => $this->opsExecutive->id,
                'is_direct_vendor' => false,
            ])
            ->assertHasNoTableActionErrors();

        $intake->refresh();
        $this->assertEquals(MaintenanceIntakeStatus::CONVERTED, $intake->status);
        $this->assertEquals($this->opsManager->id, $intake->reviewed_by_id);
        $this->assertNotNull($intake->maintenance_request_id);

        $request = MaintenanceRequest::find($intake->maintenance_request_id);
        $this->assertNotNull($request);
        $this->assertEquals('AC compressor failure', $request->title);
        $this->assertEquals(MaintenanceSeverity::EMERGENCY, $request->severity);
        $this->assertEquals(2, $request->recommended_days);
        $this->assertEquals($this->opsExecutive->id, $request->assigned_inspector_id);
        $this->assertEquals(MaintenanceStatus::CREATED, $request->status);
        $this->assertEquals($this->opsExecutive->id, $request->created_by_id);

        // Once converted, it cannot be converted or rejected again
        $this->assertFalse($this->opsManager->can('convert', $intake));
        $this->assertFalse($this->opsManager->can('reject', $intake));
    }

    public function test_manager_can_reject_intake(): void
    {
        $intake = MaintenanceIntake::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'title' => 'Duplicate light bulb report',
            'reported_severity' => MaintenanceSeverity::LOW,
            'reporter_type' => 'staff',
            'description' => 'Already reported under another ticket.',
            'submitted_by_id' => $this->opsExecutive->id,
        ]);

        Livewire::actingAs($this->opsManager)
            ->test(ListMaintenanceIntakes::class)
            ->callTableAction('rejectIntake', $intake, data: [
                'rejection_reason' => 'Duplicate of existing ticket.',
            ])
            ->assertHasNoTableActionErrors();

        $intake->refresh();
        $this->assertEquals(MaintenanceIntakeStatus::REJECTED, $intake->status);
        $this->assertEquals('Duplicate of existing ticket.', $intake->rejection_reason);
        $this->assertNull($intake->maintenance_request_id);
    }
}
