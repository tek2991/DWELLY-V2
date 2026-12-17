<?php

namespace Tests\Feature\Authorization;

use App\Domain\Mou\Enums\MouType;
use App\Domain\Mou\Models\Mou;
use App\Domain\Opportunity\Enums\MouStatus;
use App\Domain\Opportunity\Enums\OpportunityStatus;
use App\Domain\Opportunity\Models\Opportunity;
use App\Domain\Property\Models\OnboardingProject;
use App\Domain\Property\Models\Property;
use App\Filament\Pages\Properties\OnboardingQueue;
use App\Filament\Pages\Properties\ReviewQueue;
use App\Filament\Resources\Properties\Pages\EditProperty;
use App\Filament\Resources\Properties\Pages\ListProperties;
use App\Filament\Resources\Properties\Pages\PropertyFinancials;
use App\Filament\Resources\Properties\RelationManagers\PricingVersionsRelationManager;
use App\Filament\Resources\Properties\RelationManagers\RoomsRelationManager;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SupplyAndOnboardingRbacTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $cityManager;

    protected User $supplyManager;

    protected User $demandManager;

    protected User $opsManager;

    protected User $opsExecutive;

    protected User $accountant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->owner = User::factory()->create();
        $this->owner->assignRole('Business Owner');

        $this->cityManager = User::factory()->create();
        $this->cityManager->assignRole('City Manager');

        $this->supplyManager = User::factory()->create();
        $this->supplyManager->assignRole('Supply Manager');

        $this->demandManager = User::factory()->create();
        $this->demandManager->assignRole('Demand Manager');

        $this->opsManager = User::factory()->create();
        $this->opsManager->assignRole('Operations Manager');

        $this->opsExecutive = User::factory()->create();
        $this->opsExecutive->assignRole('Operations Executive');

        $this->accountant = User::factory()->create();
        $this->accountant->assignRole('Accountant');
    }

    public function test_opportunity_pipeline_access_boundaries(): void
    {
        // Supply Manager has full pipeline management
        $this->assertTrue($this->supplyManager->can('viewAny', Opportunity::class));
        $this->assertTrue($this->supplyManager->can('create', Opportunity::class));

        // City Manager has full city pipeline authority
        $this->assertTrue($this->cityManager->can('viewAny', Opportunity::class));
        $this->assertTrue($this->cityManager->can('create', Opportunity::class));

        // Operations Manager has read-only pipeline visibility for onboarding forecasting
        $this->assertTrue($this->opsManager->can('viewAny', Opportunity::class));
        $this->assertFalse($this->opsManager->can('create', Opportunity::class));

        // Demand Manager, Ops Executive, and Accountant have NO access to supply leads
        $this->assertFalse($this->demandManager->can('viewAny', Opportunity::class));
        $this->assertFalse($this->demandManager->can('create', Opportunity::class));

        $this->assertFalse($this->opsExecutive->can('viewAny', Opportunity::class));
        $this->assertFalse($this->opsExecutive->can('create', Opportunity::class));

        $this->assertFalse($this->accountant->can('viewAny', Opportunity::class));
        $this->assertFalse($this->accountant->can('create', Opportunity::class));
    }

    public function test_mou_drafting_and_four_eyes_verification_gate(): void
    {
        $opportunity = Opportunity::create([
            'number' => 'OPP-101',
            'title' => 'Greenwood Apartments Supply Lead',
            'owner_name' => 'Robert Landlord',
            'owner_phone' => '9888877777',
            'assigned_user_id' => $this->supplyManager->id,
            'status' => OpportunityStatus::NEW,
        ]);

        $mou = Mou::create([
            'number' => 'MOU-101',
            'opportunity_id' => $opportunity->id,
            'status' => MouStatus::SIGNED_COPY_UPLOADED,
            'type' => MouType::ONBOARDING,
            'owner_name' => 'Robert Landlord',
            'owner_phone' => '9888877777',
        ]);

        // 1. Supply Manager can draft & update MOU
        $this->assertTrue($this->supplyManager->can('viewAny', Mou::class));
        $this->assertTrue($this->supplyManager->can('create', Mou::class));

        // 2. CRITICAL MAKER-CHECKER RULE: Supply Manager CANNOT verify signed MOU
        $this->assertFalse($this->supplyManager->can('verify', $mou));

        // 3. Checkers (Operations Manager, City Manager, Owner) CAN verify signed MOU
        $this->assertTrue($this->opsManager->can('verify', $mou));
        $this->assertTrue($this->cityManager->can('verify', $mou));
        $this->assertTrue($this->owner->can('verify', $mou));

        // 4. Demand Manager and Ops Executive are forbidden
        $this->assertFalse($this->demandManager->can('viewAny', Mou::class));
        $this->assertFalse($this->opsExecutive->can('viewAny', Mou::class));
    }

    public function test_property_conversion_gate(): void
    {
        $opportunity = Opportunity::create([
            'number' => 'OPP-102',
            'title' => 'Lakeview Heights Unit',
            'owner_name' => 'Alice Landlord',
            'owner_phone' => '9111122222',
            'assigned_user_id' => $this->supplyManager->id,
            'status' => OpportunityStatus::NEW,
        ]);

        $unverifiedMou = Mou::create([
            'number' => 'MOU-102',
            'opportunity_id' => $opportunity->id,
            'status' => MouStatus::SIGNED_COPY_UPLOADED,
            'type' => MouType::ONBOARDING,
            'owner_name' => 'Alice Landlord',
            'owner_phone' => '9111122222',
        ]);

        // Cannot convert unverified MOU
        $this->assertFalse($this->supplyManager->can('convert', $unverifiedMou));
        $this->assertFalse($this->opsManager->can('convert', $unverifiedMou));

        // Once verified, Supply Manager or Ops Manager can trigger conversion
        $unverifiedMou->update(['status' => MouStatus::VERIFIED]);

        $this->assertTrue($this->supplyManager->can('convert', $unverifiedMou));
        $this->assertTrue($this->opsManager->can('convert', $unverifiedMou));
        $this->assertTrue($this->cityManager->can('convert', $unverifiedMou));
        $this->assertTrue($this->owner->can('convert', $unverifiedMou));
    }

    public function test_property_onboarding_and_review_queue_activation_gate(): void
    {
        $property = Property::create([
            'building_name' => 'Sunshine Residency 401',
            'status' => 'draft',
        ]);

        $onboardingProject = OnboardingProject::create([
            'property_id' => $property->id,
            'status' => 'Draft',
        ]);

        // 1. Makers (Supply Manager and Ops Executive) can update during onboarding
        $this->assertTrue($this->supplyManager->can('update', $property));
        $this->assertTrue($this->opsExecutive->can('update', $property));

        // 2. CRITICAL GATE: Only Checkers can review and activate properties
        $this->assertTrue($this->opsManager->can('review', $property));
        $this->assertTrue($this->opsManager->can('activate', $property));

        $this->assertTrue($this->cityManager->can('review', $property));
        $this->assertTrue($this->cityManager->can('activate', $property));

        $this->assertTrue($this->owner->can('review', $property));
        $this->assertTrue($this->owner->can('activate', $property));

        // 3. Supply Manager, Ops Executive, Demand Manager, Accountant CANNOT activate
        $this->assertFalse($this->supplyManager->can('activate', $property));
        $this->assertFalse($this->opsExecutive->can('activate', $property));
        $this->assertFalse($this->demandManager->can('activate', $property));
        $this->assertFalse($this->accountant->can('activate', $property));

        // 4. Check ReviewQueue access
        $this->actingAs($this->opsManager);
        $this->assertTrue(ReviewQueue::canAccess());

        $this->actingAs($this->cityManager);
        $this->assertTrue(ReviewQueue::canAccess());

        $this->actingAs($this->supplyManager);
        $this->assertFalse(ReviewQueue::canAccess());

        $this->actingAs($this->demandManager);
        $this->assertFalse(ReviewQueue::canAccess());

        $this->actingAs($this->opsExecutive);
        $this->assertFalse(ReviewQueue::canAccess());
    }

    public function test_property_financials_access_and_masking_policy(): void
    {
        $property = Property::create([
            'building_name' => 'Prestige Heights 102',
            'status' => 'Vacant',
        ]);

        // 1. Accountant, City Manager, Owner have full access
        $this->actingAs($this->accountant);
        $this->assertTrue(PropertyFinancials::canAccess(['record' => $property->id]));
        $this->assertTrue($this->accountant->can('property.bank.view_unmasked'));
        $this->assertTrue($this->accountant->can('property.bank.push'));

        $this->actingAs($this->cityManager);
        $this->assertTrue(PropertyFinancials::canAccess(['record' => $property->id]));
        $this->assertTrue($this->cityManager->can('property.bank.view_unmasked'));

        $this->actingAs($this->owner);
        $this->assertTrue(PropertyFinancials::canAccess(['record' => $property->id]));

        // 2. Supply Manager, Ops Manager, Demand Manager, and Operations Executive are FORBIDDEN from viewing financials
        $this->actingAs($this->supplyManager);
        $this->assertFalse(PropertyFinancials::canAccess(['record' => $property->id]));
        $this->assertFalse($this->supplyManager->can('property.bank.view_unmasked'));
        $this->assertFalse($this->supplyManager->can('property.bank.push'));

        $this->actingAs($this->opsManager);
        $this->assertFalse(PropertyFinancials::canAccess(['record' => $property->id]));
        $this->assertFalse($this->opsManager->can('property.bank.view_unmasked'));
        $this->assertFalse($this->opsManager->can('property.bank.push'));

        $this->actingAs($this->demandManager);
        $this->assertFalse(PropertyFinancials::canAccess(['record' => $property->id]));

        $this->actingAs($this->opsExecutive);
        $this->assertFalse(PropertyFinancials::canAccess(['record' => $property->id]));
    }

    public function test_properties_table_and_views_hide_financials_from_unauthorized_roles(): void
    {
        $org = \Tek2991\Accounting\Models\Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);

        $branch = \App\Models\Branch::create([
            'organization_id' => $org->id,
            'name' => 'Bangalore Central',
            'code' => 'BLR-01',
            'city' => 'Bangalore',
        ]);

        foreach ([$this->owner, $this->cityManager, $this->supplyManager, $this->demandManager, $this->opsManager, $this->opsExecutive, $this->accountant] as $u) {
            $u->branches()->syncWithoutDetaching([$branch->id]);
        }

        $property = Property::create([
            'branch_id' => $branch->id,
            'building_name' => 'Brigade Gateway 401',
            'status' => 'Vacant',
        ]);

        // Authorized: Accountant can view financials action & pricing relation
        $this->actingAs($this->accountant);
        $this->assertTrue(PricingVersionsRelationManager::canViewForRecord($property, EditProperty::class));
        Livewire::test(ListProperties::class)
            ->assertTableActionVisible('financials', $property);

        // Unauthorized: Demand Manager cannot view financials action & pricing relation
        $this->actingAs($this->demandManager);
        $this->assertFalse(PricingVersionsRelationManager::canViewForRecord($property, EditProperty::class));
        Livewire::test(ListProperties::class)
            ->assertTableActionHidden('financials', $property);

        // Unauthorized: Operations Executive cannot view financials action & pricing relation
        $this->actingAs($this->opsExecutive);
        $this->assertFalse(PricingVersionsRelationManager::canViewForRecord($property, EditProperty::class));
        Livewire::test(ListProperties::class)
            ->assertTableActionHidden('financials', $property);

        // Unauthorized: Supply Manager cannot view financials action & pricing relation
        $this->actingAs($this->supplyManager);
        $this->assertFalse(PricingVersionsRelationManager::canViewForRecord($property, EditProperty::class));
        Livewire::test(ListProperties::class)
            ->assertTableActionHidden('financials', $property);

        // Unauthorized: Operations Manager cannot view financials action & pricing relation
        $this->actingAs($this->opsManager);
        $this->assertFalse(PricingVersionsRelationManager::canViewForRecord($property, EditProperty::class));
        Livewire::test(ListProperties::class)
            ->assertTableActionHidden('financials', $property);
    }

    public function test_roleless_user_is_denied_across_onboarding_pipeline(): void
    {
        $roleless = User::factory()->create();
        $property = Property::create(['building_name' => 'No Role Villa', 'status' => 'Onboarding']);
        $opp = Opportunity::create([
            'number' => 'OPP-NRL-01',
            'title' => 'No Role Lead',
            'owner_name' => 'Test',
            'owner_phone' => '9999999999',
            'assigned_user_id' => $this->supplyManager->id,
            'status' => OpportunityStatus::NEW,
        ]);
        $mou = Mou::create([
            'number' => 'MOU-NRL-01',
            'opportunity_id' => $opp->id,
            'status' => MouStatus::SIGNED_COPY_UPLOADED,
            'type' => MouType::ONBOARDING,
        ]);

        $this->assertFalse($roleless->can('viewAny', Opportunity::class));
        $this->assertFalse($roleless->can('create', Opportunity::class));
        $this->assertFalse($roleless->can('viewAny', Mou::class));
        $this->assertFalse($roleless->can('verify', $mou));
        $this->assertFalse($roleless->can('viewAny', Property::class));
        $this->assertFalse($roleless->can('update', $property));
        $this->assertFalse($roleless->can('review', $property));
        $this->assertFalse($roleless->can('activate', $property));

        $this->actingAs($roleless);
        $this->assertFalse(OnboardingQueue::canAccess());
        $this->assertFalse(ReviewQueue::canAccess());
        $this->assertFalse($roleless->canAccessPanel(Filament::getDefaultPanel()));
    }

    public function test_custom_role_permissions_and_revocation_govern_onboarding_access(): void
    {
        $property = Property::create(['building_name' => 'Custom Role Villa', 'status' => 'Vacant']);
        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Activated']);

        $customRole = Role::create([
            'name' => 'Quality Onboarding Lead',
            'display_name' => 'Quality Onboarding Lead',
            'guard_name' => 'web',
            'is_system' => false,
        ]);
        $customRole->syncPermissions([
            'property.viewAny',
            'property.update',
            'property.review',
            'property.activate',
            'property.structure.update',
        ]);

        $customUser = User::factory()->create();
        $customUser->assignRole($customRole);

        $this->actingAs($customUser);
        $this->assertTrue(ReviewQueue::canAccess());
        $this->assertTrue($customUser->can('review', $property));
        $this->assertTrue($customUser->can('activate', $property));
        $this->assertTrue($customUser->can('updateStructure', $property));
        $this->assertTrue($customUser->can('update', $property));

        // Revoking property.review from Operations Manager must revoke ReviewQueue access (no hardcoded role bypass)
        $opsRole = Role::where('name', 'Operations Manager')->firstOrFail();
        $opsRole->revokePermissionTo('property.review');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->opsManager->fresh());
        $this->assertFalse($this->opsManager->fresh()->can('review', $property));
        $this->assertFalse(ReviewQueue::canAccess());
    }

    public function test_properties_table_is_listed_toggle_and_room_structure_mutations_enforce_permissions(): void
    {
        $org = \Tek2991\Accounting\Models\Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);
        $branch = \App\Models\Branch::create([
            'organization_id' => $org->id,
            'name' => 'Guwahati Central',
            'code' => 'GHY-01',
            'city' => 'Guwahati',
        ]);
        foreach ([$this->opsExecutive, $this->opsManager, $this->demandManager] as $u) {
            $u->branches()->syncWithoutDetaching([$branch->id]);
        }

        $onboardingProp = Property::create([
            'branch_id' => $branch->id,
            'building_name' => 'Onboarding Rooms Villa',
            'status' => 'Onboarding',
            'is_listed' => false,
        ]);
        OnboardingProject::create(['property_id' => $onboardingProp->id, 'status' => 'Draft']);

        $liveProp = Property::create([
            'branch_id' => $branch->id,
            'building_name' => 'Live Rooms Villa',
            'status' => 'Vacant',
            'is_listed' => true,
        ]);
        OnboardingProject::create(['property_id' => $liveProp->id, 'status' => 'Activated']);

        // Demand Manager cannot toggle is_listed
        $this->actingAs($this->demandManager);
        $this->assertFalse($this->demandManager->can('update', $onboardingProp));
        $listComponent = Livewire::test(ListProperties::class)
            ->assertTableActionHidden('onboarding', $onboardingProp)
            ->assertTableColumnHidden('is_listed');
        $listComponent->call('updateTableColumnState', 'is_listed', $onboardingProp->getKey(), true);
        $this->assertFalse((bool) $onboardingProp->fresh()->is_listed);

        // Operations Executive can mutate rooms during onboarding, but NOT once Activated
        $this->actingAs($this->opsExecutive);
        $rmOnboarding = new RoomsRelationManager;
        $rmOnboarding->ownerRecord = $onboardingProp;
        $this->assertTrue($rmOnboarding->canMutateRooms());

        $rmLive = new RoomsRelationManager;
        $rmLive->ownerRecord = $liveProp;
        $this->assertFalse($rmLive->canMutateRooms());

        // Operations Manager has property.structure.update post-activation
        $this->actingAs($this->opsManager);
        $this->assertTrue($rmLive->canMutateRooms());
    }

    public function test_property_listing_manage_permission_separates_listing_toggle_from_activation(): void
    {
        $org = \Tek2991\Accounting\Models\Organization::create([
            'name' => 'Dwelly Living Private Limited',
            'legal_name' => 'Dwelly Living Private Limited',
        ]);
        $branch = \App\Models\Branch::create([
            'organization_id' => $org->id,
            'name' => 'Guwahati Central',
            'code' => 'GHY-01',
            'city' => 'Guwahati',
        ]);
        foreach ([$this->opsManager, $this->cityManager, $this->owner] as $u) {
            $u->branches()->syncWithoutDetaching([$branch->id]);
        }

        $property = Property::create([
            'branch_id' => $branch->id,
            'building_name' => 'Listing Gate Villa',
            'status' => 'Vacant',
            'is_listed' => false,
        ]);
        OnboardingProject::create(['property_id' => $property->id, 'status' => 'Activated']);

        // Operations Manager can activate properties, but cannot manage public listing
        $this->assertTrue($this->opsManager->can('activate', $property));
        $this->assertFalse($this->opsManager->can('manageListing', $property));

        // City Manager and Business Owner can manage public listing
        $this->assertTrue($this->cityManager->can('manageListing', $property));
        $this->assertTrue($this->owner->can('manageListing', $property));

        // PropertiesTable is_listed column is hidden for Operations Manager
        $this->actingAs($this->opsManager);
        $opsList = Livewire::test(ListProperties::class)
            ->assertTableColumnHidden('is_listed');
        $opsList->call('updateTableColumnState', 'is_listed', $property->getKey(), true);
        $this->assertFalse((bool) $property->fresh()->is_listed);

        // PropertiesTable is_listed column is visible and enabled for City Manager
        $this->actingAs($this->cityManager);
        $cityList = Livewire::test(ListProperties::class)
            ->assertTableColumnVisible('is_listed');
        $cityCol = $cityList->instance()->getTable()->getColumn('is_listed')->record($property);
        $this->assertFalse($cityCol->isDisabled());
    }

    public function test_directory_and_crm_navigation_is_restricted_to_owner_and_city_manager(): void
    {
        $resources = [
            \App\Filament\Resources\Parties\PartyResource::class,
            \App\Filament\Resources\CommunicationLogs\CommunicationLogResource::class,
            \App\Filament\Resources\Operations\MOUResource::class,
            \App\Filament\Resources\Operations\OpportunityResource::class,
        ];

        foreach ([$this->owner, $this->cityManager] as $allowed) {
            $this->actingAs($allowed);
            foreach ($resources as $resource) {
                $this->assertTrue($resource::shouldRegisterNavigation(), "{$allowed->name} should see {$resource}");
            }
        }

        foreach ([$this->supplyManager, $this->demandManager, $this->opsManager, $this->opsExecutive, $this->accountant] as $denied) {
            $this->actingAs($denied);
            foreach ($resources as $resource) {
                $this->assertFalse($resource::shouldRegisterNavigation(), "{$denied->name} should not see {$resource}");
            }
        }
    }
}
