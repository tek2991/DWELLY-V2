<?php

namespace Tests\Feature\Maintenance;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Maintenance\Enums\MaintenanceExtensionStatus;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceExtensionRequest;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Maintenance\Models\MaintenanceRequestItem;
use App\Domain\Property\Models\Property;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\EditMaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\RepairExecutionRelationManager;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\VerificationAuditRelationManager;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class MaintenanceExecutiveRestrictionAndExtensionTest extends TestCase
{
    use RefreshDatabase;

    protected User $opsExecutive;

    protected User $opsManager;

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

        $this->property = Property::create([
            'building_name' => 'Elm Residency',
            'code' => 'PROP-ELM1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);
    }

    public function test_operations_executive_cannot_update_ticket_overview_or_verification_tabs(): void
    {
        $request = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'title' => 'Original Title',
            'description' => 'Original Description',
            'severity' => MaintenanceSeverity::MEDIUM,
            'recommended_days' => 3,
            'status' => MaintenanceStatus::IN_PROGRESS,
            'assigned_inspector_id' => $this->opsExecutive->id,
        ]);

        // Ticket Overview fields are disabled and save does not mutate them
        Livewire::actingAs($this->opsExecutive)
            ->test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->assertFormFieldIsDisabled('title')
            ->assertFormFieldIsDisabled('description')
            ->assertFormFieldIsDisabled('severity')
            ->assertFormFieldIsDisabled('recommended_date')
            ->assertFormFieldIsDisabled('assigned_inspector_id')
            ->fillForm([
                'title' => 'Tampered Title',
                'recommended_date' => now()->addDays(99)->toDateString(),
            ])
            ->call('save');

        $request->refresh();
        $this->assertEquals('Original Title', $request->title);
        $this->assertEquals(3, $request->recommended_days);

        // Verification & Completion tab is read-only for Operations Executive
        $verificationComponent = Livewire::actingAs($this->opsExecutive)
            ->test(VerificationAuditRelationManager::class, [
                'ownerRecord' => $request,
                'pageClass' => EditMaintenanceRequest::class,
            ])
            ->assertTableActionHidden('recordClientAcceptanceAndComplete')
            ->assertTableActionHidden('triggerOptionalAudit');

        $this->assertTrue($verificationComponent->instance()->isReadOnly());
        $this->assertFalse($verificationComponent->instance()->canModifyVerification());

        // Defect Items and Repair Execution remain accessible to Operations Executive
        $item = MaintenanceRequestItem::create([
            'maintenance_request_id' => $request->id,
            'issue_description' => 'Tap leaking',
            'repair_action' => 'Replace washer',
        ]);

        $itemsComponent = Livewire::actingAs($this->opsExecutive)
            ->test(ItemsRelationManager::class, [
                'ownerRecord' => $request,
                'pageClass' => EditMaintenanceRequest::class,
            ]);
        $this->assertTrue($itemsComponent->instance()->canCreate());

        Livewire::actingAs($this->opsExecutive)
            ->test(RepairExecutionRelationManager::class, [
                'ownerRecord' => $request,
                'pageClass' => EditMaintenanceRequest::class,
            ])
            ->assertTableActionVisible('updateRepairWork', $item);
    }

    public function test_executive_can_request_extension_and_manager_can_approve(): void
    {
        $request = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'title' => 'Main Pipe Replacement',
            'description' => 'Needs specialized valve.',
            'severity' => MaintenanceSeverity::HIGH,
            'recommended_days' => 4,
            'status' => MaintenanceStatus::IN_PROGRESS,
            'assigned_inspector_id' => $this->opsExecutive->id,
        ]);

        // Executive submits extension request
        Livewire::actingAs($this->opsExecutive)
            ->test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->assertActionVisible('requestExtension')
            ->assertActionHidden('approveExtension')
            ->assertActionHidden('rejectExtension')
            ->callAction('requestExtension', data: [
                'requested_extra_days' => 3,
                'reason' => 'Supplier delayed delivery of main valve.',
            ])
            ->assertHasNoActionErrors();

        $ext = MaintenanceExtensionRequest::first();
        $this->assertNotNull($ext);
        $this->assertEquals(MaintenanceExtensionStatus::PENDING, $ext->status);
        $this->assertEquals(4, $ext->current_recommended_days);
        $this->assertEquals(3, $ext->requested_extra_days);
        $this->assertEquals(7, $ext->proposed_total_days);
        $this->assertEquals($this->opsExecutive->id, $ext->requested_by_id);

        // Manager approves extension (+2 days instead of 3)
        Livewire::actingAs($this->opsManager)
            ->test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->assertActionVisible('approveExtension')
            ->assertActionVisible('rejectExtension')
            ->callAction('approveExtension', data: [
                'approved_extra_days' => 2,
                'review_notes' => 'Approved 2 extra days.',
            ])
            ->assertHasNoActionErrors();

        $ext->refresh();
        $request->refresh();
        $this->assertEquals(MaintenanceExtensionStatus::APPROVED, $ext->status);
        $this->assertEquals($this->opsManager->id, $ext->reviewed_by_id);
        $this->assertEquals(6, $request->recommended_days);
    }

    public function test_manager_can_reject_extension_request(): void
    {
        $request = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'title' => 'Switchboard Repair',
            'description' => 'Replace breaker.',
            'severity' => MaintenanceSeverity::HIGH,
            'recommended_days' => 3,
            'status' => MaintenanceStatus::IN_PROGRESS,
            'assigned_inspector_id' => $this->opsExecutive->id,
        ]);

        $ext = MaintenanceExtensionRequest::create([
            'branch_id' => $this->branch->id,
            'maintenance_request_id' => $request->id,
            'current_recommended_days' => 3,
            'requested_extra_days' => 5,
            'proposed_total_days' => 8,
            'reason' => 'Vendor busy.',
            'status' => MaintenanceExtensionStatus::PENDING,
            'requested_by_id' => $this->opsExecutive->id,
        ]);

        Livewire::actingAs($this->opsManager)
            ->test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->callAction('rejectExtension', data: [
                'review_notes' => 'Use backup electrical vendor instead.',
            ])
            ->assertHasNoActionErrors();

        $ext->refresh();
        $request->refresh();
        $this->assertEquals(MaintenanceExtensionStatus::REJECTED, $ext->status);
        $this->assertEquals('Use backup electrical vendor instead.', $ext->review_notes);
        $this->assertEquals(3, $request->recommended_days);
    }
}
