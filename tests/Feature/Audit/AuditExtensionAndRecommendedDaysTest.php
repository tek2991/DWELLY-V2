<?php

namespace Tests\Feature\Audit;

use App\Domain\Audit\Enums\AuditExtensionStatus;
use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Audit\Enums\AuditType;
use App\Domain\Audit\Models\Audit;
use App\Domain\Audit\Models\AuditExtensionRequest;
use App\Domain\Property\Models\Property;
use App\Domain\Auth\Enums\RoleName;
use App\Filament\Resources\Operations\AuditResource\Pages\EditAudit;
use App\Filament\Resources\Operations\AuditResource\Pages\InspectAudit;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class AuditExtensionAndRecommendedDaysTest extends TestCase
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
            'building_name' => 'Birch Residency',
            'code' => 'PROP-BIR1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);
    }

    public function test_audit_recommended_days_and_timeline_calculation(): void
    {
        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::IN_PROGRESS,
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
            'scheduled_at' => now(),
            'recommended_days' => 4,
        ]);

        $this->assertEquals(4, $audit->getDaysRemaining());
        $this->assertEquals('4 days left', $audit->getDaysRemainingLabel());

        $audit->update(['scheduled_at' => now()->subDays(6)]);
        $this->assertEquals(-2, $audit->getDaysRemaining());
        $this->assertEquals('2 days overdue', $audit->getDaysRemainingLabel());
    }

    public function test_executive_can_request_audit_extension_and_manager_can_approve(): void
    {
        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::IN_PROGRESS,
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
            'scheduled_at' => now(),
            'recommended_days' => 3,
        ]);

        // Executive requests extension from InspectAudit page
        Livewire::actingAs($this->opsExecutive)
            ->test(InspectAudit::class, ['record' => $audit])
            ->assertActionVisible('requestExtension')
            ->assertActionHidden('approveExtension')
            ->assertActionHidden('rejectExtension')
            ->callAction('requestExtension', data: [
                'requested_extra_days' => 4,
                'reason' => 'Tenant requested rescheduling.',
            ])
            ->assertHasNoActionErrors();

        $ext = AuditExtensionRequest::first();
        $this->assertNotNull($ext);
        $this->assertEquals(AuditExtensionStatus::PENDING, $ext->status);
        $this->assertEquals(3, $ext->current_recommended_days);
        $this->assertEquals(4, $ext->requested_extra_days);
        $this->assertEquals(7, $ext->proposed_total_days);

        // Manager approves (+3 days) from EditAudit page
        Livewire::actingAs($this->opsManager)
            ->test(EditAudit::class, ['record' => $audit->getKey()])
            ->assertActionVisible('approveExtension')
            ->assertActionVisible('rejectExtension')
            ->callAction('approveExtension', data: [
                'approved_extra_days' => 3,
                'review_notes' => 'Approved 3 extra days.',
            ])
            ->assertHasNoActionErrors();

        $ext->refresh();
        $audit->refresh();
        $this->assertEquals(AuditExtensionStatus::APPROVED, $ext->status);
        $this->assertEquals($this->opsManager->id, $ext->reviewed_by_id);
        $this->assertEquals(6, $audit->recommended_days);
    }

    public function test_manager_can_reject_audit_extension(): void
    {
        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::IN_PROGRESS,
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
            'scheduled_at' => now(),
            'recommended_days' => 2,
        ]);

        $ext = AuditExtensionRequest::create([
            'branch_id' => $this->branch->id,
            'audit_id' => $audit->id,
            'current_recommended_days' => 2,
            'requested_extra_days' => 5,
            'proposed_total_days' => 7,
            'reason' => 'Busy schedule.',
            'status' => AuditExtensionStatus::PENDING,
            'requested_by_id' => $this->opsExecutive->id,
        ]);

        Livewire::actingAs($this->opsManager)
            ->test(EditAudit::class, ['record' => $audit->getKey()])
            ->callAction('rejectExtension', data: [
                'review_notes' => 'Complete within original schedule.',
            ])
            ->assertHasNoActionErrors();

        $ext->refresh();
        $audit->refresh();
        $this->assertEquals(AuditExtensionStatus::REJECTED, $ext->status);
        $this->assertEquals('Complete within original schedule.', $ext->review_notes);
        $this->assertEquals(2, $audit->recommended_days);
    }
}
