<?php

namespace Tests\Feature\Maintenance;

use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Maintenance\Models\MaintenanceClientQuote;
use App\Domain\Maintenance\Models\MaintenancePayment;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Maintenance\Services\MaintenanceBillingService;
use App\Domain\Maintenance\Services\MaintenancePaymentService;
use App\Domain\Opportunity\Enums\OpportunityStatus;
use App\Domain\Opportunity\Models\Opportunity;
use App\Domain\Party\Models\Party;
use App\Filament\Pages\Billing\FinancialOperationsHub;
use App\Filament\Resources\Billing\MaintenanceQuotationResource\Pages\ManageClientQuotation;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\EditMaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\PaymentsRelationManager;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Database\Seeders\DefaultChartOfAccountsSeeder;
use Tek2991\Accounting\Enums\InvoiceStatus;
use Tek2991\Accounting\Enums\SystemRole;
use Tek2991\Accounting\Models\Account;
use Tek2991\Accounting\Models\Organization;
use Tek2991\Accounting\Services\InvoiceService;
use Tests\TestCase;

class MaintenancePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Branch $branch;
    protected Account $bankAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $org = Organization::create([
            'name' => 'Dwelly Test Org',
            'currency_code' => 'INR',
            'country_code' => 'IN',
        ]);
        $this->seed(DefaultChartOfAccountsSeeder::class);

        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Test Branch', 'code' => 'TB']);
        $this->user = User::factory()->create(['default_branch_id' => $this->branch->id]);
        $this->user->assignRole('Business Owner');
        $this->actingAs($this->user);

        $this->bankAccount = Account::whereIn('system_role', [SystemRole::Bank, SystemRole::Cash])->first()
            ?? Account::first();
    }

    public function test_multiple_pre_and_post_invoice_payments_link_to_full_amount_invoice(): void
    {
        $party = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Arjun Mehta',
            'phone' => '9876543210',
            'email' => 'arjun@example.com',
        ]);

        $opportunity = Opportunity::create([
            'branch_id' => $this->branch->id,
            'number' => 'OPP-PAY-001',
            'title' => 'Villa Civil Work',
            'status' => OpportunityStatus::READY_FOR_MOU,
            'owner_name' => 'Arjun Mehta',
            'owner_phone' => '9876543210',
            'owner_email' => 'arjun@example.com',
            'owner_party_id' => $party->id,
            'address' => '12 Palm Ave, Bengaluru',
        ]);

        $request = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'opportunity_id' => $opportunity->id,
            'owner_id' => $party->id,
            'title' => 'Full Renovation',
            'description' => 'Civil & painting works.',
            'severity' => MaintenanceSeverity::MEDIUM,
            'status' => MaintenanceStatus::CREATED,
            'payer_type' => PayerType::DWELLY_INVOICE_OWNER,
            'is_direct_vendor' => false,
            'is_dwelly_involved' => true,
            'owner_amount' => 10000,
            'total_cost' => 10000,
        ]);

        $service = app(MaintenancePaymentService::class);

        // 1. Two pre-invoice payments before the invoice is raised
        $p1 = $service->recordPayment($request, [
            'amount' => 3000,
            'payment_account_id' => $this->bankAccount->id,
            'payment_method' => 'upi',
            'payment_date' => now()->toDateString(),
            'reference' => 'UTR-PRE-001',
        ]);

        $p2 = $service->recordPayment($request, [
            'amount' => 2500,
            'payment_account_id' => $this->bankAccount->id,
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
            'reference' => 'UTR-PRE-002',
        ]);

        $this->assertNull($p1->invoice_id);
        $this->assertNull($p2->invoice_id);
        $this->assertNotEquals($p1->receipt_number, $p2->receipt_number);
        $this->assertEquals(5500.00, $request->getTotalPaidAmount());

        // 2. Generate the full-amount invoice (10,000) and post/send it
        $invoice = app(MaintenanceBillingService::class)->createMaintenanceInvoice($request, 'owner_invoice');
        app(InvoiceService::class)->post($invoice);
        $invoice->refresh();
        $p1->refresh();
        $p2->refresh();

        $this->assertEquals(10000.00, (float) $invoice->grand_total);
        $this->assertEquals(5500.00, (float) $invoice->amount_paid);
        $this->assertEquals(4500.00, (float) $invoice->balance_due);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertSame($invoice->id, $p1->invoice_id);
        $this->assertSame($invoice->id, $p2->invoice_id);

        // 3. Record final payment after invoice is raised
        $p3 = $service->recordPayment($request, [
            'amount' => 4500,
            'payment_account_id' => $this->bankAccount->id,
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
            'reference' => 'UTR-FINAL-003',
        ]);

        $invoice->refresh();
        $request->refresh();
        $this->assertSame($invoice->id, $p3->invoice_id);
        $this->assertEquals(10000.00, (float) $invoice->amount_paid);
        $this->assertEquals(0.00, (float) $invoice->balance_due);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertEquals(3, $invoice->payments()->count());
        $this->assertEquals(10000.00, $request->getTotalPaidAmount());

        // 4. Verify receipt PDF endpoint works
        $response = $this->get(route('billing.maintenance_payment.receipt', $p1));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }

    public function test_supply_manager_and_operations_manager_can_record_maintenance_payment_in_ui(): void
    {
        $party = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Kavita Rao',
            'phone' => '9876543211',
        ]);

        $opportunity = Opportunity::create([
            'branch_id' => $this->branch->id,
            'number' => 'OPP-PAY-002',
            'title' => 'Apartment Painting',
            'status' => OpportunityStatus::READY_FOR_MOU,
            'owner_name' => 'Kavita Rao',
            'owner_phone' => '9876543211',
            'owner_party_id' => $party->id,
        ]);

        $request = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'opportunity_id' => $opportunity->id,
            'owner_id' => $party->id,
            'title' => 'Painting Work',
            'description' => 'Interior painting.',
            'severity' => MaintenanceSeverity::LOW,
            'status' => MaintenanceStatus::CREATED,
            'payer_type' => PayerType::DWELLY_INVOICE_OWNER,
            'is_direct_vendor' => false,
            'is_dwelly_involved' => true,
            'owner_amount' => 5000,
            'total_cost' => 5000,
        ]);

        $supplyManager = User::factory()->create(['default_branch_id' => $this->branch->id]);
        $supplyManager->assignRole('Supply Manager');

        $opsManager = User::factory()->create(['default_branch_id' => $this->branch->id]);
        $opsManager->assignRole('Operations Manager');

        $this->assertTrue($supplyManager->can('recordPayment', $request));
        $this->assertTrue($opsManager->can('recordPayment', $request));

        // Test recording payment via EditMaintenanceRequest header action as Business Owner
        Livewire::test(EditMaintenanceRequest::class, ['record' => $request->getKey()])
            ->callAction('recordPaymentHeader', [
                'amount' => 1500,
                'payment_account_id' => $this->bankAccount->id,
                'payment_method' => 'upi',
                'payment_date' => now()->toDateString(),
                'reference' => 'UTR-UI-1',
            ])
            ->assertHasNoActionErrors();

        $this->assertEquals(1, MaintenancePayment::where('maintenance_request_id', $request->id)->count());

        // Test PaymentsRelationManager renders the payment
        Livewire::test(PaymentsRelationManager::class, [
            'ownerRecord' => $request,
            'pageClass' => EditMaintenanceRequest::class,
        ])
            ->assertSee('UTR-UI-1')
            ->assertSee('1,500.00');

        // Test FinancialOperationsHub lists pre-invoice maintenance collection
        $hub = new FinancialOperationsHub();
        $collections = $hub->getUninvoicedMaintenanceCollections();
        $found = $collections->firstWhere('id', $request->id);
        $this->assertNotNull($found);
        $this->assertEquals(1500.00, $found['total_paid']);
    }

    public function test_recording_payment_from_maintenance_quotation_links_quote_and_surfaces_in_hub(): void
    {
        $party = Party::create([
            'party_type' => 'individual',
            'display_name' => 'Rohan Shah',
            'phone' => '9876543212',
        ]);

        $opportunity = Opportunity::create([
            'branch_id' => $this->branch->id,
            'number' => 'OPP-PAY-003',
            'title' => 'Kitchen Remodel',
            'status' => OpportunityStatus::READY_FOR_MOU,
            'owner_name' => 'Rohan Shah',
            'owner_phone' => '9876543212',
            'owner_party_id' => $party->id,
        ]);

        $request = MaintenanceRequest::create([
            'branch_id' => $this->branch->id,
            'opportunity_id' => $opportunity->id,
            'owner_id' => $party->id,
            'title' => 'Kitchen Cabinets',
            'description' => 'Modular kitchen work.',
            'severity' => MaintenanceSeverity::MEDIUM,
            'status' => MaintenanceStatus::CREATED,
            'payer_type' => PayerType::DWELLY_INVOICE_OWNER,
            'is_direct_vendor' => false,
            'is_dwelly_involved' => true,
            'owner_amount' => 12000,
            'total_cost' => 12000,
        ]);

        $quote = MaintenanceClientQuote::create([
            'maintenance_request_id' => $request->id,
            'quote_number' => 'QT-PAY-001',
            'version' => 1,
            'subtotal_amount' => 10000,
            'total_amount' => 12000,
            'owner_amount' => 12000,
            'status' => 'approved',
        ]);
        $request->update(['current_client_quote_id' => $quote->id]);

        Livewire::test(ManageClientQuotation::class, ['record' => $quote->getKey()])
            ->callAction('recordQuotePayment', [
                'amount' => 4000,
                'payment_account_id' => $this->bankAccount->id,
                'payment_method' => 'bank_transfer',
                'payment_date' => now()->toDateString(),
                'reference' => 'UTR-QT-1',
            ])
            ->assertHasNoActionErrors();

        $payment = MaintenancePayment::where('maintenance_request_id', $request->id)->first();
        $this->assertNotNull($payment);
        $this->assertSame($quote->id, $payment->maintenance_client_quote_id);
        $this->assertEquals(4000.00, (float) $quote->payments()->sum('amount'));

        $hub = new FinancialOperationsHub();
        $found = $hub->getUninvoicedMaintenanceCollections()->firstWhere('id', $request->id);
        $this->assertNotNull($found);
        $this->assertSame('QT-PAY-001', $found['quote_number']);
        $this->assertEquals(12000.00, $found['quote_total']);
        $this->assertEquals(4000.00, $found['total_paid']);
    }
}
