<?php

namespace Tests\Feature;

use Database\Seeders\DeliveryLocationSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GraduationCheckoutTest extends TestCase
{
    private const ENDPOINT = '/api/v1/sashes/graduation-wear/validate-checkout';

    private const CONTACT = ['full_name' => 'خريج تجريبي', 'phone' => '+962790000000', 'payment_method' => 'card'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');

        foreach (['governorates' => 'country_id', 'cities' => 'governorate_id', 'areas' => 'city_id'] as $table => $parent) {
            Schema::create($table, function (Blueprint $schema) use ($parent) {
                $schema->id();
                $schema->unsignedBigInteger($parent)->nullable();
                $schema->unsignedBigInteger('logestechs_id')->nullable();
                $schema->string('name_ar');
                $schema->string('name_en');
                $schema->boolean('is_active')->default(true);
                $schema->timestamps();
            });
        }
    }

    public function test_directory_bootstraps_once_and_lists_only_children_of_the_selection(): void
    {
        $prefix = '/api/v1/locations/';
        $this->getJson($prefix.'governorates')->assertJsonCount(0, 'data');
        $this->seed(DeliveryLocationSeeder::class);
        $region = $this->getJson($prefix.'governorates')->assertOk()->json('data.0.id');
        $cities = $this->getJson($prefix.'cities/'.$region)->assertOk()->json('data');
        $this->assertNotEmpty($cities);
        $this->assertEqualsCanonicalizing(DB::table('cities')->where('governorate_id', $region)->pluck('id')->all(), array_column($cities, 'id'));
        $city = $cities[0]['id'];
        $areas = $this->getJson($prefix.'areas/'.$city)->assertOk()->json('data');
        $this->assertNotEmpty($areas);
        $this->assertEqualsCanonicalizing(DB::table('areas')->where('city_id', $city)->pluck('id')->all(), array_column($areas, 'id'));

        $counts = array_map(fn ($table) => DB::table($table)->count(), ['governorates', 'cities', 'areas']);
        DB::table('areas')->where('id', $areas[0]['id'])->update(['is_active' => false]);
        $this->seed(DeliveryLocationSeeder::class);
        $this->assertSame($counts, array_map(fn ($table) => DB::table($table)->count(), ['governorates', 'cities', 'areas']));
        $this->assertDatabaseHas('areas', ['id' => $areas[0]['id'], 'is_active' => false]);
    }

    public function test_home_requires_available_related_location_ids_and_valid_contact_details(): void
    {
        $this->seed(DeliveryLocationSeeder::class);
        $area = DB::table('areas')->first();
        $city = DB::table('cities')->find($area->city_id);
        $data = self::CONTACT + ['delivery_target' => 'home', 'governorate_id' => $city->governorate_id,
            'city_id' => $city->id, 'area_id' => $area->id];
        $this->postJson(self::ENDPOINT, $data)->assertOk()->assertJson(['valid' => true]);
        $foreign = DB::table('cities')->where('governorate_id', '!=', $city->governorate_id)->first();
        $this->postJson(self::ENDPOINT, ['city_id' => $foreign->id] + $data)->assertJsonValidationErrors(['city_id', 'area_id']);
        DB::table('areas')->where('id', $area->id)->update(['is_active' => false]);
        $this->postJson(self::ENDPOINT, ['phone' => '+962123', 'email' => 'invalid'] + $data)
            ->assertJsonValidationErrors(['phone', 'email', 'area_id']);
    }

    public function test_campus_uses_the_selected_directory_without_requiring_home_fields(): void
    {
        foreach (['universities', 'diplomas'] as $directory) {
            Schema::create($directory, fn (Blueprint $table) => $table->id());
        }
        DB::table('universities')->insert(['id' => 7]);
        $campus = ['delivery_target' => 'university', 'institution_type' => 'university',
            'institution_id' => 7, 'payment_method' => 'cod'] + self::CONTACT;
        $this->postJson(self::ENDPOINT, $campus)->assertOk();
        $this->postJson(self::ENDPOINT, ['institution_type' => 'college'] + $campus)->assertJsonValidationErrors('institution_id');
    }
}
