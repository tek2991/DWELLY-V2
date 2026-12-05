<?php

namespace Tests\Feature\Authorization;

use App\Domain\Agreement\Enums\DeboardingStatus;
use App\Domain\Agreement\Models\TenancyAgreement;
use App\Domain\Agreement\Models\TenantDeboarding;
use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Audit\Enums\AuditType;
use App\Domain\Audit\Models\Audit;
use App\Domain\Maintenance\Enums\MaintenancePriority;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceClientQuote;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Party\Models\Party;
use App\Domain\Property\Models\Property;
use App\Filament\Clusters\AuditsCluster;
use App\Filament\Pages\Billing\FinancialOperationsHub;
use App\Filament\Pages\Operations\OperationsDashboard;
use App\Filament\Resources\Operations\AuditResource\Pages\EditAudit;
use App\Filament\Resources\Operations\AuditResource\Pages\InspectAudit;
use App\Filament\Resources\Operations\AuditResource\Pages\ReviewAudit;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\EditMaintenanceRequest;
use App\Filament\Resources\Operations\TaskResource;
use App\Filament\Resources\Operations\TenantDeboardingResource\Pages\ManageDeboardingKeys;
use App\Filament\Widgets\DashboardCadenceOverviewWidget;
use App\Filament\Widgets\MonthlyRevenueExpenseChartWidget;
use App\Filament\Widgets\PendingAuditsWidget;
use App\Filament\Widgets\PendingTasksWidget;
use App\Filament\Widgets\RecentOpportunities;
use App\Filament\Widgets\TenantTurnoverChartWidget;
use App\Filament\Widgets\UrgentMaintenanceWidget;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class FilamentUiGapsTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $opsManager;

    protected User $opsExecutive;

    protected User $accountant;

    protected User $supplyManager;

    protected User $demandManager;

    protected Property $property;

    protected Party $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->owner = User::factory()->create();
        $this->owner->assignRole('Business Owner');

        $this->opsManager = User::factory()->create();
        $this->opsManager->assignRole('Operations Manager');

        $this->opsExecutive = User::factory()->create();
        $this->opsExecutive->assignRole('Operations Executive');

        $this->accountant = User::factory()->create();
        $this->accountant->assignRole('Accountant');

        $this->supplyManager = User::factory()->create();
        $this->supplyManager->assignRole('Supply Manager');

        $this->demandManager = User::factory()->create();
        $this->demandManager->assignRole('Demand Manager');

        $org = Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);

        $branch = Branch::create([
            'organization_id' => $org->id,
            'name' => 'Guwahati Central',
            'code' => 'GH-01',
            'city' => 'Guwahati',
        ]);

        $this->property = Property::create([
            'building_name' => 'UI Gap Test Residency',
            'address_line_1' => 'MG Road, Guwahati',
            'status' => 'occupied',
            'branch_id' => $branch->id,
        ]);

        foreach ([$this->owner, $this->opsManager, $this->opsExecutive, $this->accountant, $this->supplyManager, $this->demandManager] as $user) {
            $user->branches()->attach($branch->id);
            $user->update(['default_branch_id' => $branch->id]);
        }

        $this->tenant = Party::create([
            'display_name' => 'Test Tenant',
            'phone' => '+91 91234 56789',
            'party_type' => 'individual',
        ]);
    }

    public function test_operations_executive_cannot_see_financial_quotations_or_reassign_inspector_on_maintenance_request(): void
    {
        $request = MaintenanceRequest::create([
            'property_id' => $this->property->id,
            'branch_id' => $this->property->branch_id,
            'title' => 'Pipe Leak',
            'priority' => MaintenancePriority::HIGH,
            'status' => MaintenanceStatus::SUBMITTED,
            'payer_type' => 'owner',
            'is_direct_vendor' => false,
            'assigned_inspector_id' => $this->opsExecutive->id,
        ]);

        MaintenanceClientQuote::create([
            'maintenance_request_id' => $request->id,
            'quote_number' => 'MCQ-2026-0001',
            'status' => 'pending_approval',
            'subtotal' => 5000,
            'tax_amount' => 900,
            'total_amount' => 5900,
            'owner_amount' => 5900,
            'tenant_amount' => 0,
        ]);

        // Operations Executive: hidden financial quotation panel, disabled assigned_inspector_id
        Livewire::actingAs($this->opsExecutive)
            ->test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->assertDontSee('Financial Quotations & Settlement Job')
            ->assertFormFieldIsDisabled('assigned_inspector_id')
            ->assertActionHidden('openFinancialWorkflow')
            ->assertActionHidden('createFinancialWorkflow');

        // Operations Manager: sees financial quotation panel and can assign inspector
        Livewire::actingAs($this->opsManager)
            ->test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->assertSee('Financial Quotations & Settlement Job')
            ->assertFormFieldIsEnabled('assigned_inspector_id');
    }

    public function test_operations_executive_cannot_mutate_assigned_inspector_id_via_livewire_save(): void
    {
        $request = MaintenanceRequest::create([
            'property_id' => $this->property->id,
            'branch_id' => $this->property->branch_id,
            'title' => 'AC Repair',
            'priority' => MaintenancePriority::MEDIUM,
            'status' => MaintenanceStatus::SUBMITTED,
            'assigned_inspector_id' => $this->opsExecutive->id,
        ]);

        Livewire::actingAs($this->opsExecutive)
            ->test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->fillForm([
                'assigned_inspector_id' => $this->opsManager->id,
            ])
            ->call('save');

        $this->assertEquals($this->opsExecutive->id, $request->fresh()->assigned_inspector_id);
    }

    public function test_audit_pages_and_actions_enforce_four_eyes_and_inspector_assignment_locks(): void
    {
        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::PENDING_REVIEW,
            'audit_number' => 'AUD-2026-UI01',
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
        ]);

        // Ops Executive cannot reassign inspector/reviewer or see Review action on EditAudit
        Livewire::actingAs($this->opsExecutive)
            ->test(EditAudit::class, ['record' => $audit->getKey()])
            ->assertFormFieldIsDisabled('inspector_id')
            ->assertFormFieldIsDisabled('reviewer_id')
            ->assertActionHidden('review');

        // Ops Executive is 403'd on ReviewAudit custom page
        $this->actingAs($this->opsExecutive)
            ->get(ReviewAudit::getUrl(['record' => $audit]))
            ->assertForbidden();

        // Supply Manager is 403'd on InspectAudit custom page
        $this->actingAs($this->supplyManager)
            ->get(InspectAudit::getUrl(['record' => $audit]))
            ->assertForbidden();
    }

    public function test_financial_operations_hub_actions_are_hidden_from_operations_manager(): void
    {
        Livewire::actingAs($this->opsManager)
            ->test(FinancialOperationsHub::class)
            ->assertActionHidden('recordDepositReceipt')
            ->assertActionHidden('recordDepositPlacement')
            ->assertActionHidden('recordDepositSettlement')
            ->assertActionHidden('recordInvoicePayment')
            ->assertActionHidden('recordBillPayment');

        Livewire::actingAs($this->accountant)
            ->test(FinancialOperationsHub::class)
            ->assertActionVisible('recordDepositReceipt')
            ->assertActionVisible('recordInvoicePayment')
            ->assertActionVisible('recordBillPayment');
    }

    public function test_widgets_clusters_and_pages_enforce_role_visibility(): void
    {
        // Operations Executive
        $this->actingAs($this->opsExecutive);
        $this->assertFalse(MonthlyRevenueExpenseChartWidget::canView());
        $this->assertFalse(DashboardCadenceOverviewWidget::canView());
        $this->assertFalse(PendingAuditsWidget::canView());
        $this->assertFalse(RecentOpportunities::canView());
        $this->assertTrue(UrgentMaintenanceWidget::canView());
        $this->assertTrue(PendingTasksWidget::canView());
        $this->assertTrue(AuditsCluster::canAccess());
        $this->assertTrue(OperationsDashboard::canAccess());

        // Accountant
        $this->actingAs($this->accountant);
        $this->assertTrue(MonthlyRevenueExpenseChartWidget::canView());
        $this->assertTrue(DashboardCadenceOverviewWidget::canView());
        $this->assertFalse(AuditsCluster::canAccess());
        $this->assertFalse(OperationsDashboard::canAccess());
        $this->assertFalse(TaskResource::canViewAny());

        // Supply Manager
        $this->actingAs($this->supplyManager);
        $this->assertFalse(AuditsCluster::canAccess());
        $this->assertFalse(TenantTurnoverChartWidget::canView());
        $this->assertFalse(UrgentMaintenanceWidget::canView());
        $this->assertFalse(TaskResource::canViewAny());
        $this->assertTrue(RecentOpportunities::canView());
    }
}
