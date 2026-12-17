<?php

namespace Tests\Feature\Maintenance;

use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Maintenance\Models\MaintenanceClientQuote;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Maintenance\Services\MaintenanceBillingService;
use App\Domain\Maintenance\Services\MaintenanceQuotationService;
use App\Domain\Mou\Enums\MouType;
use App\Domain\Mou\Models\Mou;
use App\Domain\Mou\Services\MouService;
use App\Domain\Opportunity\Enums\MouStatus;
use App\Domain\Opportunity\Enums\OpportunityStatus;
use App\Domain\Opportunity\Models\Opportunity;
use App\Domain\Party\Models\Party;
use App\Domain\Property\Services\PropertyOnboardingService;
use App\Filament\Pages\Billing\FinancialOperationsHub;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\CreateMaintenanceRequest;
use App\Filament\Resources\Operations\OpportunityResource\Pages\ViewOpportunity;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Database\Seeders\DefaultChartOfAccountsSeeder;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class PreMouMaintenanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(DefaultChartOfAccountsSeeder::class);

        $org = Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);

        $this->branch = Branch::create([
            'organization_id' => $org->id,
            'name' => 'Main HQ Branch',
            'code' => 'HQ-01',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create();
        $this->user->assignRole('Business Owner');
        $this->actingAs($this->user);
    }

    public function test_pre_mou_renovation_workflow_from_basic_party_resolution_to_collections_and_onboarding_mapping(): void
    {
        $opportunity = Opportunity::create([
            'branch_id' => $this->branch->id,
            'number' => 'OPP-2026-0001',
            'title' => 'Sunrise Villa Renovation Lead',
            'status' => OpportunityStatus::MOU_CREATED,
            'owner_name' => 'Ramesh Kumar',
            'owner_phone' => '9876543210',
            'owner_email' => 'ramesh@example.com',
            'address' => '42 MG Road, Bengaluru',
            'expected_rent' => 35000,
        ]);

        $mou = Mou::create([
            'branch_id' => $this->branch->id,
            'number' => 'MOU-2026-0001',
            'opportunity_id' => $opportunity->id,
            'type' => MouType::ONBOARDING,
            'status' => MouStatus::DRAFT,
        ]);

        // 1. Resolve Party with only basic details (no PAN or parent_name)
        app(MouService::class)->resolveParty($mou, [
            'action_type' => 'create_new',
            'party_type' => 'individual',
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'email' => 'ramesh@example.com',
            'address' => '42 MG Road, Bengaluru',
        ]);

        $mou->refresh();
        $opportunity->refresh();

        $this->assertNotNull($mou->party_id);
        $this->assertSame($mou->party_id, $opportunity->owner_party_id);

        // 2. Initiate Pre-MOU Maintenance Request without property_id
        $request = MaintenanceRequest::create([
            'mou_id' => $mou->id,
            'title' => 'Full Interior Painting & Plumbing Fix',
            'description' => 'Pre-onboarding civil renovation work.',
            'severity' => MaintenanceSeverity::MEDIUM,
            'status' => MaintenanceStatus::DRAFT,
            'payer_type' => PayerType::DWELLY_INVOICE_OWNER,
            'is_direct_vendor' => false,
            'is_dwelly_involved' => true,
            'owner_amount' => 25000,
            'total_cost' => 25000,
        ]);

        $this->assertNull($request->property_id);
        $this->assertTrue($request->isPreMou());
        $this->assertSame($mou->party_id, $request->owner_id);
        $this->assertSame($opportunity->id, $request->opportunity_id);
        $this->assertSame($this->branch->id, $request->branch_id);
        $this->assertStringContainsString('Sunrise Villa Renovation Lead', $request->getTargetLabel());
        $this->assertStringContainsString('MOU-2026-0001', $request->getTargetLabel());

        // 3. Create & Approve Client Quote (reusing existing quote approval flow)
        $quote = MaintenanceClientQuote::create([
            'maintenance_request_id' => $request->id,
            'quote_number' => 'MCQ-2026-0001',
            'version' => 1,
            'subtotal_amount' => 25000,
            'total_amount' => 25000,
            'owner_amount' => 25000,
            'tenant_amount' => 0,
            'dwelly_amount' => 0,
            'status' => 'pending',
        ]);

        $request->update(['current_client_quote_id' => $quote->id]);

        app(MaintenanceQuotationService::class)->approveClientQuote($quote, 'Approved via WhatsApp by owner');
        $request->refresh();
        $this->assertSame(MaintenanceStatus::QUOTATION_APPROVED, $request->status);

        // 4. Manually generate Owner Invoice (like VerificationAuditRelationManager does after owner confirmation)
        $invoice = app(MaintenanceBillingService::class)->createMaintenanceInvoice($request, 'owner_invoice');
        $this->assertNotNull($invoice->id);
        $this->assertGreaterThan(0, (float) $invoice->balance_due);

        // 5. Verify it appears in Collections & Deposits Desk as Pre-MOU
        $hub = new FinancialOperationsHub();
        $allMaintInvoices = $hub->getMaintenanceInvoices();
        $found = $allMaintInvoices->firstWhere('id', $invoice->id);

        $this->assertNotNull($found);
        $this->assertTrue($found['is_pre_mou']);
        $this->assertSame('Sunrise Villa Renovation Lead', $found['property_name']);
        $this->assertSame('MOU MOU-2026-0001', $found['property_code']);

        $hub->maintenanceSubFilter = 'pre_mou';
        $this->assertNotNull($hub->getMaintenanceInvoices()->firstWhere('id', $invoice->id));

        // 6. Convert MOU to Property and verify automatic backfill
        $mou->update(['status' => MouStatus::VERIFIED]);
        $property = app(PropertyOnboardingService::class)->createPropertyFromMou($mou);

        $request->refresh();
        $this->assertSame($property->id, $request->property_id);
        $this->assertFalse($request->isPreMou());

        // 7. Collections & Deposits Desk now shows the real Property instead of Pre-MOU
        $hub->maintenanceSubFilter = 'all';
        $updatedFound = $hub->getMaintenanceInvoices()->firstWhere('id', $invoice->id);
        $this->assertNotNull($updatedFound);
        $this->assertFalse($updatedFound['is_pre_mou']);
        $this->assertSame('Sunrise Villa Renovation Lead', $updatedFound['property_name']);
    }

    public function test_opportunity_based_pre_mou_maintenance_without_mou_record(): void
    {
        $party = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Contracting Owner',
            'phone' => '9876540001',
            'email' => 'contract@example.com',
        ]);

        $opportunity = Opportunity::create([
            'branch_id' => $this->branch->id,
            'number' => 'OPP-PREMOU-002',
            'title' => 'Pre-MOU Civil Work Lead',
            'status' => OpportunityStatus::READY_FOR_MOU,
            'owner_name' => 'Contracting Owner',
            'owner_phone' => '9876540001',
            'owner_email' => 'contract@example.com',
            'owner_party_id' => $party->id,
            'address' => '100 Civil Lane, Bengaluru',
            'expected_rent' => 40000,
        ]);

        $convertedOpportunity = Opportunity::create([
            'branch_id' => $this->branch->id,
            'number' => 'OPP-CONVERTED-001',
            'title' => 'Already Converted Lead',
            'status' => OpportunityStatus::CONVERTED,
            'owner_name' => 'Contracting Owner',
            'owner_phone' => '9876540001',
            'owner_party_id' => $party->id,
        ]);

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->assertActionVisible('initiateMaintenance');

        Livewire::withQueryParams(['opportunity_id' => $opportunity->id])
            ->test(CreateMaintenanceRequest::class)
            ->assertDontSee('OPP-CONVERTED-001')
            ->assertFormSet([
                'target_type' => 'pre_mou',
                'opportunity_id' => $opportunity->id,
            ])
            ->assertFormFieldIsVisible('opportunity_id')
            ->assertFormFieldIsHidden('property_id')
            ->fillForm([
                'target_type' => 'property',
            ])
            ->assertFormFieldIsVisible('property_id')
            ->assertFormFieldIsHidden('opportunity_id')
            ->assertFormSet([
                'opportunity_id' => null,
            ])
            ->fillForm([
                'target_type' => 'pre_mou',
                'opportunity_id' => $opportunity->id,
                'title' => 'Bathroom Waterproofing Before MOU',
                'description' => 'Civil contractor work prior to MOU signing.',
                'severity' => MaintenanceSeverity::MEDIUM->value,
                'payer_type' => 'owner',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $request = MaintenanceRequest::where('opportunity_id', $opportunity->id)->first();
        $this->assertNotNull($request);
        $this->assertNull($request->mou_id);
        $this->assertNull($request->property_id);
        $this->assertSame($party->id, $request->owner_id);
        $this->assertTrue($request->isPreMou());
    }
}
