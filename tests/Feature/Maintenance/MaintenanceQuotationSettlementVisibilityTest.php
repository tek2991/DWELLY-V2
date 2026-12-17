<?php

namespace Tests\Feature\Maintenance;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Maintenance\Models\MaintenanceClientQuote;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Property\Models\Property;
use App\Filament\Resources\Billing\MaintenanceQuotationResource\Pages\ManageQuotationSettlement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MaintenanceQuotationSettlementVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected MaintenanceClientQuote $quote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $property = Property::create([
            'building_name' => 'Grand Orchid 102',
            'status' => 'active',
        ]);

        $request = MaintenanceRequest::create([
            'ticket_number' => 'MNT-2026-00088',
            'property_id' => $property->id,
            'title' => 'Kitchen Cabinet Overhaul',
            'status' => MaintenanceStatus::IN_PROGRESS,
            'payer_type' => PayerType::OWNER,
        ]);

        $this->quote = MaintenanceClientQuote::create([
            'quote_number' => 'QT-2026-SETTLE-VIS',
            'maintenance_request_id' => $request->id,
            'status' => 'approved',
            'subtotal_amount' => 12000.00,
            'margin_amount' => 2000.00,
            'margin_percentage' => 20.00,
            'gst_percentage' => 18.00,
            'tax_amount' => 2160.00,
            'total_amount' => 14160.00,
        ]);
    }

    public function test_business_owner_city_manager_and_accountant_can_see_financial_equation_and_cards(): void
    {
        $allowedRoles = [
            RoleName::BUSINESS_OWNER->value,
            RoleName::CITY_MANAGER->value,
            RoleName::ACCOUNTANT->value,
        ];

        foreach ($allowedRoles as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);

            Livewire::actingAs($user)
                ->test(ManageQuotationSettlement::class, [
                    'record' => $this->quote->getRouteKey(),
                ])
                ->assertSuccessful()
                ->assertSee('Receivable / Client Invoice')
                ->assertSee('Payable / Vendor Bills')
                ->assertSee('Tax Component (GST)')
                ->assertSee('Net Dwelly Margin')
                ->assertSee('Financial Equation:');
        }
    }

    public function test_operations_manager_cannot_see_financial_equation_or_cost_tax_margin_cards(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleName::OPERATIONS_MANAGER->value);

        Livewire::actingAs($user)
            ->test(ManageQuotationSettlement::class, [
                'record' => $this->quote->getRouteKey(),
            ])
            ->assertSuccessful()
            ->assertSee('Receivable / Client Invoice')
            ->assertDontSee('Payable / Vendor Bills')
            ->assertDontSee('Tax Component (GST)')
            ->assertDontSee('Net Dwelly Margin')
            ->assertDontSee('Internal Cost Impact')
            ->assertDontSee('Financial Equation:');
    }
}
