<?php

namespace Tests\Feature\Maintenance;

use App\Domain\Agreement\Models\TenancyAgreement;
use App\Domain\Agreement\Models\TenancyRole;
use App\Domain\Auth\Enums\RoleName;
use App\Domain\Maintenance\Enums\MaintenancePriority;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Maintenance\Models\MaintenanceClientQuote;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Maintenance\Models\MaintenanceRequestItem;
use App\Domain\Maintenance\Models\MaintenanceVendorQuote;
use App\Domain\Maintenance\Services\MaintenanceBillingService;
use App\Domain\Party\Models\Party;
use App\Domain\Property\Models\Property;
use App\Filament\Resources\Administration\AuditLogResource;
use App\Filament\Resources\Billing\MaintenanceQuotationResource\Pages\ListMaintenanceQuotations;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\CreateMaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\EditMaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\ListMaintenanceRequests;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\VerificationAuditRelationManager;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tek2991\Accounting\Enums\AccountType;
use Tek2991\Accounting\Models\Account;
use Tek2991\Accounting\Models\DocumentSequence;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class MaintenanceWorkflowHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected User $owner;

    protected User $opsManager;

    protected User $opsExecutive;

    protected User $accountant;

    protected Property $property;

    protected Party $ownerParty;

    protected Party $tenantParty;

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
            'name' => 'Bangalore Central',
            'code' => 'BLR-01',
            'city' => 'Bangalore',
        ]);

        $this->owner = User::factory()->create();
        $this->owner->assignRole(RoleName::BUSINESS_OWNER->value);
        $this->owner->branches()->attach($this->branch->id);

        $this->opsManager = User::factory()->create();
        $this->opsManager->assignRole(RoleName::OPERATIONS_MANAGER->value);
        $this->opsManager->branches()->attach($this->branch->id);

        $this->opsExecutive = User::factory()->create();
        $this->opsExecutive->assignRole(RoleName::OPERATIONS_EXECUTIVE->value);
        $this->opsExecutive->branches()->attach($this->branch->id);

        $this->accountant = User::factory()->create();
        $this->accountant->assignRole(RoleName::ACCOUNTANT->value);
        $this->accountant->branches()->attach($this->branch->id);

        $this->property = Property::create([
            'branch_id' => $this->branch->id,
            'building_name' => 'Emerald Heights 101',
            'status' => 'occupied',
        ]);

        $this->ownerParty = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Ramesh Owner',
            'email' => 'ramesh@dwelly.test',
        ]);

        $this->tenantParty = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Suresh Tenant',
            'email' => 'suresh@dwelly.test',
        ]);

        $agreement = TenancyAgreement::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'code' => 'TNC-HARD-01',
            'status' => 'active',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(11)->toDateString(),
            'rent_amount' => 25000,
            'security_deposit' => 50000,
        ]);
        TenancyRole::create([
            'tenancy_agreement_id' => $agreement->id,
            'party_id' => $this->tenantParty->id,
            'role_type' => 'Primary Tenant',
            'is_primary' => true,
        ]);

        Account::create([
            'code' => '4000',
            'name' => 'Maintenance Income',
            'type' => AccountType::Revenue,
            'status' => 'active',
            'is_system' => true,
        ]);

        Account::create([
            'code' => '5000',
            'name' => 'Maintenance Expense',
            'type' => AccountType::Expense,
            'status' => 'active',
            'is_system' => true,
        ]);

        DocumentSequence::create([
            'document_type' => 'invoice',
            'prefix' => 'INV-',
            'next_number' => 1,
        ]);

        DocumentSequence::create([
            'document_type' => 'bill',
            'prefix' => 'BILL-',
            'next_number' => 1,
        ]);
    }

    public function test_operations_executive_can_create_ticket_without_payer_and_cannot_attribute_fault(): void
    {
        $livewire = Livewire::actingAs($this->opsExecutive)
            ->test(CreateMaintenanceRequest::class)
            ->assertSuccessful();

        $schema = $livewire->instance()->getSchema('form');
        $this->assertTrue($schema->getComponent('payer_type')->isDisabled());

        // Even if payload tries to inject payer_type, backend strips it
        $livewire->set('data.property_id', $this->property->id)
            ->set('data.title', 'Living Room Ceiling Leak')
            ->set('data.priority', 'high')
            ->set('data.reporter_type', 'tenant')
            ->set('data.description', 'Water dripping near AC duct.')
            ->set('data.payer_type', 'owner')
            ->set('data.is_direct_vendor', 1)
            ->call('create')
            ->assertHasNoFormErrors();

        $ticket = MaintenanceRequest::first();
        $this->assertNotNull($ticket);
        $this->assertNull($ticket->payer_type);
        $this->assertFalse((bool) $ticket->is_direct_vendor);
        $this->assertEquals(MaintenanceStatus::SUBMITTED, $ticket->status);

        // No broken blank placeholder item is created automatically
        $this->assertCount(0, $ticket->items);
    }

    public function test_operations_executive_cannot_close_ticket_or_generate_accounting_documents_in_ui(): void
    {
        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'owner_id' => $this->ownerParty->id,
            'tenant_id' => $this->tenantParty->id,
            'title' => 'Kitchen Pipe Leak',
            'description' => 'Under-sink leak.',
            'priority' => MaintenancePriority::HIGH,
            'status' => MaintenanceStatus::WORK_COMPLETED,
            'payer_type' => PayerType::OWNER,
            'is_direct_vendor' => false,
            'total_cost' => 3000.00,
            'client_accepted_at' => now(),
            'client_accepted_by_name' => 'Ramesh Owner',
        ]);

        $vendorParty = Party::create([
            'party_type' => 'organization',
            'display_name' => 'QuickPlumb Services',
        ]);

        MaintenanceVendorQuote::create([
            'maintenance_request_id' => $ticket->id,
            'vendor_party_id' => $vendorParty->id,
            'trade_title' => 'Plumbing',
            'quoted_cost' => 2200.00,
            'is_awarded' => true,
            'status' => 'awarded',
        ]);

        // Edit page: Operations Executive cannot see closeTicket, payer_type is disabled, and cannot overwrite payer_type
        $editTest = Livewire::actingAs($this->opsExecutive)
            ->test(EditMaintenanceRequest::class, ['record' => $ticket->getRouteKey()])
            ->assertSuccessful()
            ->assertActionHidden('closeTicket')
            ->assertActionHidden('createFinancialWorkflow');

        $this->assertTrue($editTest->instance()->getSchema('form')->getComponent('payer_type')->isDisabled());

        // Attempting to tamper with payer_type on an unlocked ticket as Operations Executive must not mutate payer_type
        $unlockedTicket = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'owner_id' => $this->ownerParty->id,
            'title' => 'Unlocked Ticket Tamper Check',
            'description' => 'Check fault attribution guard.',
            'priority' => MaintenancePriority::MEDIUM,
            'status' => MaintenanceStatus::SUBMITTED,
            'payer_type' => PayerType::OWNER,
            'is_direct_vendor' => false,
        ]);

        Livewire::actingAs($this->opsExecutive)
            ->test(EditMaintenanceRequest::class, ['record' => $unlockedTicket->getRouteKey()])
            ->assertSuccessful()
            ->set('data.title', 'Updated Title By Exec')
            ->set('data.payer_type', 'tenant')
            ->set('data.is_direct_vendor', 1)
            ->call('save')
            ->assertHasNoFormErrors();

        $unlockedTicket->refresh();
        $this->assertEquals('Updated Title By Exec', $unlockedTicket->title);
        $this->assertEquals(PayerType::OWNER, $unlockedTicket->payer_type);
        $this->assertFalse((bool) $unlockedTicket->is_direct_vendor);

        // Table: Operations Executive cannot see closeTicket row action
        Livewire::actingAs($this->opsExecutive)
            ->test(ListMaintenanceRequests::class)
            ->assertSuccessful()
            ->assertTableActionHidden('closeTicket', $ticket);

        // Relation Manager: Operations Executive cannot see invoice, bill, or audit trigger actions
        Livewire::actingAs($this->opsExecutive)
            ->test(VerificationAuditRelationManager::class, [
                'ownerRecord' => $ticket,
                'pageClass' => EditMaintenanceRequest::class,
            ])
            ->assertSuccessful()
            ->assertTableActionHidden('generateClientInvoice')
            ->assertTableActionHidden('generateVendorBills')
            ->assertTableActionHidden('triggerOptionalAudit');

        // Operations Manager CAN see closeTicket, generateClientInvoice, generateVendorBills, and triggerOptionalAudit
        Livewire::actingAs($this->opsManager)
            ->test(EditMaintenanceRequest::class, ['record' => $ticket->getRouteKey()])
            ->assertSuccessful()
            ->assertActionVisible('closeTicket');

        Livewire::actingAs($this->opsManager)
            ->test(VerificationAuditRelationManager::class, [
                'ownerRecord' => $ticket,
                'pageClass' => EditMaintenanceRequest::class,
            ])
            ->assertSuccessful()
            ->assertTableActionVisible('generateClientInvoice')
            ->assertTableActionVisible('generateVendorBills')
            ->assertTableActionVisible('triggerOptionalAudit');
    }

    public function test_accountant_cannot_approve_quotation_from_table_and_can_only_view(): void
    {
        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'owner_id' => $this->ownerParty->id,
            'title' => 'Water Heater Replacement',
            'status' => MaintenanceStatus::QUOTATION_PENDING,
            'payer_type' => PayerType::OWNER,
            'is_direct_vendor' => false,
        ]);

        $quote = MaintenanceClientQuote::create([
            'maintenance_request_id' => $ticket->id,
            'quote_number' => 'QTE-2026-ACCT1',
            'status' => 'pending_approval',
            'total_amount' => 5000.00,
            'owner_amount' => 5000.00,
        ]);

        Livewire::actingAs($this->accountant)
            ->test(ListMaintenanceQuotations::class)
            ->assertSuccessful()
            ->assertTableActionHidden('approveQuote', $quote);

        Livewire::actingAs($this->opsManager)
            ->test(ListMaintenanceQuotations::class)
            ->assertSuccessful()
            ->assertTableActionVisible('approveQuote', $quote);

        // Operations Manager can approve quote via table action (routed through MaintenanceBillingService)
        $proofFile = UploadedFile::fake()->create('approval.pdf', 100);
        Livewire::actingAs($this->opsManager)
            ->test(ListMaintenanceQuotations::class)
            ->callTableAction('approveQuote', $quote, [
                'approval_notes' => 'Owner approved via WhatsApp',
                'approval_proof_files' => [$proofFile],
            ])
            ->assertHasNoTableActionErrors();

        $this->assertEquals('approved', $quote->fresh()->status);
        $this->assertEquals(MaintenanceStatus::QUOTATION_APPROVED, $ticket->fresh()->status);
    }

    public function test_maintenance_models_log_activity_and_accountant_can_see_them_in_audit_log(): void
    {
        $this->actingAs($this->opsManager);

        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'owner_id' => $this->ownerParty->id,
            'title' => 'Main Door Lock Repair',
            'status' => MaintenanceStatus::SUBMITTED,
            'payer_type' => PayerType::OWNER,
        ]);

        $ticket->update(['status' => MaintenanceStatus::QUOTATION_PENDING]);

        $quote = MaintenanceClientQuote::create([
            'maintenance_request_id' => $ticket->id,
            'quote_number' => 'QTE-2026-LOG01',
            'status' => 'draft',
            'margin_percentage' => 15.00,
            'total_amount' => 3500.00,
        ]);

        $vendorParty = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Raju Locksmith',
        ]);

        $vendorQuote = MaintenanceVendorQuote::create([
            'maintenance_request_id' => $ticket->id,
            'vendor_party_id' => $vendorParty->id,
            'trade_title' => 'Carpentry',
            'quoted_cost' => 2500.00,
        ]);

        $this->assertTrue(
            Activity::where('log_name', 'maintenance')
                ->where('subject_type', MaintenanceRequest::class)
                ->where('subject_id', $ticket->id)
                ->where('event', 'updated')
                ->exists()
        );

        $this->assertTrue(
            Activity::where('log_name', 'maintenance')
                ->where('subject_type', MaintenanceClientQuote::class)
                ->where('subject_id', $quote->id)
                ->exists()
        );

        $this->assertTrue(
            Activity::where('log_name', 'maintenance')
                ->where('subject_type', MaintenanceVendorQuote::class)
                ->where('subject_id', $vendorQuote->id)
                ->exists()
        );

        $this->actingAs($this->accountant);
        $visibleIds = AuditLogResource::getEloquentQuery()->pluck('subject_type')->all();
        $this->assertContains(MaintenanceClientQuote::class, $visibleIds);
        $this->assertContains(MaintenanceRequest::class, $visibleIds);
    }

    public function test_duplicate_invoice_bill_and_work_order_issuance_are_blocked(): void
    {
        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'owner_id' => $this->ownerParty->id,
            'title' => 'Balcony Tile Repair',
            'status' => MaintenanceStatus::WORK_COMPLETED,
            'payer_type' => PayerType::OWNER,
            'total_cost' => 4000.00,
        ]);

        $vendorParty = Party::create([
            'party_type' => 'organization',
            'display_name' => 'TileMaster Co',
        ]);

        $vendorQuote = MaintenanceVendorQuote::create([
            'maintenance_request_id' => $ticket->id,
            'vendor_party_id' => $vendorParty->id,
            'trade_title' => 'Tiling',
            'quoted_cost' => 3000.00,
        ]);

        $clientQuote = MaintenanceClientQuote::create([
            'maintenance_request_id' => $ticket->id,
            'quote_number' => 'QTE-2026-DUP01',
            'status' => 'approved',
            'total_amount' => 4000.00,
        ]);

        $billingService = app(MaintenanceBillingService::class);
        $billingService->awardVendorQuotesAndIssueWorkOrders($clientQuote, [$vendorQuote->id]);

        try {
            $billingService->awardVendorQuotesAndIssueWorkOrders($clientQuote->fresh(), [$vendorQuote->id]);
            $this->fail('Expected RuntimeException on duplicate work order issuance.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already been issued', $e->getMessage());
        }

        $billingService->createVendorBillForQuote($vendorQuote->fresh());
        try {
            $billingService->createVendorBillForQuote($vendorQuote->fresh());
            $this->fail('Expected InvalidArgumentException on duplicate vendor bill.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('already exists', $e->getMessage());
        }

        $billingService->createMaintenanceInvoice($ticket->fresh(), 'owner_invoice');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already exists');
        $billingService->createMaintenanceInvoice($ticket->fresh(), 'owner_invoice');
    }

    public function test_split_payer_generates_both_owner_and_tenant_invoices(): void
    {
        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'owner_id' => $this->ownerParty->id,
            'tenant_id' => $this->tenantParty->id,
            'title' => 'Shared Plumbing & Tap Damage',
            'status' => MaintenanceStatus::WORK_COMPLETED,
            'payer_type' => PayerType::SPLIT,
            'is_direct_vendor' => false,
            'total_cost' => 2360.00,
            'owner_amount' => 1180.00,
            'tenant_amount' => 1180.00,
            'client_accepted_at' => now(),
            'client_accepted_by_name' => 'Both Parties',
        ]);

        $quote = MaintenanceClientQuote::create([
            'maintenance_request_id' => $ticket->id,
            'quote_number' => 'QTE-2026-SPLIT2',
            'status' => 'approved',
            'subtotal_amount' => 2000.00,
            'gst_percentage' => 18.00,
            'tax_amount' => 360.00,
            'total_amount' => 2360.00,
            'owner_amount' => 1180.00,
            'tenant_amount' => 1180.00,
        ]);
        $ticket->update(['current_client_quote_id' => $quote->id]);

        Livewire::actingAs($this->opsManager)
            ->test(VerificationAuditRelationManager::class, [
                'ownerRecord' => $ticket,
                'pageClass' => EditMaintenanceRequest::class,
            ])
            ->assertTableActionVisible('generateClientInvoice')
            ->callTableAction('generateClientInvoice', null, [
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(7)->toDateString(),
                'notes' => 'Split maintenance charge',
            ])
            ->assertHasNoTableActionErrors()
            ->assertTableActionHidden('generateClientInvoice');

        $ticket->refresh();
        $this->assertNotNull($ticket->owner_invoice_id);
        $this->assertNotNull($ticket->tenant_invoice_id);
        $this->assertNotEquals($ticket->owner_invoice_id, $ticket->tenant_invoice_id);
        $this->assertEquals(MaintenanceStatus::INVOICED, $ticket->status);
        $this->assertEquals(1180.00, (float) $ticket->ownerInvoice->grand_total);
        $this->assertEquals(1180.00, (float) $ticket->tenantInvoice->grand_total);
    }

    public function test_items_relation_manager_allows_deleting_item_before_lock_and_status_transitions_are_guarded(): void
    {
        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'property_id' => $this->property->id,
            'owner_id' => $this->ownerParty->id,
            'title' => 'Bathroom Tile Grouting',
            'status' => MaintenanceStatus::SUBMITTED,
            'payer_type' => PayerType::OWNER,
        ]);

        $item = MaintenanceRequestItem::create([
            'maintenance_request_id' => $ticket->id,
            'issue_description' => 'Accidental duplicate defect',
            'repair_action' => 'Re-grout',
        ]);

        $photo = UploadedFile::fake()->image('defect.jpg');
        $item->addMedia($photo)->toMediaCollection('issue_photos');

        Livewire::actingAs($this->opsExecutive)
            ->test(ItemsRelationManager::class, [
                'ownerRecord' => $ticket,
                'pageClass' => EditMaintenanceRequest::class,
            ])
            ->assertTableActionVisible('delete', $item)
            ->callTableAction('delete', $item);

        $this->assertDatabaseMissing('maintenance_request_items', ['id' => $item->id]);

        // Status transition guards
        $this->assertTrue(MaintenanceStatus::SUBMITTED->canTransitionTo(MaintenanceStatus::IN_PROGRESS));
        $this->assertTrue(MaintenanceStatus::WORK_COMPLETED->canTransitionTo(MaintenanceStatus::CLOSED));
        $this->assertFalse(MaintenanceStatus::CLOSED->canTransitionTo(MaintenanceStatus::SUBMITTED));
        $this->assertFalse(MaintenanceStatus::CANCELLED->canTransitionTo(MaintenanceStatus::IN_PROGRESS));
    }
}
