<?php

namespace Tests\Feature\Audit;

use App\Domain\Audit\Enums\AuditExtensionStatus;
use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Audit\Enums\AuditType;
use App\Domain\Audit\Models\Audit;
use App\Domain\Audit\Models\AuditDateLog;
use App\Domain\Audit\Models\AuditExtensionRequest;
use App\Domain\Property\Models\Property;
use App\Filament\Pages\Operations\OperationsDashboard;
use App\Filament\Resources\Operations\AuditResource\Pages\CreateAudit;
use App\Filament\Resources\Operations\AuditResource\Pages\EditAudit;
use App\Models\Branch;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tests\TestCase;

class AuditRecommendedDateTest extends TestCase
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
            'building_name' => 'Maple Heights',
            'city' => 'Bengaluru',
            'status' => 'active',
        ]);
    }

    public function test_operations_manager_can_create_audit_with_recommended_date(): void
    {
        $targetDate = now()->addDays(4)->toDateString();

        Livewire::actingAs($this->opsManager)
            ->test(CreateAudit::class)
            ->fillForm([
                'property_id' => $this->property->id,
                'audit_type' => AuditType::PERIODIC->value,
                'inspector_id' => $this->opsExecutive->id,
                'reviewer_id' => $this->opsManager->id,
                'recommended_date' => $targetDate,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $audit = Audit::where('property_id', $this->property->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame($targetDate, $audit->recommended_date?->toDateString());
        $this->assertSame($targetDate, $audit->getDueDate()?->toDateString());
    }

    public function test_operations_manager_can_change_audit_recommended_date_with_mandatory_remark_and_see_timeline(): void
    {
        $initialDate = now()->addDays(2)->toDateString();
        $newDate = now()->addDays(7)->toDateString();

        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::IN_PROGRESS,
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
            'recommended_date' => $initialDate,
        ]);

        // Remark is mandatory
        Livewire::actingAs($this->opsManager)
            ->test(EditAudit::class, ['record' => $audit->getKey()])
            ->assertFormFieldIsDisabled('recommended_date')
            ->callAction(
                TestAction::make('changeRecommendedDate')->schemaComponent('recommended_date'),
                data: [
                    'new_date' => $newDate,
                    'remark' => '',
                ]
            )
            ->assertHasActionErrors(['remark' => 'required']);

        // Past dates are rejected
        Livewire::actingAs($this->opsManager)
            ->test(EditAudit::class, ['record' => $audit->getKey()])
            ->callAction(
                TestAction::make('changeRecommendedDate')->schemaComponent('recommended_date'),
                data: [
                    'new_date' => now()->subDay()->toDateString(),
                    'remark' => 'Invalid past date',
                ]
            )
            ->assertHasActionErrors(['new_date']);

        // Valid date change with remark
        Livewire::actingAs($this->opsManager)
            ->test(EditAudit::class, ['record' => $audit->getKey()])
            ->callAction(
                TestAction::make('changeRecommendedDate')->schemaComponent('recommended_date'),
                data: [
                    'new_date' => $newDate,
                    'remark' => 'Tenant requested reschedule for access.',
                ]
            )
            ->assertHasNoActionErrors()
            ->assertSee('Original Target Date')
            ->assertSee('Date Changed')
            ->assertSee('Current Target Date')
            ->assertSee(Carbon::parse($initialDate)->format('d M Y'))
            ->assertSee(Carbon::parse($newDate)->format('d M Y'))
            ->assertSee('Tenant requested reschedule for access.');

        $this->assertSame($newDate, $audit->fresh()->recommended_date?->toDateString());

        $log = AuditDateLog::where('audit_id', $audit->id)->first();
        $this->assertNotNull($log);
        $this->assertSame($initialDate, $log->previous_date?->toDateString());
        $this->assertSame($newDate, $log->new_date->toDateString());
        $this->assertSame('Tenant requested reschedule for access.', $log->remark);
        $this->assertSame($this->opsManager->id, $log->changed_by_id);
    }

    public function test_operations_executive_cannot_change_audit_recommended_date(): void
    {
        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::IN_PROGRESS,
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
            'recommended_date' => now()->addDays(3)->toDateString(),
        ]);

        Livewire::actingAs($this->opsExecutive)
            ->test(EditAudit::class, ['record' => $audit->getKey()])
            ->assertFormFieldIsDisabled('recommended_date')
            ->assertDontSee('Change Date');
    }

    public function test_approving_audit_extension_advances_recommended_date(): void
    {
        $initialDate = now()->addDays(3)->startOfDay();

        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::IN_PROGRESS,
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
            'recommended_date' => $initialDate->toDateString(),
        ]);

        $extension = AuditExtensionRequest::create([
            'branch_id' => $this->property->branch_id,
            'audit_id' => $audit->id,
            'requested_extra_days' => 4,
            'reason' => 'Awaiting key handover',
            'status' => AuditExtensionStatus::PENDING,
            'requested_by_id' => $this->opsExecutive->id,
        ]);

        $extension->approve($this->opsManager, 4, 'Approved');

        $this->assertSame(
            $initialDate->copy()->addDays(4)->toDateString(),
            $audit->fresh()->recommended_date?->toDateString()
        );
    }

    public function test_operations_dashboard_shows_audit_date_extensions_tooltip(): void
    {
        $initialDate = now()->addDays(2)->toDateString();
        $newDate = now()->addDays(6)->toDateString();

        $audit = Audit::create([
            'property_id' => $this->property->id,
            'audit_type' => AuditType::PERIODIC,
            'status' => AuditStatus::IN_REVIEW,
            'inspector_id' => $this->opsExecutive->id,
            'reviewer_id' => $this->opsManager->id,
            'recommended_date' => $newDate,
        ]);

        AuditDateLog::create([
            'branch_id' => $this->property->branch_id,
            'audit_id' => $audit->id,
            'previous_date' => $initialDate,
            'new_date' => $newDate,
            'remark' => 'Rescheduled due to owner travel',
            'changed_by_id' => $this->opsManager->id,
        ]);

        AuditExtensionRequest::create([
            'branch_id' => $this->property->branch_id,
            'audit_id' => $audit->id,
            'requested_extra_days' => 2,
            'reason' => 'Extra room inspection needed',
            'status' => AuditExtensionStatus::PENDING,
            'requested_by_id' => $this->opsExecutive->id,
        ]);

        Livewire::actingAs($this->opsManager)
            ->test(OperationsDashboard::class)
            ->call('setTab', 'audits')
            ->assertSee('Target Date')
            ->assertSee(Carbon::parse($newDate)->format('d M Y'))
            ->assertSee('Date Changed')
            ->assertSee('Rescheduled due to owner travel')
            ->assertSee('Extension: +2d')
            ->assertSee('Pending Approval')
            ->assertSee('Extra room inspection needed');
    }
}
