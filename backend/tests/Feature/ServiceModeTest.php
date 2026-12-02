<?php

namespace Tests\Feature;

use App\Models\ServiceLocation;
use App\Models\User;
use App\Notifications\ServiceUpdate;
use App\Services\AccountDeletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * Each service is done at the client's home, at the provider's shop, or both. The shop's exact address is
 * private until a request is accepted, and a shop visit never involves the client's home address.
 */
class ServiceModeTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const EXACT = '26 Jesus Street';

    private User $providerUser;

    private int $providerId;

    private int $serviceId;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMarketplaceReferenceData();
        $this->providerUser = User::factory()->create();
        $this->providerId = $this->approvedProvider($this->providerUser);
        $this->serviceId = (int) DB::table('provider_services')->where('provider_profile_id', $this->providerId)->value('id');
        $this->customer = User::factory()->create();
    }

    private function saveShop(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->providerUser)->putJson('/api/provider/shop', [
            'region' => 'Region VII', 'province' => 'Negros Oriental', 'city' => 'Tanjay City', 'barangay' => 'Barangay IX', 'addressLine' => self::EXACT, ...$overrides,
        ]);
    }

    private function saveModes(bool $home, bool $shop): TestResponse
    {
        return $this->actingAs($this->providerUser)->putJson("/api/provider/services/{$this->serviceId}", [
            'category' => 'Electrical', 'description' => 'Wiring', 'homeService' => $home, 'shopVisit' => $shop,
        ]);
    }

    private function homeAddress(): int
    {
        return (int) $this->actingAs($this->customer)->postJson('/api/me/service-locations', [
            'label' => 'Home', 'region_code' => '0700000000', 'province_code' => '0704600000', 'city_municipality_code' => '0704622000',
            'barangay_code' => '0704622009', 'address_line' => 'Purok 3', 'is_default' => true,
        ])->assertCreated()->json('data.id');
    }

    private function sendRequest(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->customer)->postJson('/api/customer/requests', [
            'providerId' => $this->providerId, 'category' => 'electrical', 'description' => 'My rice cooker does not turn on.',
            'preferredAt' => now()->addDay()->toISOString(), ...$overrides,
        ]);
    }

    private function shopRequest(): int
    {
        $this->saveShop()->assertOk();
        $this->saveModes(false, true)->assertOk();

        return (int) $this->sendRequest(['serviceMode' => 'shop'])->assertCreated()->json('id');
    }

    public function test_existing_and_new_services_are_home_service_until_the_provider_changes_them(): void
    {
        $this->actingAs($this->providerUser)->getJson('/api/provider/workspace')
            ->assertJsonPath('services.0.homeService', true)->assertJsonPath('services.0.shopVisit', false)->assertJsonPath('profile.shop', null);

        // A request without a mode (an older open page) is still a home service request.
        $id = $this->sendRequest(['serviceLocationId' => $this->homeAddress()])->assertCreated()->json('id');
        $this->assertDatabaseHas('service_requests', ['id' => $id, 'service_mode' => 'home']);
    }

    public function test_a_service_needs_at_least_one_option_and_a_shop_visit_needs_a_shop_address(): void
    {
        $this->saveModes(false, false)->assertUnprocessable()->assertJsonValidationErrors('homeService');
        $this->saveModes(true, true)->assertUnprocessable()->assertJsonValidationErrors('shopVisit');

        $this->saveShop()->assertOk()->assertJsonPath('profile.shop.addressLine', self::EXACT)->assertJsonPath('profile.shop.barangay', 'Barangay IX');
        $this->saveModes(true, true)->assertOk()->assertJsonPath('services.0.shopVisit', true);

        // Editing only the text later keeps the options.
        $this->putJson("/api/provider/services/{$this->serviceId}", ['category' => 'Electrical', 'description' => 'New text'])->assertOk()
            ->assertJsonPath('services.0.homeService', true)->assertJsonPath('services.0.shopVisit', true);
    }

    public function test_a_shop_address_must_be_complete_and_is_stored_encrypted(): void
    {
        $this->saveShop(['barangay' => ''])->assertUnprocessable();
        $this->saveShop(['barangay' => 'Nowhere'])->assertUnprocessable();
        $this->saveShop(['addressLine' => ''])->assertUnprocessable();

        $this->saveShop()->assertOk();
        $this->assertStringNotContainsString('Jesus', (string) DB::table('provider_profiles')->where('id', $this->providerId)->value('shop_address_line'));
    }

    public function test_everyone_sees_the_options_and_the_shops_area_but_never_the_exact_address(): void
    {
        $this->saveShop()->assertOk();
        $this->saveModes(true, true)->assertOk();

        $search = $this->getJson('/api/providers?category=electrical')->assertOk()
            ->assertJsonPath('data.0.serviceModes.Electrical', ['home' => true, 'shop' => true])->assertJsonPath('data.0.shopArea', 'Barangay IX, Tanjay City');
        $profile = $this->getJson("/api/providers/{$this->providerId}")->assertOk()
            ->assertJsonPath('data.services.0.homeService', true)->assertJsonPath('data.services.0.shopVisit', true)->assertJsonPath('data.shopArea', 'Barangay IX, Tanjay City');

        $this->assertStringNotContainsString(self::EXACT, $search->getContent().$profile->getContent());

        // No shop visits offered any more: the area is nobody's business either.
        $this->saveModes(true, false)->assertOk();
        $this->getJson('/api/providers?category=electrical')->assertJsonPath('data.0.shopArea', null);
        $this->getJson("/api/providers/{$this->providerId}")->assertJsonPath('data.shopArea', null);
    }

    public function test_a_request_must_use_an_option_the_service_offers(): void
    {
        $home = $this->homeAddress();
        $this->sendRequest(['serviceMode' => 'shop'])->assertUnprocessable();
        $this->saveShop()->assertOk();
        $this->saveModes(false, true)->assertOk();
        $this->sendRequest(['serviceMode' => 'home', 'serviceLocationId' => $home])->assertUnprocessable();
        $this->sendRequest(['serviceMode' => 'somewhere'])->assertUnprocessable();
        $this->assertDatabaseCount('service_requests', 0);
    }

    public function test_home_service_still_needs_an_address_inside_the_providers_area(): void
    {
        $this->sendRequest(['serviceMode' => 'home'])->assertUnprocessable()->assertJsonValidationErrors('serviceLocationId');
        DB::table('provider_service_areas')->update(['city_municipality_code' => '0704610000']);
        $this->sendRequest(['serviceMode' => 'home', 'serviceLocationId' => $this->homeAddress()])->assertUnprocessable();
    }

    public function test_a_shop_visit_keeps_the_clients_address_out_even_if_the_page_sends_it(): void
    {
        $home = $this->homeAddress();
        $this->saveShop()->assertOk();
        $this->saveModes(true, true)->assertOk();

        $id = (int) $this->sendRequest(['serviceMode' => 'shop', 'serviceLocationId' => $home])->assertCreated()->json('id');

        $this->assertDatabaseHas('service_requests', ['id' => $id, 'service_mode' => 'shop', 'service_location_id' => null]);
    }

    public function test_the_exact_shop_address_appears_for_that_client_only_after_the_provider_accepts(): void
    {
        $id = $this->shopRequest();
        $before = $this->actingAs($this->customer)->getJson('/api/customer/requests')->assertOk()
            ->assertJsonPath('data.0.service_mode', 'shop')->assertJsonPath('data.0.shop_area', 'Barangay IX, Tanjay City')->assertJsonPath('data.0.shop_address', null);
        $this->assertStringNotContainsString(self::EXACT, $before->getContent());

        // The provider sees a shop visit, with no client address anywhere.
        $this->actingAs($this->providerUser)->getJson('/api/provider/workspace')->assertJsonPath('requests.0.serviceMode', 'shop')
            ->assertJsonPath('requests.0.approximateLocation', 'At your shop')->assertJsonPath('notifications.0.detail', 'A customer wants to visit your shop for Electrical.');
        $jobId = $this->postJson("/api/provider/requests/{$id}/accept")->assertOk()->assertJsonPath('jobs.0.serviceMode', 'shop')
            ->assertJsonPath('jobs.0.approximateLocation', 'At your shop')->assertJsonPath('jobs.0.address', self::EXACT.', Barangay IX, Tanjay City, Negros Oriental')->json('jobs.0.id');

        $this->actingAs($this->customer)->getJson('/api/customer/requests')->assertJsonPath('data.0.shop_address', self::EXACT.', Barangay IX, Tanjay City, Negros Oriental');
        $this->postJson("/api/customer/jobs/{$jobId}/cancel")->assertOk();
        $this->getJson('/api/customer/requests')->assertJsonPath('data.0.shop_address', null);
    }

    public function test_a_declined_request_never_shows_the_exact_address(): void
    {
        $id = $this->shopRequest();
        $this->actingAs($this->providerUser)->postJson("/api/provider/requests/{$id}/decline")->assertOk();

        $this->actingAs($this->customer)->getJson('/api/customer/requests')->assertJsonPath('data.0.shop_address', null);
    }

    public function test_a_home_service_request_never_carries_the_shop_address(): void
    {
        $this->saveShop()->assertOk();
        $this->saveModes(true, true)->assertOk();
        $id = $this->sendRequest(['serviceMode' => 'home', 'serviceLocationId' => $this->homeAddress()])->assertCreated()->json('id');
        $this->actingAs($this->providerUser)->postJson("/api/provider/requests/{$id}/accept")->assertOk()->assertJsonPath('jobs.0.address', 'Purok 3, Barangay IX, Tanjay City, Negros Oriental');

        $this->actingAs($this->customer)->getJson('/api/customer/requests')->assertJsonPath('data.0.service_mode', 'home')
            ->assertJsonPath('data.0.shop_area', null)->assertJsonPath('data.0.shop_address', null);
    }

    public function test_a_shop_only_provider_is_found_and_can_receive_requests_without_a_service_area(): void
    {
        $this->saveShop()->assertOk();
        $this->saveModes(false, true)->assertOk();
        DB::table('provider_service_areas')->delete();
        DB::table('provider_profiles')->update(['accepting_requests' => false]);

        $this->actingAs($this->providerUser)->patchJson('/api/provider/accepting', ['accepting' => true])->assertOk();
        $this->getJson('/api/providers?category=electrical&cityCode=0704622000')->assertJsonCount(1, 'data')->assertJsonPath('data.0.serviceAreaLabel', 'Tanjay City');
        $this->getJson('/api/providers?category=electrical&cityCode=0704610000')->assertJsonCount(0, 'data');

        // With home service only, the service area is needed again.
        $this->saveModes(true, false)->assertOk();
        $this->getJson('/api/providers?category=electrical')->assertJsonCount(0, 'data');
        $this->actingAs($this->providerUser)->patchJson('/api/provider/accepting', ['accepting' => true])->assertConflict();
    }

    public function test_the_email_about_a_shop_visit_is_sent_and_names_no_client_address(): void
    {
        $this->homeAddress();
        $this->saveShop()->assertOk();
        $this->saveModes(false, true)->assertOk();
        Notification::fake();

        $this->sendRequest(['serviceMode' => 'shop'])->assertCreated();

        Notification::assertSentTo($this->providerUser, ServiceUpdate::class, function (ServiceUpdate $mail): bool {
            $text = implode(' ', $mail->toMail($this->providerUser)->introLines);

            return str_contains($text, 'wants to visit your shop for Electrical') && ! str_contains($text, 'Barangay');
        });
    }

    public function test_admins_still_see_shop_requests(): void
    {
        $this->shopRequest();
        $this->actingAs($this->admin())->getJson('/api/admin/requests')->assertOk()->assertJsonPath('data.0.city', 'At the shop');
    }

    public function test_deleting_accounts_still_erases_addresses(): void
    {
        $this->homeAddress();
        $id = $this->shopRequest();
        $this->actingAs($this->providerUser)->postJson("/api/provider/requests/{$id}/decline")->assertOk();

        // The shop request has no address, which must not stop the client's own one from being removed.
        app(AccountDeletion::class)->delete($this->customer);
        $this->assertSame(0, ServiceLocation::query()->where('user_id', $this->customer->id)->count());

        app(AccountDeletion::class)->delete($this->providerUser);
        $this->assertDatabaseHas('provider_profiles', ['id' => $this->providerId, 'shop_address_line' => null, 'shop_city_code' => null, 'shop_barangay_code' => null]);
    }

    public function test_the_providers_data_download_includes_their_shop_address(): void
    {
        $this->saveShop()->assertOk();
        $this->assertStringContainsString(self::EXACT, $this->actingAs($this->providerUser)->getJson('/api/account/export')->assertOk()->getContent());
    }
}
