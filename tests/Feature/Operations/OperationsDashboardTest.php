<?php

namespace Tests\Feature\Operations;

use App\Domain\Agreement\Enums\DeboardingStatus;
use App\Domain\Agreement\Models\TenancyAgreement;
use App\Domain\Agreement\Models\TenantDeboarding;
use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Audit\Models\Audit;
use App\Domain\Auth\Enums\RoleName;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceIntake;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Party\Models\Party;
use App\Domain\Property\Models\Property;
use App\Filament\Pages\Operations\OperationsDashboard;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Database\Seeders\DefaultChartOfAccountsSeeder;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class OperationsDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DefaultChartOfAccountsSeeder::class);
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

        $this->user = User::factory()->create();
        $this->user->assignRole(RoleName::OPERATIONS_MANAGER->value);
        $this->user->branches()->attach($this->branch->id);
    }

    public function test_operations_dashboard_page_loads(): void
    {
        Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->assertSuccessful()
            ->assertSet('activeTab', 'maintenance');
    }

    public function test_tab_switching_works_smoothly(): void
    {
        Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'maintenance')
            ->assertSet('activeTab', 'maintenance')
            ->call('setTab', 'audits')
            ->assertSet('activeTab', 'audits')
            ->call('setTab', 'moveins_moveouts')
            ->assertSet('activeTab', 'moveins_moveouts')
            ->call('setTab', 'pipeline')
            ->assertSet('activeTab', 'pipeline');
    }

    public function test_pipeline_data_reflects_property_stages(): void
    {
        Property::create([
            'building_name' => 'Silver Oak',
            'code' => 'PROP-SO1',
            'status' => 'Vacant',
            'branch_id' => $this->branch->id,
        ]);

        Property::create([
            'building_name' => 'Golden Palms',
            'code' => 'PROP-GP1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);

        $opp = \App\Domain\Opportunity\Models\Opportunity::create([
            'branch_id' => $this->branch->id,
            'number' => 'OPP-OPS-01',
            'title' => 'Ops Pipeline Opp',
            'owner_name' => 'Ops Owner',
            'owner_phone' => '9999999999',
            'assigned_user_id' => $this->user->id,
            'status' => \App\Domain\Opportunity\Enums\OpportunityStatus::NEW,
        ]);

        $opp->activities()->create([
            'activity_type' => \App\Domain\Opportunity\Enums\OpportunityActivityType::CALL,
            'notes' => 'Discussed expected rent with owner',
            'performed_by' => $this->user->id,
            'performed_at' => now(),
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'pipeline');

        $data = $component->instance()->getPipelineData();
        $this->assertEquals(2, $data['total']);
        $this->assertEquals(1, $data['vacant']);
        $this->assertEquals(1, $data['occupied']);
        $this->assertEquals(50.0, $data['occupancy_rate']);
        $this->assertEquals(1, $data['active_opportunities_count']);
        $this->assertCount(1, $data['recent_opportunities']);

        $component->assertSee($this->user->name);
        $component->assertSee('Call');
        $component->assertSee('Quick Launch');
        $component->assertSee('New Lead / Opportunity');
        $this->assertCount(5, $component->instance()->getQuickActions());
    }

    public function test_maintenance_data_categorizes_by_days_and_shows_severity_and_assignee(): void
    {
        $property = Property::create([
            'building_name' => 'Maple Tower',
            'code' => 'PROP-MT1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);

        $overdueTicket = MaintenanceRequest::create([
            'property_id' => $property->id,
            'ticket_number' => 'TKT-101',
            'title' => 'Gas Leakage Emergency',
            'severity' => MaintenanceSeverity::EMERGENCY,
            'recommended_days' => 2,
            'assigned_inspector_id' => $this->user->id,
            'status' => MaintenanceStatus::CREATED,
            'branch_id' => $this->branch->id,
        ]);
        $overdueTicket->forceFill(['created_at' => now()->subDays(5)])->saveQuietly();

        MaintenanceRequest::create([
            'property_id' => $property->id,
            'ticket_number' => 'TKT-102',
            'title' => 'Broken AC Cooling',
            'severity' => MaintenanceSeverity::HIGH,
            'recommended_days' => 5,
            'assigned_inspector_id' => $this->user->id,
            'status' => MaintenanceStatus::IN_PROGRESS,
            'branch_id' => $this->branch->id,
        ]);

        MaintenanceIntake::create([
            'property_id' => $property->id,
            'title' => 'Corridor Light Flickering',
            'reported_severity' => MaintenanceSeverity::MEDIUM,
            'description' => 'Light flickers intermittently.',
            'submitted_by_id' => $this->user->id,
            'branch_id' => $this->branch->id,
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'maintenance');

        $data = $component->instance()->getMaintenanceData();
        $this->assertEquals(2, $data['total_open']);
        $this->assertEquals(1, $data['pending_intakes_count']);
        $this->assertCount(1, $data['pending_intakes']);
        $this->assertEquals(1, $data['overdue_count']);
        $this->assertEquals(1, $data['this_week_count']);
        $this->assertEquals(0, $data['due_soon_count']);
        $this->assertEquals(0, $data['later_or_unset_count']);

        $component->assertSee('Overdue');
        $component->assertSee('Due Soon (0–2 Days)');
        $component->assertSee('EMERGENCY');
        $component->assertSee('3 days overdue');
        $component->assertSee('5 days left');
        $component->assertSee($this->user->name);
        $component->assertSee('Pending Issue Reports (Intake Queue)');
        $component->assertSee('Corridor Light Flickering');
    }

    public function test_audits_data_identifies_pending_reviews(): void
    {
        $property = Property::create([
            'building_name' => 'Pine Residencies',
            'code' => 'PROP-PR1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);

        Audit::create([
            'property_id' => $property->id,
            'audit_number' => 'AUD-001',
            'audit_type' => \App\Domain\Audit\Enums\AuditType::PERIODIC,
            'status' => AuditStatus::PENDING_REVIEW,
            'scheduled_at' => now()->subDays(5),
            'recommended_days' => 2,
            'branch_id' => $this->branch->id,
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'audits');

        $data = $component->instance()->getAuditsData();
        $this->assertEquals(1, $data['pending_review_count']);
        $this->assertEquals(1, $data['overdue_count']);
        $component->assertSee('Overdue');
        $component->assertSee('3 days overdue');
    }

    public function test_extension_requests_appear_on_dashboard_and_can_be_approved(): void
    {
        $property = Property::create([
            'building_name' => 'Cedar Extension Plaza',
            'code' => 'PROP-CEP1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);

        $ticket = MaintenanceRequest::create([
            'property_id' => $property->id,
            'ticket_number' => 'TKT-EXT-01',
            'title' => 'Roof Waterproofing',
            'severity' => MaintenanceSeverity::HIGH,
            'recommended_days' => 3,
            'status' => MaintenanceStatus::IN_PROGRESS,
            'branch_id' => $this->branch->id,
        ]);

        $mntExt = \App\Domain\Maintenance\Models\MaintenanceExtensionRequest::create([
            'branch_id' => $this->branch->id,
            'maintenance_request_id' => $ticket->id,
            'current_recommended_days' => 3,
            'requested_extra_days' => 2,
            'proposed_total_days' => 5,
            'reason' => 'Rain delayed curing.',
            'requested_by_id' => $this->user->id,
        ]);

        $audit = Audit::create([
            'property_id' => $property->id,
            'audit_number' => 'AUD-EXT-01',
            'audit_type' => \App\Domain\Audit\Enums\AuditType::PERIODIC,
            'status' => AuditStatus::IN_PROGRESS,
            'recommended_days' => 2,
            'branch_id' => $this->branch->id,
        ]);

        $audExt = \App\Domain\Audit\Models\AuditExtensionRequest::create([
            'branch_id' => $this->branch->id,
            'audit_id' => $audit->id,
            'current_recommended_days' => 2,
            'requested_extra_days' => 3,
            'proposed_total_days' => 5,
            'reason' => 'Tenant unavailable.',
            'requested_by_id' => $this->user->id,
        ]);

        Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'maintenance')
            ->assertSee('Pending Resolution Extension Requests')
            ->assertSee('TKT-EXT-01')
            ->assertSee('Rain delayed curing.')
            ->call('approveMaintenanceExtension', $mntExt->id)
            ->call('setTab', 'audits')
            ->assertSee('Pending Audit Extension Requests')
            ->assertSee('AUD-EXT-01')
            ->assertSee('Tenant unavailable.')
            ->call('approveAuditExtension', $audExt->id);

        $this->assertEquals(5, $ticket->fresh()->recommended_days);
        $this->assertEquals(5, $audit->fresh()->recommended_days);
    }

    public function test_move_ins_and_deboardings_are_tracked(): void
    {
        $property = Property::create([
            'building_name' => 'Cedar Court',
            'code' => 'PROP-CC1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);

        $tenant = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Rajesh Kumar',
        ]);

        $agreement = TenancyAgreement::create([
            'property_id' => $property->id,
            'code' => 'AGR-2026-001',
            'status' => 'active',
            'start_date' => now()->addDays(5)->toDateString(),
            'rent_amount' => 35000,
            'security_deposit' => 70000,
            'branch_id' => $this->branch->id,
        ]);

        TenantDeboarding::create([
            'tenancy_agreement_id' => $agreement->id,
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'code' => 'DEB-001',
            'status' => DeboardingStatus::AUDIT_PENDING,
            'notice_date' => now()->toDateString(),
            'target_vacating_date' => now()->addDays(10)->toDateString(),
            'branch_id' => $this->branch->id,
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'pipeline');

        $data = $component->instance()->getMoveInsMoveOutsData();
        $this->assertGreaterThanOrEqual(1, $data['move_ins_count']);
        $this->assertGreaterThanOrEqual(1, $data['deboardings_count']);
    }

    public function test_renewals_data_calculates_revenue_at_risk_per_category(): void
    {
        $property = Property::create([
            'building_name' => 'Oakwood Heights',
            'code' => 'PROP-OH1',
            'status' => 'Occupied',
            'branch_id' => $this->branch->id,
        ]);

        TenancyAgreement::create([
            'property_id' => $property->id,
            'code' => 'AGR-CRIT-01',
            'status' => 'active',
            'start_date' => now()->subMonths(11)->toDateString(),
            'end_date' => now()->addDays(15)->toDateString(),
            'rent_amount' => 40000,
            'security_deposit' => 80000,
            'branch_id' => $this->branch->id,
        ]);

        TenancyAgreement::create([
            'property_id' => $property->id,
            'code' => 'AGR-UPC-01',
            'status' => 'active',
            'start_date' => now()->subMonths(10)->toDateString(),
            'end_date' => now()->addDays(45)->toDateString(),
            'rent_amount' => 30000,
            'security_deposit' => 60000,
            'branch_id' => $this->branch->id,
        ]);

        TenancyAgreement::create([
            'property_id' => $property->id,
            'code' => 'AGR-PIPE-01',
            'status' => 'active',
            'start_date' => now()->subMonths(9)->toDateString(),
            'end_date' => now()->addDays(75)->toDateString(),
            'rent_amount' => 25000,
            'security_deposit' => 50000,
            'branch_id' => $this->branch->id,
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'renewals');

        $data = $component->instance()->getRenewalsData();
        $this->assertEquals(1, $data['critical_count']);
        $this->assertEquals(40000.0, $data['critical_rent_at_risk']);
        $this->assertEquals(1, $data['upcoming_count']);
        $this->assertEquals(30000.0, $data['upcoming_rent_at_risk']);
        $this->assertEquals(1, $data['pipeline_count']);
        $this->assertEquals(25000.0, $data['pipeline_rent_at_risk']);
        $this->assertEquals(95000.0, $data['rent_at_risk']);

        $component->assertSee('40,000');
        $component->assertSee('30,000');
        $component->assertSee('25,000');
        $component->assertSee('Monthly Rent');

        // Operations Executive should NOT see the Monthly Rent column or individual rent amounts in the table
        $exec = User::factory()->create();
        $exec->assignRole(RoleName::OPERATIONS_EXECUTIVE->value);
        $exec->branches()->attach($this->branch->id);

        $execComponent = Livewire::actingAs($exec)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'renewals')
            ->assertDontSee('<th style="padding: 0.625rem 0.5rem;">Monthly Rent</th>', false)
            ->assertDontSee('<td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">', false);

        $this->assertFalse($execComponent->instance()->canViewLeaseRent());
    }
}
