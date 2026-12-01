<?php

namespace Tests\Feature;

use App\Domain\Agreement\Models\TenancyAgreement;
use App\Domain\Geographic\Models\City;
use App\Domain\Geographic\Models\District;
use App\Domain\Geographic\Models\Locality;
use App\Domain\Mou\Models\Mou;
use App\Domain\Opportunity\Models\OpportunitySource;
use App\Domain\Party\Models\Party;
use App\Domain\Property\Models\Property;
use App\Domain\Property\Services\PropertyCsvImportService;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\FinancialModelSeeder;
use Database\Seeders\OpportunitySourceSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RegionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tek2991\Accounting\Database\Seeders\IndianStatesSeeder;
use Tek2991\Accounting\Models\State;
use Tests\TestCase;

class SeedPropertiesFromCsvTest extends TestCase
{
    use RefreshDatabase;

    protected string $tempCsvPath;
    protected string $tempSpecsCsvPath;
    protected string $tempTenantsCsvPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempCsvPath = storage_path('framework/testing/test_properties.csv');
        $this->tempSpecsCsvPath = storage_path('framework/testing/test_specs.csv');
        $this->tempTenantsCsvPath = storage_path('framework/testing/test_tenants.csv');
        File::ensureDirectoryExists(dirname($this->tempCsvPath));

        // Seed basic reference data
        $this->seed(IndianStatesSeeder::class);
        $this->seed(ReferenceDataSeeder::class);
        $this->seed(OpportunitySourceSeeder::class);
        $this->seed(FinancialModelSeeder::class);
        $this->seed(RegionsSeeder::class);

        // Ensure Bangalore exists
        $karnatakaState = State::where('name', 'Karnataka')->first();
        if ($karnatakaState) {
            $blrDistrict = District::firstOrCreate([
                'state_id' => $karnatakaState->id,
                'name' => 'Bangalore Urban',
            ], ['slug' => 'bangalore-urban', 'is_active' => true]);

            $blrCity = City::firstOrCreate([
                'district_id' => $blrDistrict->id,
                'name' => 'Bangalore',
            ], ['slug' => 'bangalore', 'is_active' => true]);

            Locality::firstOrCreate([
                'city_id' => $blrCity->id,
                'name' => 'Whitefield',
            ], ['slug' => 'whitefield', 'pincode' => '560066', 'is_active' => true]);

            Locality::firstOrCreate([
                'city_id' => $blrCity->id,
                'name' => 'Bellandur',
            ], ['slug' => 'bellandur', 'pincode' => '560103', 'is_active' => true]);
        }

        // Ensure Organization and Branches
        $org = \Tek2991\Accounting\Models\Organization::firstOrCreate(
            ['id' => 1],
            ['name' => 'Dwelly India', 'legal_name' => 'Dwelly Realtech Pvt Ltd', 'currency' => 'INR']
        );

        Branch::firstOrCreate(['id' => 1], [
            'organization_id' => $org->id,
            'name' => 'Guwahati Head Office',
            'code' => 'GHY',
            'city' => 'Guwahati',
            'is_active' => true,
        ]);
        Branch::firstOrCreate(['id' => 2], [
            'organization_id' => $org->id,
            'name' => 'Bangalore Branch',
            'code' => 'BLR',
            'city' => 'Bangalore',
            'is_active' => true,
        ]);

