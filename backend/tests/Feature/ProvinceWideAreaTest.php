<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * "All cities and municipalities": one service area that covers every town in a province (or, in a region with
 * no provinces such as NCR, the whole region).
 */
class ProvinceWideAreaTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const TANJAY = '0704622000';

    private const DUMAGUETE = '0704610000';

    private const CEBU_CITY = '0702200000';

    private const MANILA = '1380600000';

    private User $providerUser;

    private int $providerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMarketplaceReferenceData();
        $now = now();
        DB::table('provinces')->insert(['code' => '0702200000', 'region_code' => '0700000000', 'name' => 'Cebu', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('regions')->insert(['code' => '1300000000', 'name' => 'NCR', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('city_municipalities')->insert([
            ['code' => self::CEBU_CITY, 'region_code' => '0700000000', 'province_code' => '0702200000', 'name' => 'Cebu City', 'type' => 'city', 'created_at' => $now, 'updated_at' => $now],
            ['code' => self::MANILA, 'region_code' => '1300000000', 'province_code' => null, 'name' => 'Manila', 'type' => 'city', 'created_at' => $now, 'updated_at' => $now],
        ]);
        $this->providerUser = User::factory()->create();
        $this->providerId = $this->approvedProvider($this->providerUser, 'Ana Electrical');
        // Start from province-wide coverage only: drop the Tanjay area the helper adds.
        DB::table('provider_service_areas')->where('provider_profile_id', $this->providerId)->delete();
    }

    private function addAllOfNegrosOriental(): TestResponse
    {
        return $this->actingAs($this->providerUser)->postJson('/api/provider/areas', ['region' => 'Region VII', 'province' => 'Negros Oriental', 'allCities' => true]);
    }

    private function search(string $cityCode): array
    {
        return $this->actingAs(User::factory()->create())->getJson('/api/providers?cityCode='.$cityCode)->assertOk()->json('data');
    }

    public function test_the_provider_adds_every_town_in_the_province_as_one_area(): void
    {
        $this->addAllOfNegrosOriental()->assertOk()
            ->assertJsonCount(1, 'areas')
            ->assertJsonPath('areas.0.allCities', true)
            ->assertJsonPath('areas.0.province', 'Negros Oriental')
            ->assertJsonPath('areas.0.city', '')
            ->assertJsonPath('areas.0.barangay', null);
    }

    public function test_the_same_province_cannot_be_added_twice(): void
    {
        $this->addAllOfNegrosOriental()->assertOk();
        $this->addAllOfNegrosOriental()->assertStatus(409);
    }

    public function test_a_barangay_cannot_be_sent_with_all_cities(): void
    {
        $this->actingAs($this->providerUser)->postJson('/api/provider/areas', ['region' => 'Region VII', 'province' => 'Negros Oriental', 'allCities' => true, 'barangay' => 'Barangay IX'])
            ->assertUnprocessable()->assertJsonValidationErrors('barangay');
    }

    public function test_a_city_is_still_needed_without_all_cities(): void
    {
        $this->actingAs($this->providerUser)->postJson('/api/provider/areas', ['region' => 'Region VII', 'province' => 'Negros Oriental'])
            ->assertUnprocessable()->assertJsonValidationErrors('city');
    }

    public function test_customers_in_every_town_of_the_province_find_the_provider_and_no_one_outside_it(): void
    {
        $this->addAllOfNegrosOriental()->assertOk();
        $this->actingAs($this->providerUser)->patchJson('/api/provider/accepting', ['accepting' => true])->assertOk();

        foreach ([self::TANJAY => 'Tanjay City', self::DUMAGUETE => 'Dumaguete City'] as $code => $name) {
            $found = $this->search($code);
            $this->assertSame([(string) $this->providerId], array_column($found, 'id'), $name);
            $this->assertSame($name, $found[0]['serviceAreaLabel']);
        }
        $this->assertSame([], $this->search(self::CEBU_CITY));
    }

    public function test_a_customer_in_the_province_can_send_a_home_service_request(): void
    {
        $this->addAllOfNegrosOriental()->assertOk();
        $this->actingAs($this->providerUser)->patchJson('/api/provider/accepting', ['accepting' => true])->assertOk();
        $customer = User::factory()->create();
        $locationId = (int) $this->actingAs($customer)->postJson('/api/me/service-locations', [
            'label' => 'Home', 'region_code' => '0700000000', 'province_code' => '0704600000',
            'city_municipality_code' => self::TANJAY, 'barangay_code' => '0704622009', 'address_line' => '12 Rizal Street', 'is_default' => true,
        ])->assertCreated()->json('data.id');

        $this->actingAs($customer)->postJson('/api/customer/requests', [
            'providerId' => $this->providerId, 'category' => 'electrical', 'serviceLocationId' => $locationId,
            'description' => 'Outlet in the kitchen sparks when used.', 'preferredAt' => now()->addDay()->toIso8601String(),
        ])->assertCreated();
    }

    public function test_the_public_profile_names_the_whole_province(): void
    {
        $this->addAllOfNegrosOriental()->assertOk();
        $this->actingAs($this->providerUser)->patchJson('/api/provider/accepting', ['accepting' => true])->assertOk();

        $this->actingAs(User::factory()->create())->getJson("/api/providers/{$this->providerId}")->assertOk()
            ->assertJsonPath('data.areas', ['All of Negros Oriental']);
    }

    public function test_a_region_without_provinces_is_covered_whole(): void
    {
        $this->actingAs($this->providerUser)->postJson('/api/provider/areas', ['region' => 'NCR', 'province' => '', 'allCities' => true])->assertOk()
            ->assertJsonPath('areas.0.allCities', true)->assertJsonPath('areas.0.region', 'NCR');
        $this->actingAs($this->providerUser)->patchJson('/api/provider/accepting', ['accepting' => true])->assertOk();

        $this->assertSame([(string) $this->providerId], array_column($this->search(self::MANILA), 'id'));
        $this->assertSame([], $this->search(self::TANJAY));
    }

    public function test_the_admin_provider_page_and_the_data_export_show_the_area(): void
    {
        $this->addAllOfNegrosOriental()->assertOk();

        $this->actingAs($this->admin())->getJson("/api/admin/providers/{$this->providerId}")->assertOk()
            ->assertJsonFragment(['city' => 'All of Negros Oriental']);
        $this->actingAs($this->providerUser)->getJson('/api/account/export')->assertOk()
            ->assertJsonFragment(['city_municipality' => 'All of Negros Oriental']);
    }
}
