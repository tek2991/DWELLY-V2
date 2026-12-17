<?php

namespace Tests\Feature\Operations;

use App\Domain\Maintenance\Enums\MaintenanceExtensionStatus;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceExtensionRequest;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Maintenance\Models\MaintenanceRequestDateLog;
use App\Domain\Property\Models\Property;
use App\Filament\Pages\Operations\OperationsDashboard;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\CreateMaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\EditMaintenanceRequest;
use App\Models\Branch;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class MaintenanceRecommendedDateTest extends TestCase
{
    use RefreshDatabase;

    protected User $opsManager;

    protected User $opsExecutive;

    protected Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $org = Organization::create([
            'name' => 'Test Org',
            'currency_code' => 'INR',
            'financial_year_start_month' => 4,
        ]);

        $branch = Branch::create([
            'organization_id' => $org->id,
            'name' => 'Test Branch',
            'code' => 'TB1',
            'city' => 'Bengaluru',
        ]);

        $this->opsManager = User::factory()->create();
        $this->opsManager->branches()->attach($branch);
        $this->opsManager->assignRole('Operations Manager');

        $this->opsExecutive = User::factory()->create();
        $this->opsExecutive->branches()->attach($branch);
        $this->opsExecutive->assignRole('Operations Executive');

        $this->property = Property::create([
            'branch_id' => $branch->id,
            'building_name' => 'Sunset Residency',
            'city' => 'Bengaluru',
            'status' => 'active',
        ]);
    }

    public function test_operations_manager_can_create_maintenance_request_with_recommended_date(): void
    {
        $targetDate = now()->addDays(5)->toDateString();

        Livewire::actingAs($this->opsManager)
            ->test(CreateMaintenanceRequest::class)
            ->fillForm([
                'property_id' => $this->property->id,
                'title' => 'Leaking Sink',
                'description' => 'Water leaking under kitchen sink.',
                'severity' => MaintenanceSeverity::MEDIUM->value,
                'recommended_date' => $targetDate,
                'reporter_type' => 'staff',
                'payer_type' => 'owner',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $ticket = MaintenanceRequest::where('title', 'Leaking Sink')->first();
        $this->assertNotNull($ticket);
        $this->assertSame($targetDate, $ticket->recommended_date?->toDateString());
        $this->assertSame($targetDate, $ticket->getDueDate()?->toDateString());
    }

    public function test_operations_manager_can_change_recommended_date_with_mandatory_remark_and_see_log_in_resolution_section(): void
    {
        $initialDate = now()->addDays(3)->toDateString();
        $newDate = now()->addDays(10)->toDateString();

        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->property->branch_id,
            'property_id' => $this->property->id,
            'title' => 'AC Compressor Issue',
            'severity' => MaintenanceSeverity::HIGH,
            'recommended_date' => $initialDate,
            'status' => MaintenanceStatus::CREATED,
        ]);

        // Remark is mandatory
        Livewire::actingAs($this->opsManager)
            ->test(EditMaintenanceRequest::class, ['record' => $ticket->getKey()])
            ->assertFormFieldIsDisabled('recommended_date')
            ->callAction(
                TestAction::make('changeRecommendedDate')->schemaComponent('recommended_date'),
                data: [
                    'new_date' => $newDate,
                    'remark' => '',
                ]
            )
            ->assertHasActionErrors(['remark' => 'required']);

        // Past dates are not allowed
        Livewire::actingAs($this->opsManager)
            ->test(EditMaintenanceRequest::class, ['record' => $ticket->getKey()])
            ->callAction(
                TestAction::make('changeRecommendedDate')->schemaComponent('recommended_date'),
                data: [
                    'new_date' => now()->subDay()->toDateString(),
                    'remark' => 'Trying past date',
                ]
            )
            ->assertHasActionErrors(['new_date']);

        // Valid date change with remark
        Livewire::actingAs($this->opsManager)
            ->test(EditMaintenanceRequest::class, ['record' => $ticket->getKey()])
            ->callAction(
                TestAction::make('changeRecommendedDate')->schemaComponent('recommended_date'),
                data: [
                    'new_date' => $newDate,
                    'remark' => 'Waiting for spare compressor delivery from vendor.',
                ]
            )
            ->assertHasNoActionErrors()
            ->assertSee('Original Target Date')
            ->assertSee('Date Changed')
            ->assertSee('Current Target Date')
            ->assertSee(Carbon::parse($initialDate)->format('d M Y'))
            ->assertSee(Carbon::parse($newDate)->format('d M Y'))
            ->assertSee('Waiting for spare compressor delivery from vendor.');

        $this->assertSame($newDate, $ticket->fresh()->recommended_date?->toDateString());

        $log = MaintenanceRequestDateLog::where('maintenance_request_id', $ticket->id)->first();
        $this->assertNotNull($log);
        $this->assertSame($initialDate, $log->previous_date?->toDateString());
        $this->assertSame($newDate, $log->new_date->toDateString());
        $this->assertSame('Waiting for spare compressor delivery from vendor.', $log->remark);
        $this->assertSame($this->opsManager->id, $log->changed_by_id);
    }

    public function test_operations_executive_cannot_change_recommended_date(): void
    {
        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->property->branch_id,
            'property_id' => $this->property->id,
            'title' => 'Door Lock Repair',
            'severity' => MaintenanceSeverity::LOW,
            'recommended_date' => now()->addDays(2)->toDateString(),
            'status' => MaintenanceStatus::CREATED,
        ]);

        Livewire::actingAs($this->opsExecutive)
            ->test(EditMaintenanceRequest::class, ['record' => $ticket->getKey()])
            ->assertFormFieldIsDisabled('recommended_date')
            ->assertDontSee('Change Date');
    }

    public function test_approving_extension_advances_recommended_date(): void
    {
        $initialDate = now()->addDays(4)->startOfDay();

        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->property->branch_id,
            'property_id' => $this->property->id,
            'title' => 'Electrical Panel Upgrade',
            'severity' => MaintenanceSeverity::HIGH,
            'recommended_date' => $initialDate->toDateString(),
            'status' => MaintenanceStatus::CREATED,
        ]);

        $extension = MaintenanceExtensionRequest::create([
            'branch_id' => $this->property->branch_id,
            'maintenance_request_id' => $ticket->id,
            'requested_extra_days' => 3,
            'reason' => 'Vendor scheduled next week',
            'status' => MaintenanceExtensionStatus::PENDING,
            'requested_by_id' => $this->opsExecutive->id,
        ]);

        $extension->approve($this->opsManager, 3, 'Approved by manager');

        $this->assertSame(
            $initialDate->copy()->addDays(3)->toDateString(),
            $ticket->fresh()->recommended_date?->toDateString()
        );
    }

    public function test_operations_dashboard_shows_date_extensions_tooltip_on_days_left_column(): void
    {
        $initialDate = now()->addDays(2)->toDateString();
        $newDate = now()->addDays(6)->toDateString();

        $ticket = MaintenanceRequest::create([
            'branch_id' => $this->property->branch_id,
            'property_id' => $this->property->id,
            'title' => 'Dashboard Tooltip Ticket',
            'severity' => MaintenanceSeverity::HIGH,
            'recommended_date' => $newDate,
            'status' => MaintenanceStatus::CREATED,
        ]);

        MaintenanceRequestDateLog::create([
            'branch_id' => $this->property->branch_id,
            'maintenance_request_id' => $ticket->id,
            'previous_date' => $initialDate,
            'new_date' => $newDate,
            'remark' => 'Parts delayed by supplier',
            'changed_by_id' => $this->opsManager->id,
        ]);

        MaintenanceExtensionRequest::create([
            'branch_id' => $this->property->branch_id,
            'maintenance_request_id' => $ticket->id,
            'requested_extra_days' => 2,
            'reason' => 'Awaiting electrician',
            'status' => MaintenanceExtensionStatus::PENDING,
            'requested_by_id' => $this->opsExecutive->id,
        ]);

        Livewire::actingAs($this->opsManager)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'maintenance')
            ->assertSee('Target Date')
            ->assertSee(Carbon::parse($newDate)->format('d M Y'))
            ->assertSee('Date Changed')
            ->assertSee('Parts delayed by supplier')
            ->assertSee('Extension: +2d')
            ->assertSee('Pending Approval')
            ->assertSee('Awaiting electrician');
    }
}
