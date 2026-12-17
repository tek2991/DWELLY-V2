<?php

namespace Tests\Feature\Property;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Geographic\Models\City;
use App\Domain\Geographic\Models\District;
use App\Domain\Geographic\Models\Locality;
use App\Domain\Property\Models\BhkType;
use App\Domain\Property\Models\FlooringType;
use App\Domain\Property\Models\FurnishingType;
use App\Domain\Property\Models\OnboardingProject;
use App\Domain\Property\Models\Property;
use App\Domain\Property\Models\PropertyChangeRequest;
use App\Domain\Property\Models\PropertyType;
use App\Domain\Property\Models\PropertyUtility;
use App\Domain\Property\Models\UtilityType;
use App\Domain\Property\Services\PropertyChangeRequestService;
use App\Filament\Pages\Operations\OperationsDashboard;
use App\Filament\Pages\Properties\PropertyChangeApprovals;
use App\Filament\Resources\Properties\Pages\EditProperty;
use App\Filament\Resources\Properties\Pages\ListProperties;
use App\Filament\Resources\Properties\RelationManagers\UtilitiesRelationManager;
use App\Filament\Widgets\PendingPropertyEditsWidget;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tek2991\Accounting\Models\State;
use Tests\TestCase;

class PropertyChangeRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cityManager;

    private User $opsManager;

    private User $supplyManager;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $org = Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);
        $this->branch = Branch::create([
            'organization_id' => $org->id,
            'name' => 'Guwahati Central',
            'code' => 'GHY-01',
            'city' => 'Guwahati',
        ]);

        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->owner->assignRole(RoleName::BUSINESS_OWNER);

        $this->cityManager = User::factory()->create(['name' => 'City Manager']);
        $this->cityManager->assignRole(RoleName::CITY_MANAGER);

        $this->opsManager = User::factory()->create(['name' => 'Ops Manager']);
        $this->opsManager->assignRole(RoleName::OPERATIONS_MANAGER);

        $this->supplyManager = User::factory()->create(['name' => 'Supply Manager']);
        $this->supplyManager->assignRole(RoleName::SUPPLY_MANAGER);

        foreach ([$this->owner, $this->cityManager, $this->opsManager, $this->supplyManager] as $u) {
            $u->branches()->syncWithoutDetaching([$this->branch->id]);
        }
    }

    private function createLiveProperty(string $buildingName = 'Live Property'): Property
    {
        $propertyType = PropertyType::create(['name' => 'Apartment', 'is_active' => true]);
        $bhkType = BhkType::create(['name' => '2 BHK', 'is_active' => true]);
        $flooringType = FlooringType::create(['name' => 'Tiles', 'is_active' => true]);
        $furnishingType = FurnishingType::create(['name' => 'Semi-Furnished', 'is_active' => true]);

        $state = State::create(['country_id' => 1, 'name' => 'Assam', 'code' => 'AS']);
        $district = District::create(['state_id' => $state->id, 'name' => 'Kamrup Metro', 'slug' => 'kamrup-metro']);
        $city = City::create(['district_id' => $district->id, 'name' => 'Guwahati', 'slug' => 'guwahati']);
        $locality = Locality::create(['city_id' => $city->id, 'name' => 'GS Road', 'slug' => 'gs-road']);

        $property = Property::create([
            'branch_id' => $this->branch->id,
            'code' => 'PROP-'.strtoupper(substr(md5($buildingName.uniqid()), 0, 6)),
            'building_name' => $buildingName,
            'status' => 'Vacant',
            'property_type_id' => $propertyType->id,
            'bhk_type_id' => $bhkType->id,
            'floor_space_sqft' => 1200,
            'flooring_type_id' => $flooringType->id,
            'floor' => 2,
            'total_floors' => 5,
            'furnishing_type_id' => $furnishingType->id,
            'address_line_1' => '123 GS Road',
            'landmark' => 'Near ABC Point',
            'latitude' => 26.1445,
            'longitude' => 91.7362,
            'locality_id' => $locality->id,
        ]);

        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Activated']);

        return $property;
    }

    public function test_draft_and_onboarding_properties_update_directly_without_staging(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'building_name' => 'Draft Villa',
            'status' => 'Onboarding',
        ]);
        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Draft']);

        $service = app(PropertyChangeRequestService::class);
        $this->assertFalse($service->requiresApproval($property, $this->opsManager));
        $this->assertFalse($service->requiresApproval($property, $this->supplyManager));
    }

    public function test_live_property_edit_by_ops_manager_is_staged_and_applied_only_on_approval(): void
    {
        $property = $this->createLiveProperty('Original Live Name');

        $this->actingAs($this->opsManager);

        Livewire::test(EditProperty::class, ['record' => $property->getKey()])
            ->fillForm(['building_name' => 'Proposed Live Name'])
            ->call('save')
            ->assertHasNoFormErrors();

        // Live property must remain unchanged until approved
        $this->assertSame('Original Live Name', $property->fresh()->building_name);

        $changeRequest = PropertyChangeRequest::query()->where('property_id', $property->id)->first();
        $this->assertNotNull($changeRequest);
        $this->assertSame('pending', $changeRequest->status);
        $this->assertSame('property', $changeRequest->target_type);
        $this->assertSame(['building_name' => 'Original Live Name'], $changeRequest->original_values);
        $this->assertSame(['building_name' => 'Proposed Live Name'], $changeRequest->proposed_values);

        // Ops Manager cannot approve
        $this->assertFalse($this->opsManager->can('approve', $changeRequest));

        // City Manager approves via PropertyChangeApprovals page
        $this->actingAs($this->cityManager);
        $this->assertTrue($this->cityManager->can('approve', $changeRequest));

        Livewire::test(PropertyChangeApprovals::class)
            ->callTableAction('approve', $changeRequest, ['review_notes' => 'Looks good']);

        $this->assertSame('Proposed Live Name', $property->fresh()->building_name);
        $this->assertSame('approved', $changeRequest->fresh()->status);
        $this->assertSame($this->cityManager->id, $changeRequest->fresh()->reviewed_by);
        $this->assertNotNull($changeRequest->fresh()->applied_at);
    }

    public function test_rejection_leaves_live_property_untouched(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'building_name' => 'Stable Villa',
            'status' => 'Vacant',
        ]);
        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Activated']);

        $service = app(PropertyChangeRequestService::class);
        $changeRequest = $service->stagePropertyUpdate(
            $property,
            ['building_name' => 'Rejected Name'],
            $this->opsManager,
        );

        $this->actingAs($this->cityManager);
        Livewire::test(PropertyChangeApprovals::class)
            ->callTableAction('reject', $changeRequest, ['review_notes' => 'Incorrect spelling']);

        $this->assertSame('Stable Villa', $property->fresh()->building_name);
        $this->assertSame('rejected', $changeRequest->fresh()->status);
        $this->assertSame('Incorrect spelling', $changeRequest->fresh()->review_notes);
    }

    public function test_city_manager_cannot_self_approve_own_staged_edit(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'building_name' => 'City Villa',
            'status' => 'Vacant',
        ]);
        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Activated']);

        $service = app(PropertyChangeRequestService::class);

        // City Manager does not have property.change.bypass, so their edit is staged
        $this->assertTrue($service->requiresApproval($property, $this->cityManager));
        $changeRequest = $service->stagePropertyUpdate($property, ['building_name' => 'New City Villa'], $this->cityManager);

        // Self-approval must be denied
        $this->assertFalse($this->cityManager->can('approve', $changeRequest));

        $this->expectException(AuthorizationException::class);
        $service->approve($changeRequest, $this->cityManager);
    }

    public function test_bypass_permission_allows_direct_update_without_hardcoding_role(): void
    {
        $property = $this->createLiveProperty('Direct Villa');

        // Business Owner has property.change.bypass by default
        $this->actingAs($this->owner);
        Livewire::test(EditProperty::class, ['record' => $property->getKey()])
            ->fillForm(['building_name' => 'Owner Direct Update'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Owner Direct Update', $property->fresh()->building_name);
        $this->assertSame(0, PropertyChangeRequest::query()->where('property_id', $property->id)->count());

        // Granting property.change.bypass to Operations Manager allows direct edits via permission
        $opsRole = Role::where('name', RoleName::OPERATIONS_MANAGER->value)->firstOrFail();
        $opsRole->givePermissionTo('property.change.bypass');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertFalse(app(PropertyChangeRequestService::class)->requiresApproval($property, $this->opsManager->fresh()));
    }

    public function test_relation_manager_changes_are_staged_on_live_property_and_applied_on_approval(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'building_name' => 'Relation Villa',
            'status' => 'Vacant',
        ]);
        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Activated']);

        $utilityType = UtilityType::create([
            'name' => 'Electricity',
            'slug' => 'electricity',
            'is_active' => true,
        ]);

        $utility = PropertyUtility::create([
            'property_id' => $property->id,
            'utility_type_id' => $utilityType->id,
            'paid_by' => 'tenant',
            'effective_from' => now()->toDateString(),
        ]);

        // Ops Manager edits utility via UtilitiesRelationManager -> staged, not applied
        $this->actingAs($this->opsManager);
        Livewire::test(UtilitiesRelationManager::class, [
            'ownerRecord' => $property,
            'pageClass' => EditProperty::class,
        ])->callTableAction('edit', $utility, [
            'utility_type_id' => $utilityType->id,
            'paid_by' => 'dwelly',
            'effective_from' => now()->toDateString(),
        ]);

        $this->assertSame('tenant', $utility->fresh()->paid_by);

        $changeRequest = PropertyChangeRequest::query()
            ->where('property_id', $property->id)
            ->where('target_type', 'utilities')
            ->first();

        $this->assertNotNull($changeRequest);
        $this->assertSame('update', $changeRequest->action);
        $this->assertSame((string) $utility->id, (string) $changeRequest->target_id);

        // City Manager approves -> utility updated
        app(PropertyChangeRequestService::class)->approve($changeRequest, $this->cityManager);

        $this->assertSame('dwelly', $utility->fresh()->paid_by);
    }

    public function test_pending_edit_flag_operations_dashboard_tab_and_main_dashboard_widget(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'building_name' => 'Dashboard Sync Villa',
            'status' => 'Vacant',
        ]);
        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Activated']);

        $changeRequest = app(PropertyChangeRequestService::class)->stagePropertyUpdate(
            $property,
            ['building_name' => 'Dashboard Sync Villa V2'],
            $this->opsManager,
        );

        $this->actingAs($this->cityManager);

        // 1. PropertiesTable status column shows pending edit flag
        Livewire::test(ListProperties::class)
            ->assertSeeHtml('1 Edit Pending');

        // 2. OperationsDashboard includes property_edits tab count and renders tab
        $opsDash = Livewire::withQueryParams(['tab' => 'property_edits'])
            ->test(OperationsDashboard::class)
            ->assertSet('activeTab', 'property_edits')
            ->assertSee('Dashboard Sync Villa');
        $this->assertSame(1, $opsDash->instance()->getTabCounts()['property_edits']);

        // 3. Main Dashboard PendingPropertyEditsWidget lists request and links to OperationsDashboard property_edits tab
        $expectedUrl = OperationsDashboard::getUrl(['tab' => 'property_edits']);
        $widget = Livewire::test(PendingPropertyEditsWidget::class)
            ->assertCanSeeTableRecords([$changeRequest]);
        $this->assertSame($expectedUrl, $widget->instance()->getTable()->getRecordUrl($changeRequest));
    }
}