        // Ensure Admin user
        User::firstOrCreate(['email' => 'admin@dwelly.in'], ['name' => 'Dwelly Admin', 'password' => bcrypt('password')]);
    }

    protected function tearDown(): void
    {
        if (File::exists($this->tempCsvPath)) {
            File::delete($this->tempCsvPath);
        }
        if (File::exists($this->tempSpecsCsvPath)) {
            File::delete($this->tempSpecsCsvPath);
        }
        if (File::exists($this->tempTenantsCsvPath)) {
            File::delete($this->tempTenantsCsvPath);
        }

        parent::tearDown();
    }

    public function test_dry_run_validates_existing_template_csv_without_errors(): void
    {
        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => 'database/seeders/data/existing_properties_template.csv',
            '--dry-run' => true,
        ])
        ->expectsOutputToContain('Dry run validation succeeded for 5 rows.')
        ->assertExitCode(0);
    }

    public function test_can_import_existing_master_templates_live(): void
    {
        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => 'database/seeders/data/existing_properties_template.csv',
        ])
        ->expectsOutputToContain('Successfully imported 5 of 5 properties.')
        ->assertExitCode(0);

        // Verify GAU-0091 (Occupied, Rent Share, Signatory Self, Abhishek & Priya)
        $prop1 = Property::where('code', 'GAU-0091')->first();
        $this->assertNotNull($prop1);
        $this->assertEquals('Occupied', $prop1->status);
        $mou1 = Mou::where('property_id', $prop1->id)->first();
        $this->assertNotNull($mou1);
        $this->assertMatchesRegularExpression('/^MOU-\d{4}-\d{5}$/', $mou1->number);
        $this->assertTrue($mou1->legal_terms['is_rent_sharing']);
        $this->assertEquals('Rent share', $mou1->legal_terms['financial_model_name']);
        $this->assertFalse($mou1->is_signatory_different);

        $ag1 = TenancyAgreement::where('property_id', $prop1->id)->first();
        $this->assertNotNull($ag1);
        $this->assertMatchesRegularExpression('/^TNC-\d{4}-\d{5}$/', $ag1->code);
        $this->assertEquals('Abhishek Sen', $ag1->primaryTenant->party->display_name);
        $this->assertCount(1, $ag1->secondary_tenants);
        $this->assertEquals('Priya Sen', $ag1->secondary_tenants[0]['name']);
        $this->assertEquals('Spouse', $ag1->secondary_tenants[0]['relationship']);

        // Verify GAU-0092 (Occupied, Rent Share, Signatory Different Anupam Saikia)
        $prop2 = Property::where('code', 'GAU-0092')->first();
        $this->assertNotNull($prop2);
        $mou2 = Mou::where('property_id', $prop2->id)->first();
        $this->assertTrue($mou2->is_signatory_different);
        $this->assertEquals('Anupam Saikia', $mou2->signatory_details['name']);
        $ag2 = TenancyAgreement::where('property_id', $prop2->id)->first();
        $this->assertEquals('Jiten Bordoloi', $ag2->primaryTenant->party->display_name);
        $this->assertCount(1, $ag2->secondary_tenants);
        $this->assertEquals('Bikash Baruah', $ag2->secondary_tenants[0]['name']);

        // Verify GAU-0093 (Vacant, Annual Subscription)
        $prop3 = Property::where('code', 'GAU-0093')->first();
        $this->assertNotNull($prop3);
        $this->assertEquals('Vacant', $prop3->status);
        $mou3 = Mou::where('property_id', $prop3->id)->first();
        $this->assertFalse($mou3->legal_terms['is_rent_sharing']);
        $this->assertEquals('Annual subscription', $mou3->legal_terms['financial_model_name']);
        $this->assertEquals(0, $prop3->agreements()->count());
    }

    public function test_validation_fails_on_missing_required_headers(): void
    {
        File::put($this->tempCsvPath, "property_code,some_field\nPROP-01,Test");

        $service = app(PropertyCsvImportService::class);
        $result = $service->import($this->tempCsvPath, true);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Missing required column header', $result['errors'][0]);
    }

    public function test_validation_fails_when_occupied_property_lacks_tenant(): void
    {
        $csvContent = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'mou_number', 'mou_start_date', 'mou_status',
            'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee', 'mou_pdf_file', 'tenant_name',
            'tenant_phone', 'tenant_email', 'tenant_pan', 'tenant_aadhaar', 'agreement_code', 'agreement_start_date',
            'agreement_end_date', 'lock_in_months', 'notice_period_days', 'agreement_pdf_file', 'photo_files'
        ]) . "\n";

        $csvContent .= 'TEST-001,Test Heights,"123 Main St",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Semi-Furnished,2,5,1000,Occupied,true,2026-01-01,Owner Name,9999911111,owner@test.com,,,,,,,,25000,50000,,,,,,' . "\n";

        File::put($this->tempCsvPath, $csvContent);

        $service = app(PropertyCsvImportService::class);
        $result = $service->import($this->tempCsvPath, true);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString("'tenant_name' is required when property_status is 'Occupied'", implode(' ', $result['errors']));
    }

    public function test_can_seed_properties_mous_agreements_and_photos(): void
    {
        $csvContent = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'mou_number', 'mou_start_date', 'mou_status',
            'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee', 'mou_pdf_file', 'tenant_name',
            'tenant_phone', 'tenant_email', 'tenant_pan', 'tenant_aadhaar', 'agreement_code', 'agreement_start_date',
            'agreement_end_date', 'lock_in_months', 'notice_period_days', 'agreement_pdf_file', 'photo_files'
        ]) . "\n";

        // Occupied Property
        $csvContent .= 'TEST-OCC-01,Orchid Residency,"Flat 1A, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Semi-Furnished,1,4,1100,Occupied,true,2026-01-01,Mr Owner,9876500001,owner.orchid@test.com,PANOW0001Z,987654321099,HDFC Bank,50100999991,HDFC0000084,MOU-TEST-01,2025-10-01,converted,8.0,22000,44000,1500,,Mr Tenant,9876500002,tenant.orchid@test.com,PANTN0002X,123456789099,TNC-TEST-01,2026-01-01,2026-12-31,6,30,,photos/orchid_ext.jpg' . "\n";

        // Vacant Property
        $csvContent .= 'TEST-VAC-01,Palm Grove Villa,"Villa 5, Whitefield",,Whitefield,Bangalore,Karnataka,560066,3 BHK,Villa,Fully Furnished,1,2,2200,Vacant,true,2026-02-01,Ms Owner,9876500003,owner.palm@test.com,PANOW0002Y,987654321088,ICICI Bank,00020999992,ICIC0000002,MOU-TEST-02,2025-11-01,converted,8.0,60000,180000,4000,,,,,,,,,,,photos/palm_villa.jpg' . "\n";

        File::put($this->tempCsvPath, $csvContent);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
        ])
        ->expectsOutputToContain('Successfully imported 2 of 2 properties.')
        ->assertExitCode(0);

        // 1. Verify Occupied Property
        $propOcc = Property::where('code', 'TEST-OCC-01')->first();
        $this->assertNotNull($propOcc);
        $this->assertEquals('Orchid Residency', $propOcc->building_name);
        $this->assertEquals('Occupied', $propOcc->status);
        $this->assertEquals('Guwahati', $propOcc->city);

        // Verify MOU & Spatie Media
        $mouOcc = Mou::where('property_id', $propOcc->id)->first();
        $this->assertNotNull($mouOcc);
        $this->assertMatchesRegularExpression('/^MOU-\d{4}-\d{5}$/', $mouOcc->number);
        $this->assertTrue($mouOcc->hasMedia('signed_pdf'));

        // Verify Tenancy Agreement & Role & Spatie Media
        $agreementOcc = TenancyAgreement::where('property_id', $propOcc->id)->first();
        $this->assertNotNull($agreementOcc);
        $this->assertMatchesRegularExpression('/^TNC-\d{4}-\d{5}$/', $agreementOcc->code);
        $this->assertTrue($agreementOcc->hasMedia('signed_agreement'));
        $this->assertEquals('Mr Tenant', $agreementOcc->primaryTenant?->party?->display_name);

        // Verify Photos
        $this->assertGreaterThan(0, $propOcc->photos()->count());

        // 2. Verify Vacant Property
        $propVac = Property::where('code', 'TEST-VAC-01')->first();
        $this->assertNotNull($propVac);
        $this->assertEquals('Palm Grove Villa', $propVac->building_name);
        $this->assertEquals('Vacant', $propVac->status);
        $this->assertEquals('Bangalore', $propVac->city);

        // Verify Vacant Property has no tenancy agreement
        $this->assertEquals(0, $propVac->agreements()->count());

        // Verify Owner Party
        $ownerVac = Party::where('email', 'owner.palm@test.com')->first();
        $this->assertNotNull($ownerVac);
        $this->assertEquals('Ms Owner', $ownerVac->display_name);
    }

    public function test_can_auto_discover_mou_tenancy_and_photos_from_property_code_folder(): void
    {
        $propFolder = storage_path('app/seed_assets/properties/TEST-DIR-01');
        $photosFolder = "{$propFolder}/photos";
        File::ensureDirectoryExists($photosFolder);

        File::put("{$propFolder}/mou.pdf", '%PDF-1.4 mock mou');
        File::put("{$propFolder}/tenancy.pdf", '%PDF-1.4 mock tenancy');
        File::put("{$photosFolder}/01_elevation.jpg", 'mock image 1');
        File::put("{$photosFolder}/02_living.jpg", 'mock image 2');

        // CSV without any file path columns
        $csvContent = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'mou_number', 'mou_start_date', 'mou_status',
            'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee', 'tenant_name', 'tenant_phone',
            'tenant_email', 'tenant_pan', 'tenant_aadhaar', 'agreement_code', 'agreement_start_date', 'agreement_end_date',
            'lock_in_months', 'notice_period_days'
        ]) . "\n";

        $csvContent .= 'TEST-DIR-01,Folder Test Tower,"Flat 10A, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Semi-Furnished,10,12,1200,Occupied,true,2026-01-01,Folder Owner,9876540001,folder.owner@test.com,PANFO0001Z,987654329999,HDFC Bank,50100888881,HDFC0000084,MOU-DIR-01,2025-10-01,converted,8.0,30000,60000,2500,Folder Tenant,9876540002,folder.tenant@test.com,PANTN9999X,123456789999,TNC-DIR-01,2026-01-01,2026-12-31,6,30' . "\n";

        File::put($this->tempCsvPath, $csvContent);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
        ])
        ->expectsOutputToContain('Successfully imported 1 of 1 properties.')
        ->assertExitCode(0);

        $prop = Property::where('code', 'TEST-DIR-01')->first();
        $this->assertNotNull($prop);

        // Verify MOU picked up mou.pdf from folder
        $mou = Mou::where('property_id', $prop->id)->first();
        $this->assertNotNull($mou);
        $this->assertEquals('mou.pdf', $mou->getFirstMedia('signed_pdf')?->file_name);

        // Verify Tenancy Agreement picked up tenancy.pdf from folder
        $agreement = TenancyAgreement::where('property_id', $prop->id)->first();
        $this->assertNotNull($agreement);
        $this->assertEquals('tenancy.pdf', $agreement->getFirstMedia('signed_agreement')?->file_name);

        // Verify Photos picked up all images from photos/ folder
        $photos = $prop->photos()->orderBy('order_column')->get();
        $this->assertCount(2, $photos);
        $this->assertTrue($photos[0]->is_featured);
        $this->assertStringContainsString('01_elevation.jpg', $photos[0]->file_path);
        $this->assertFalse($photos[1]->is_featured);
        $this->assertStringContainsString('02_living.jpg', $photos[1]->file_path);

        // Clean up test folder
        File::deleteDirectory($propFolder);
    }

    public function test_can_seed_property_specifications_from_separate_csv(): void
    {
        // 1. Property CSV
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'mou_number', 'mou_start_date', 'mou_status',
            'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        $propCsv .= 'TEST-SPEC-01,Royal Palm,"Flat 301, Zoo Road",,Zoo Road,Guwahati,Assam,781024,3 BHK,Apartment,Semi-Furnished,3,6,1500,Vacant,true,2026-01-01,Spec Owner,9876540010,spec.owner@test.com,PANS0001Z,987654320010,HDFC Bank,50100888882,HDFC0000084,MOU-SPEC-01,2025-10-01,converted,8.0,35000,70000,2000' . "\n";
        File::put($this->tempCsvPath, $propCsv);

        // 2. Separate Specifications CSV
        $specsCsv = implode(',', [
            'property_code', 'room_living_room', 'room_kitchen', 'room_master_bedroom', 'room_second_bedroom',
            'room_third_bedroom', 'room_guest_bedroom', 'room_attached_bathroom', 'room_common_bathroom',
            'room_balcony', 'room_pooja_room', 'room_servant_room', 'room_study_room',
            'amenity_lift', 'amenity_power_backup', 'amenity_security', 'amenity_parking', 'amenity_gym', 'amenity_swimming_pool', 'amenity_clubhouse',
            'inv_fan', 'inv_light', 'inv_ac', 'inv_bed', 'inv_wardrobe', 'inv_sofa', 'inv_dining_set', 'inv_geyser', 'inv_fridge', 'inv_tv', 'inv_washing_machine', 'inv_microwave', 'inv_water_purifier', 'inv_chimney', 'inv_keys'
        ]) . "\n";

        $specsCsv .= 'TEST-SPEC-01,1,1,1,1,1,0,2,1,2,yes,no,no,yes,yes,yes,yes,no,no,no,5,10,3,3,3,1,1,2,0,0,0,0,0,1,4' . "\n";
        File::put($this->tempSpecsCsvPath, $specsCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
            '--specs-file' => $this->tempSpecsCsvPath,
        ])
        ->expectsOutputToContain('Successfully imported 1 of 1 properties.')
        ->assertExitCode(0);

        $prop = Property::where('code', 'TEST-SPEC-01')->first();
        $this->assertNotNull($prop);

        // Verify custom rooms generated from specs CSV:
        // 1 living + 1 kitchen + 1 master + 1 second + 1 third + 2 att bath + 1 com bath + 2 balcony + 1 pooja = 11
        $this->assertEquals(11, $prop->rooms()->count());
        $this->assertTrue($prop->rooms()->where('custom_name', 'Pooja Room')->exists());
        $this->assertEquals(2, $prop->rooms()->where('custom_name', 'LIKE', 'Front Balcony%')->count());
        $this->assertEquals(2, $prop->rooms()->where('custom_name', 'LIKE', 'Attached Bathroom%')->count());

        // Verify amenities: 4 active (Lift, Power Backup, Security, Parking)
        $this->assertEquals(4, $prop->amenities()->count());

        // Verify inventory: keys = 4, fans = 5, ac = 3
        $invKeys = $prop->inventories()->whereHas('inventoryType', fn ($q) => $q->where('slug', 'keys'))->first();
        $this->assertNotNull($invKeys);
        $this->assertEquals(4, $invKeys->count);

        $invFans = $prop->inventories()->whereHas('inventoryType', fn ($q) => $q->where('slug', 'fan'))->first();
        $this->assertNotNull($invFans);
        $this->assertEquals(5, $invFans->count);
    }

    public function test_can_update_property_specifications_standalone_via_artisan_command(): void
    {
        // 1. Create a base property
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'mou_number', 'mou_start_date', 'mou_status',
            'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        $propCsv .= 'TEST-SPEC-STANDALONE,Silver Crest,"Flat 101, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Unfurnished,1,4,1000,Vacant,true,2026-01-01,Standalone Owner,9876540020,stand.owner@test.com,PANST0001Z,987654320020,HDFC Bank,50100888883,HDFC0000084,MOU-STAND-01,2025-10-01,converted,8.0,20000,40000,1000' . "\n";
        File::put($this->tempCsvPath, $propCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
        ])->assertExitCode(0);

        $prop = Property::where('code', 'TEST-SPEC-STANDALONE')->first();
        $this->assertNotNull($prop);

        // 2. Prepare Specs CSV with custom counts
        $specsCsv = implode(',', [
            'property_code', 'room_living_room', 'room_kitchen', 'room_master_bedroom', 'room_second_bedroom',
            'room_attached_bathroom', 'room_common_bathroom', 'room_balcony', 'room_study_room',
            'amenity_lift', 'amenity_power_backup', 'amenity_gym',
            'inv_fan', 'inv_light', 'inv_ac', 'inv_keys'
        ]) . "\n";

        $specsCsv .= 'TEST-SPEC-STANDALONE,1,1,1,1,1,1,1,1,yes,yes,yes,4,8,2,5' . "\n";
        File::put($this->tempSpecsCsvPath, $specsCsv);

        // Test dry-run
        $this->artisan('dwelly:seed-property-specs', [
            '--file' => $this->tempSpecsCsvPath,
            '--dry-run' => true,
        ])
        ->expectsOutputToContain('Dry-run validated specifications for 1 properties.')
        ->assertExitCode(0);

        // Test live update
        $this->artisan('dwelly:seed-property-specs', [
            '--file' => $this->tempSpecsCsvPath,
        ])
        ->expectsOutputToContain('Successfully updated specifications for 1 properties.')
        ->assertExitCode(0);

        $prop->refresh();
        $this->assertEquals(8, $prop->rooms()->count());
        $this->assertTrue($prop->rooms()->where('custom_name', 'Office Room')->exists());
        $this->assertEquals(3, $prop->amenities()->count());

        $invKeys = $prop->inventories()->whereHas('inventoryType', fn ($q) => $q->where('slug', 'keys'))->first();
        $this->assertNotNull($invKeys);
        $this->assertEquals(5, $invKeys->count);
    }

    public function test_can_seed_with_is_rent_sharing_flag_and_financial_models(): void
    {
        // 1. Prepare CSV with one rent-sharing property (true) and one annual subscription (false)
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'mou_start_date', 'mou_status', 'is_rent_sharing',
            'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        // Property 1: is_rent_sharing = true
        $propCsv .= 'TEST-RS-01,Rent Share Residency,"Flat 101, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Semi-Furnished,1,4,1000,Vacant,true,2026-01-01,Owner RS,9876540101,owner.rs@test.com,PANRS0001Z,987654320101,HDFC Bank,50100888881,HDFC0000084,2025-10-01,converted,true,8.5,20000,40000,1000' . "\n";

        // Property 2: is_rent_sharing = false
        $propCsv .= 'TEST-AS-01,Subscription Heights,"Flat 202, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Semi-Furnished,2,4,1000,Vacant,true,2026-01-01,Owner AS,9876540102,owner.as@test.com,PANAS0001Z,987654320102,HDFC Bank,50100888882,HDFC0000084,2025-10-01,converted,false,0.0,25000,50000,1000' . "\n";

        File::put($this->tempCsvPath, $propCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
        ])->assertExitCode(0);

        // Verify Property 1 (Rent Share)
        $prop1 = Property::where('code', 'TEST-RS-01')->first();
        $this->assertNotNull($prop1);
        $mou1 = Mou::where('property_id', $prop1->id)->first();
        $this->assertNotNull($mou1);
        $this->assertEquals('Rent share', $mou1->legal_terms['financial_model_name']);
        $this->assertTrue($mou1->legal_terms['is_rent_sharing']);
        $this->assertEquals(8.5, $mou1->legal_terms['fee_percentage']);

        $finTerm1 = $prop1->financialTerms()->latest()->first();
        $this->assertNotNull($finTerm1);
        $this->assertEquals('Rent share', $finTerm1->pricing_model);
        $this->assertEquals(8.5, (float) $finTerm1->fee_percentage);

        // Verify Property 2 (Annual Subscription)
        $prop2 = Property::where('code', 'TEST-AS-01')->first();
        $this->assertNotNull($prop2);
        $mou2 = Mou::where('property_id', $prop2->id)->first();
        $this->assertNotNull($mou2);
        $this->assertEquals('Annual subscription', $mou2->legal_terms['financial_model_name']);
        $this->assertFalse($mou2->legal_terms['is_rent_sharing']);
        $this->assertEquals(0.0, $mou2->legal_terms['fee_percentage']);

        $finTerm2 = $prop2->financialTerms()->latest()->first();
        $this->assertNotNull($finTerm2);
        $this->assertEquals('Annual subscription', $finTerm2->pricing_model);
        $this->assertEquals(0.0, (float) $finTerm2->fee_percentage);
    }

    public function test_can_seed_with_different_signing_authority(): void
    {
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'is_signatory_different', 'signatory_name',
            'signatory_relation', 'signatory_phone', 'signatory_email', 'signatory_pan', 'signatory_aadhaar',
            'mou_start_date', 'mou_status', 'is_rent_sharing', 'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        // Signatory different: Anupam Saikia as POA Holder
        $propCsv .= 'TEST-POA-01,Heritage Mansion,"Villa 10, Zoo Road",,Zoo Road,Guwahati,Assam,781024,3 BHK,Villa,Semi-Furnished,1,2,1800,Vacant,true,2026-01-01,Biren Saikia,9435012345,biren.saikia@test.com,BCDPS2345N,876543210987,HDFC Bank,5010043891234,HDFC0000084,true,Anupam Saikia,POA Holder / Son,9435099999,anupam.saikia@test.com,DAEPS3456P,887654321098,2025-11-01,converted,true,8.0,35000,70000,2000' . "\n";

        File::put($this->tempCsvPath, $propCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
        ])->assertExitCode(0);

        $prop = Property::where('code', 'TEST-POA-01')->first();
        $this->assertNotNull($prop);
        $mou = Mou::where('property_id', $prop->id)->first();
        $this->assertNotNull($mou);

        $this->assertTrue($mou->is_signatory_different);
        $this->assertEquals('Anupam Saikia', $mou->signatory_details['name']);
        $this->assertEquals('POA Holder / Son', $mou->signatory_details['relation']);
        $this->assertEquals('9435099999', $mou->signatory_details['phone']);
        $this->assertEquals('anupam.saikia@test.com', $mou->signatory_details['email']);
        $this->assertEquals('DAEPS3456P', $mou->signatory_details['pan_number']);
        $this->assertEquals('887654321098', $mou->signatory_details['aadhar_number']);

        // Owner details preserved correctly
        $this->assertEquals('Biren Saikia', $mou->owner_details['name']);
        $this->assertEquals('9435012345', $mou->owner_details['phone']);
    }

    public function test_can_seed_multiple_tenants_from_dedicated_tenants_csv(): void
    {
        // 1. Property CSV (no inline tenant columns)
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'owner_pan', 'owner_aadhaar',
            'owner_bank_name', 'owner_bank_account', 'owner_bank_ifsc', 'mou_start_date', 'mou_status', 'is_rent_sharing',
            'mou_fee_percentage', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        $propCsv .= 'TEST-TEN-01,Skyline Towers,"Flat 4B, Zoo Road",,Zoo Road,Guwahati,Assam,781024,3 BHK,Apartment,Fully Furnished,4,8,1400,Occupied,true,2026-01-01,Owner Skyline,9876540301,owner.sky@test.com,PANSK0001Z,987654320301,HDFC Bank,50100888885,HDFC0000084,2025-10-01,converted,true,8.0,30000,60000,2000' . "\n";
        File::put($this->tempCsvPath, $propCsv);

        // 2. Tenants CSV with 1 Primary Tenant and 2 Secondary Tenants
        $tenantsCsv = implode(',', [
            'property_code', 'is_primary_tenant', 'name', 'relationship', 'phone', 'email', 'address', 'pan', 'aadhaar',
            'parent_name', 'voter_id', 'agreement_start_date', 'agreement_end_date', 'rent_amount', 'security_deposit',
            'lock_in_months', 'notice_period_days'
        ]) . "\n";

        // Primary Tenant
        $tenantsCsv .= 'TEST-TEN-01,true,Vikram Aditya,Self,9864112233,vikram@example.com,"House 5, Zoo Road, Guwahati",PANVK1122M,123456789012,Late S. Aditya,VTR001,2026-01-01,2026-12-31,30000,60000,6,30' . "\n";
        // Secondary Tenant 1 (Spouse)
        $tenantsCsv .= 'TEST-TEN-01,false,Sunita Aditya,Spouse,9864112234,sunita@example.com,"House 5, Zoo Road, Guwahati",PANST1122N,123456789013,R. K. Verma,VTR002,,,,,, ' . "\n";
        // Secondary Tenant 2 (Brother)
        $tenantsCsv .= 'TEST-TEN-01,false,Rahul Aditya,Brother,9864112235,rahul@example.com,"House 5, Zoo Road, Guwahati",PANRH1122P,123456789014,Late S. Aditya,VTR003,,,,,, ' . "\n";

        File::put($this->tempTenantsCsvPath, $tenantsCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
            '--tenants-file' => $this->tempTenantsCsvPath,
        ])
        ->expectsOutputToContain('Successfully imported 1 of 1 properties.')
        ->assertExitCode(0);

        $prop = Property::where('code', 'TEST-TEN-01')->first();
        $this->assertNotNull($prop);

        // Verify Tenancy Agreement
        $agreement = TenancyAgreement::where('property_id', $prop->id)->first();
        $this->assertNotNull($agreement);
        $this->assertMatchesRegularExpression('/^TNC-\d{4}-\d{5}$/', $agreement->code);
        $this->assertEquals(30000, (float) $agreement->rent_amount);
        $this->assertEquals(60000, (float) $agreement->security_deposit);

        // Verify Primary Tenant Role
        $primaryRole = $agreement->primaryTenant;
        $this->assertNotNull($primaryRole);
        $this->assertEquals('Vikram Aditya', $primaryRole->party->display_name);
        $this->assertTrue($primaryRole->is_primary);

        // Verify Secondary Tenants in JSON array
        $this->assertIsArray($agreement->secondary_tenants);
        $this->assertCount(2, $agreement->secondary_tenants);
        $this->assertEquals('Sunita Aditya', $agreement->secondary_tenants[0]['name']);
        $this->assertEquals('Spouse', $agreement->secondary_tenants[0]['relationship']);
        $this->assertEquals('Rahul Aditya', $agreement->secondary_tenants[1]['name']);
        $this->assertEquals('Brother', $agreement->secondary_tenants[1]['relationship']);

        // Verify Secondary Tenants Roles in database
        $secondaryRoles = $agreement->roles()->where('is_primary', false)->get();
        $this->assertCount(2, $secondaryRoles);
    }

    public function test_normalizes_furnishing_variants_and_keeps_missing_floor_space_null(): void
    {
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'is_signatory_different',
            'is_rent_sharing', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        $propCsv .= 'TEST-VAR-01,Unfurnished Flat,"Flat 1, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Un-Furnished,1,4,,Vacant,true,2026-01-01,Owner One,9876540401,owner.var1@test.com,false,true,15000,30000,1000' . "\n";
        $propCsv .= 'TEST-VAR-02,Fully Furnished Flat,"Flat 2, Zoo Road",,Zoo Road,Guwahati,Assam,781024,3 BHK,Apartment,Fully-Furnished,2,4,,Vacant,true,2026-01-01,Owner Two,9876540402,owner.var2@test.com,false,true,25000,50000,2000' . "\n";
        $propCsv .= 'TEST-VAR-03,Semi Furnished Flat,"Flat 3, Zoo Road",,Zoo Road,Guwahati,Assam,781024,1 BHK,Apartment,Semi-Furnished,3,4,850,Vacant,true,2026-01-01,Owner Three,9876540403,owner.var3@test.com,false,true,12000,24000,500' . "\n";

        File::put($this->tempCsvPath, $propCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
        ])->expectsOutputToContain('Successfully imported 3 of 3 properties.')
          ->assertExitCode(0);

        $prop1 = Property::with('furnishingType')->where('code', 'TEST-VAR-01')->firstOrFail();
        $prop2 = Property::with('furnishingType')->where('code', 'TEST-VAR-02')->firstOrFail();
        $prop3 = Property::with('furnishingType')->where('code', 'TEST-VAR-03')->firstOrFail();

        $this->assertEquals('Unfurnished', $prop1->furnishingType?->name);
        $this->assertNull($prop1->floor_space_sqft);

        $this->assertEquals('Fully Furnished', $prop2->furnishingType?->name);
        $this->assertNull($prop2->floor_space_sqft);

        $this->assertEquals('Semi-Furnished', $prop3->furnishingType?->name);
        $this->assertEquals(850, $prop3->floor_space_sqft);
    }

    public function test_specs_csv_overrides_furnishing_sqft_property_type_and_bhk_type_during_property_import(): void
    {
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'is_signatory_different',
            'is_rent_sharing', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        $propCsv .= 'TEST-SPEC-ATTR-01,Spec Override Apt,"Flat 1, Zoo Road",,Zoo Road,Guwahati,Assam,781024,BHK,Apartment,Un-Furnished,1,4,,Vacant,true,2026-01-01,Owner A,9876540501,owner.spec1@test.com,false,true,18000,36000,1500' . "\n";
        $propCsv .= 'TEST-SPEC-ATTR-02,Owner House Unit,"House 2, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,House,Un-Furnished,1,2,,Vacant,true,2026-01-01,Owner B,9876540502,owner.spec2@test.com,false,true,12000,24000,0' . "\n";
        $propCsv .= 'TEST-SPEC-ATTR-03,Large Villa Unit,"House 3, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,House,Un-Furnished,1,2,,Vacant,true,2026-01-01,Owner C,9876540503,owner.spec3@test.com,false,true,45000,90000,0' . "\n";
        $propCsv .= 'TEST-SPEC-ATTR-04,Compact 1BHK Unit,"Flat 4, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Un-Furnished,1,3,,Vacant,true,2026-01-01,Owner D,9876540504,owner.spec4@test.com,false,true,11000,22000,500' . "\n";

        File::put($this->tempCsvPath, $propCsv);

        // Deliberately include leading space in " floor_space_sqft" and comma-formatted numbers like property_specifications_data.csv
        $specsCsv = implode(',', [
            'property_code', 'room_living_room', 'room_kitchen', 'room_master_bedroom',
            'amenity_lift', 'inv_fan', 'inv_keys',
            'furnishing_type', ' floor_space_sqft', 'property_type', 'bhk_type',
        ]) . "\n";

        $specsCsv .= 'TEST-SPEC-ATTR-01,1,1,1,yes,5,yes,Semi furnished,"1,400",Apartment,3BHK2W' . "\n";
        $specsCsv .= 'TEST-SPEC-ATTR-02,1,1,1,no,3,yes,Fully furnished,"1,050",Owner House,1RK1W' . "\n";
        $specsCsv .= 'TEST-SPEC-ATTR-03,1,1,1,no,8,yes,Unfurnished,"2,800",Owner House,5BHK4W' . "\n";
        $specsCsv .= 'TEST-SPEC-ATTR-04,1,1,1,yes,2,yes,Semi furnished,800,Apartment,1BHK1' . "\n";

        File::put($this->tempSpecsCsvPath, $specsCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
            '--specs-file' => $this->tempSpecsCsvPath,
        ])->expectsOutputToContain('Successfully imported 4 of 4 properties.')
          ->assertExitCode(0);

        $p1 = Property::with(['bhkType', 'propertyType', 'furnishingType', 'rooms'])->where('code', 'TEST-SPEC-ATTR-01')->firstOrFail();
        $this->assertEquals('3 BHK', $p1->bhkType?->name);
        $this->assertEquals('Apartment', $p1->propertyType?->name);
        $this->assertEquals('Semi-Furnished', $p1->furnishingType?->name);
        $this->assertEquals(1400, $p1->floor_space_sqft);
        $this->assertEquals(420, $p1->rooms->firstWhere('custom_name', 'Living Room')?->area);

        $p2 = Property::with(['bhkType', 'propertyType', 'furnishingType'])->where('code', 'TEST-SPEC-ATTR-02')->firstOrFail();
        $this->assertEquals('1 RK', $p2->bhkType?->name);
        $this->assertEquals('Independent House', $p2->propertyType?->name);
        $this->assertEquals('Fully Furnished', $p2->furnishingType?->name);
        $this->assertEquals(1050, $p2->floor_space_sqft);

        $p3 = Property::with(['bhkType', 'propertyType', 'furnishingType'])->where('code', 'TEST-SPEC-ATTR-03')->firstOrFail();
        $this->assertEquals('5+ BHK', $p3->bhkType?->name);
        $this->assertEquals('Independent House', $p3->propertyType?->name);
        $this->assertEquals('Unfurnished', $p3->furnishingType?->name);
        $this->assertEquals(2800, $p3->floor_space_sqft);

        $p4 = Property::with(['bhkType', 'propertyType', 'furnishingType'])->where('code', 'TEST-SPEC-ATTR-04')->firstOrFail();
        $this->assertEquals('1 BHK', $p4->bhkType?->name);
        $this->assertEquals('Apartment', $p4->propertyType?->name);
        $this->assertEquals('Semi-Furnished', $p4->furnishingType?->name);
        $this->assertEquals(800, $p4->floor_space_sqft);
    }

    public function test_standalone_seed_property_specs_updates_furnishing_sqft_property_type_and_bhk_type(): void
    {
        $propCsv = implode(',', [
            'property_code', 'building_name', 'address_line_1', 'address_line_2', 'locality', 'city', 'state', 'pincode',
            'bhk_type', 'property_type', 'furnishing_type', 'floor', 'total_floors', 'floor_space_sqft', 'property_status',
            'is_listed', 'available_from', 'owner_name', 'owner_phone', 'owner_email', 'is_signatory_different',
            'is_rent_sharing', 'rent_amount', 'security_deposit', 'society_fee'
        ]) . "\n";

        $propCsv .= 'TEST-SPEC-UPD-01,Standalone Update House,"House 10, Zoo Road",,Zoo Road,Guwahati,Assam,781024,2 BHK,Apartment,Unfurnished,1,2,900,Vacant,true,2026-01-01,Update Owner,9876540601,owner.upd@test.com,false,true,22000,44000,0' . "\n";
        File::put($this->tempCsvPath, $propCsv);

        $this->artisan('dwelly:seed-properties-csv', [
            '--file' => $this->tempCsvPath,
        ])->assertExitCode(0);

        $specsCsv = implode(',', [
            'property_code', 'room_living_room', 'room_kitchen', 'room_master_bedroom',
            'amenity_parking', 'inv_fan', 'inv_keys',
            'furnishing_type', ' floor_space_sqft', 'property_type', 'bhk_type',
        ]) . "\n";
        $specsCsv .= 'TEST-SPEC-UPD-01,1,1,1,yes,4,yes,Semi furnished,"1,500",Owner House,3BHK3W' . "\n";
        File::put($this->tempSpecsCsvPath, $specsCsv);

        $this->artisan('dwelly:seed-property-specs', [
            '--file' => $this->tempSpecsCsvPath,
        ])->expectsOutputToContain('Successfully updated specifications for 1 properties.')
          ->assertExitCode(0);

        $prop = Property::with(['bhkType', 'propertyType', 'furnishingType', 'rooms'])->where('code', 'TEST-SPEC-UPD-01')->firstOrFail();
        $this->assertEquals('3 BHK', $prop->bhkType?->name);
        $this->assertEquals('Independent House', $prop->propertyType?->name);
        $this->assertEquals('Semi-Furnished', $prop->furnishingType?->name);
        $this->assertEquals(1500, $prop->floor_space_sqft);
        $this->assertEquals(450, $prop->rooms->firstWhere('custom_name', 'Living Room')?->area);
    }
}
