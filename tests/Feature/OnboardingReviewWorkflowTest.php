<?php

namespace Tests\Feature;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Geographic\Models\City;
use App\Domain\Geographic\Models\District;
use App\Domain\Geographic\Models\Locality;
use App\Domain\Property\Models\BhkType;
use App\Domain\Property\Models\Establishment;
use App\Domain\Property\Models\EstablishmentType;
use App\Domain\Property\Models\FurnishingType;
use App\Domain\Property\Models\InventoryType;
use App\Domain\Property\Models\OnboardingProject;
use App\Domain\Property\Models\Property;
use App\Domain\Property\Models\PropertyType;
use App\Domain\Property\Models\RoomDefinition;
use App\Domain\Property\Models\RoomType;
use App\Domain\Property\Models\UtilityType;
use App\Filament\Resources\Properties\Widgets\OnboardingProgressWidget;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tek2991\Accounting\Models\Organization;
use Tek2991\Accounting\Models\State;
use Tests\TestCase;

class OnboardingReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected User $executive;

    protected User $reviewer;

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
            'name' => 'Guwahati Branch',
            'code' => 'GHY',
            'city' => 'Guwahati',
            'is_active' => true,
        ]);

        $this->executive = User::factory()->create();
        $this->executive->assignRole(RoleName::OPERATIONS_EXECUTIVE->value);
        $this->executive->branches()->attach($this->branch->id);

        $this->reviewer = User::factory()->create();
        $this->reviewer->assignRole(RoleName::OPERATIONS_MANAGER->value);
        $this->reviewer->branches()->attach($this->branch->id);
    }

    protected function createOperationallyReadyProperty(string $code = 'PROP-RDY-001', bool $withWebsitePricing = true): Property
    {
        Storage::fake('public');

        $state = State::create(['country_id' => 1, 'name' => 'Assam', 'code' => 'AS']);
        $district = District::create(['state_id' => $state->id, 'name' => 'Kamrup', 'slug' => 'kamrup-'.uniqid()]);
        $city = City::create(['district_id' => $district->id, 'name' => 'Guwahati', 'slug' => 'guwahati-'.uniqid()]);
        $locality = Locality::create(['city_id' => $city->id, 'name' => 'Beltola', 'slug' => 'beltola-'.uniqid(), 'is_active' => true]);

        $propType = PropertyType::firstOrCreate(['slug' => 'apartment'], ['name' => 'Apartment']);
        $bhkType = BhkType::firstOrCreate(['slug' => '2-bhk'], ['name' => '2 BHK', 'is_active' => true]);
        $furnishing = FurnishingType::firstOrCreate(
            ['slug' => 'semi-furnished'],
            ['name' => 'Semi-Furnished', 'inventory_validation_rule' => 'skip']
        );

        $property = Property::create([
            'branch_id' => $this->branch->id,
            'code' => $code,
            'building_name' => 'Ready Villa '.$code,
            'address_line_1' => '123 GS Road',
            'latitude' => 26.1445,
            'longitude' => 91.7362,
            'property_type_id' => $propType->id,
            'bhk_type_id' => $bhkType->id,
            'floor_space_sqft' => 1200,
            'furnishing_type_id' => $furnishing->id,
            'locality_id' => $locality->id,
            'city' => $city->name,
            'status' => 'Onboarding',
        ]);

        OnboardingProject::create([
            'property_id' => $property->id,
            'status' => 'Draft',
        ]);

        $roomType = RoomType::firstOrCreate(['slug' => 'bedroom'], ['name' => 'Bedroom']);
        $roomDef = RoomDefinition::firstOrCreate(
            ['slug' => 'master-bedroom'],
            ['room_type_id' => $roomType->id, 'name' => 'Master Bedroom']
        );
        $property->rooms()->create(['room_definition_id' => $roomDef->id]);

        $keyType = InventoryType::firstOrCreate(['slug' => 'keys'], ['name' => 'Keys', 'is_active' => true]);
        $property->inventories()->create(['inventory_type_id' => $keyType->id, 'count' => 2]);

        $photo = UploadedFile::fake()->image('living.jpg')->store('property-photos', 'public');
        $property->photos()->create(['file_path' => $photo, 'is_featured' => true]);

        $utilityType = UtilityType::firstOrCreate(['slug' => 'electricity'], ['name' => 'Electricity', 'is_active' => true]);
        $property->utilities()->create([
            'utility_type_id' => $utilityType->id,
            'paid_by' => 'tenant',
            'effective_from' => now(),
        ]);

        $estType = EstablishmentType::firstOrCreate(['slug' => 'hospital'], ['name' => 'Hospital']);
        $est = Establishment::firstOrCreate(['name' => 'City Hospital'], ['establishment_type_id' => $estType->id]);
        $property->establishments()->create(['establishment_id' => $est->id, 'distance_km' => 1.2]);

        if ($withWebsitePricing) {
            $property->pricingVersions()->create([
                'effective_from' => now(),
                'rent' => 28000,
                'security_deposit' => 56000,
            ]);
        }

        return $property;
    }

    public function test_submit_for_review_action_updates_status_to_pending_review(): void
    {
        $property = $this->createOperationallyReadyProperty('PROP-REV-001', withWebsitePricing: false);

        $this->actingAs($this->executive);

        Livewire::test(OnboardingProgressWidget::class, ['record' => $property])
            ->assertSuccessful()
            ->assertActionEnabled('submitForReview')
            ->callAction('submitForReview')
            ->assertHasNoActionErrors();

        $this->assertEquals('Pending Review', $property->onboardingProject->fresh()->status);
        $this->assertNotNull($property->onboardingProject->fresh()->submitted_at);
    }

    public function test_request_changes_updates_status_and_stores_notes(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'code' => 'PROP-REV-002',
            'building_name' => 'Revision Needed Property',
            'status' => 'Onboarding',
        ]);

        $project = OnboardingProject::create([
            'property_id' => $property->id,
            'status' => 'Pending Review',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->reviewer);

        Livewire::test(OnboardingProgressWidget::class, ['record' => $property])
            ->callAction('requestChanges', [
                'review_notes' => 'Please upload clear photos of room 2 and verify electricity consumer number.',
            ])
            ->assertHasNoActionErrors();

        $freshProject = $project->fresh();
        $this->assertEquals('Changes Requested', $freshProject->status);
        $this->assertEquals('Please upload clear photos of room 2 and verify electricity consumer number.', $freshProject->review_notes);
        $this->assertEquals($this->reviewer->id, $freshProject->reviewer_id);
    }

    public function test_approve_and_activate_property_requires_website_pricing_version_and_activates(): void
    {
        $property = $this->createOperationallyReadyProperty('PROP-REV-003', withWebsitePricing: false);
        $property->onboardingProject->update([
            'status' => 'Pending Review',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->reviewer);

        // Cannot activate before website PricingVersion is added
        Livewire::test(OnboardingProgressWidget::class, ['record' => $property])
            ->assertActionDisabled('activateProperty');

        // Reviewer adds website pricing (may differ from MOU owner rent)
        $property->pricingVersions()->create([
            'effective_from' => now(),
            'rent' => 32000,
            'security_deposit' => 64000,
        ]);

        Livewire::test(OnboardingProgressWidget::class, ['record' => $property->fresh()])
            ->assertActionEnabled('activateProperty')
            ->callAction('activateProperty')
            ->assertHasNoActionErrors();

        $this->assertEquals('Activated', $property->onboardingProject->fresh()->status);
        $this->assertEquals('Vacant', $property->fresh()->status);
        $this->assertEquals($this->reviewer->id, $property->onboardingProject->fresh()->reviewer_id);
    }

    public function test_unauthorized_user_cannot_call_review_or_activate_actions(): void
    {
        $property = $this->createOperationallyReadyProperty('PROP-REV-UNAUTH');
        $property->onboardingProject->update([
            'status' => 'Pending Review',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->executive);

        Livewire::test(OnboardingProgressWidget::class, ['record' => $property])
            ->assertActionHidden('activateProperty')
            ->assertActionHidden('requestChanges');

        $this->expectException(AuthorizationException::class);
        \Illuminate\Support\Facades\Gate::forUser($this->executive)->authorize('activate', $property);
    }

    public function test_progress_widget_refreshes_dynamically_on_event_dispatch(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'code' => 'PROP-DYN-001',
            'building_name' => 'Dynamic Progress Test',
            'status' => 'Onboarding',
        ]);

        OnboardingProject::create([
            'property_id' => $property->id,
            'status' => 'Draft',
        ]);

        $this->actingAs($this->executive);

        $component = Livewire::test(OnboardingProgressWidget::class, ['record' => $property])
            ->assertSee('At least one room is required.');

        // Add rooms to the property
        $roomDefinition = RoomDefinition::create([
            'room_type_id' => RoomType::create(['name' => 'Bedroom', 'slug' => 'bedroom'])->id,
            'name' => 'Master Bedroom',
            'slug' => 'master-bedroom',
        ]);

        $property->rooms()->create([
            'room_definition_id' => $roomDefinition->id,
        ]);

        // Dispatch event without full page refresh
        $component->dispatch('refresh-onboarding-progress')
            ->assertDontSee('At least one room is required.');
    }

    public function test_utilities_and_inventory_updates_refresh_progress_widget(): void
    {
        $property = Property::create([
            'branch_id' => $this->branch->id,
            'code' => 'PROP-DYN-002',
            'building_name' => 'Dynamic Utility & Inventory Test',
            'status' => 'Onboarding',
        ]);

        OnboardingProject::create([
            'property_id' => $property->id,
            'status' => 'Draft',
        ]);

        $this->actingAs($this->executive);

        $widget = Livewire::test(OnboardingProgressWidget::class, ['record' => $property])
            ->assertSee('At least one utility (e.g. Electricity) must be configured.')
            ->assertSee('Keys must be added to the inventory.');

        // Add utility
        $utilityType = UtilityType::create([
            'name' => 'Electricity',
            'slug' => 'electricity',
            'is_active' => true,
        ]);

        $property->utilities()->create([
            'utility_type_id' => $utilityType->id,
            'paid_by' => 'tenant',
            'effective_from' => now(),
        ]);

        // Add keys inventory
        $keyType = InventoryType::create([
            'name' => 'Keys',
            'slug' => 'keys',
            'is_active' => true,
        ]);

        $property->inventories()->create([
            'inventory_type_id' => $keyType->id,
            'count' => 3,
        ]);

        $widget->dispatch('refresh-onboarding-progress')
            ->assertDontSee('At least one utility (e.g. Electricity) must be configured.')
            ->assertDontSee('Keys must be added to the inventory.');
    }
}
