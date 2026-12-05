<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Routes;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * Who may reach what: closed unless opened, and other people's things look like they don't exist.
 */
class AccessGateTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    /** API addresses that are open on purpose. A new route must be signed-in only, or be added here with a reason. */
    private const PUBLIC_API = [
        'api/platform-state', 'api/platform-notices', 'api/webhooks/paymongo', 'api/service-categories', 'api/featured-services',
        'api/providers', 'api/providers/{providerId}', 'api/providers/{providerId}/reviews',
        'api/locations/regions', 'api/locations/regions/{regionCode}/provinces', 'api/locations/regions/{regionCode}/cities-municipalities',
        'api/locations/provinces/{provinceCode}/cities-municipalities', 'api/locations/cities-municipalities/{cityMunicipalityCode}/barangays',
    ];

    /** Any administrator may use these, whatever their role: the check the console opens with, and their own password. */
    /** Any admin. The alerts answer only the sections the admin's role may open, and "seen" checks that permission itself (AdminAlertsTest). */
    private const ANY_ADMIN = ['api/admin/access-check', 'api/admin/account/password', 'api/admin/alerts', 'api/admin/alerts/{section}/seen'];

    public function test_every_api_route_needs_a_signed_in_person_unless_it_is_listed_as_public(): void
    {
        $open = $this->apiRoutes()->reject(fn (Route $route): bool => in_array('auth:sanctum', $route->gatherMiddleware(), true))
            ->map(fn (Route $route): string => $route->uri())->unique()->values()->all();

        $this->assertEqualsCanonicalizing(self::PUBLIC_API, $open);
    }

    public function test_every_admin_route_needs_an_administrator_and_a_named_permission(): void
    {
        $admin = $this->apiRoutes()->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/admin'));
        $this->assertGreaterThan(30, $admin->count());

        foreach ($admin as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('admin', $middleware, $route->uri());
            $this->assertTrue(in_array($route->uri(), self::ANY_ADMIN, true)
                || collect($middleware)->contains(fn (mixed $name): bool => is_string($name) && str_starts_with($name, 'admin.permission:')), $route->uri());
        }
    }

    public function test_another_persons_address_looks_exactly_like_one_that_does_not_exist(): void
    {
        $this->seedMarketplaceReferenceData();
        $ana = User::factory()->create();
        $ben = User::factory()->create();
        $address = ['label' => 'Home', 'region_code' => '0700000000', 'province_code' => '0704600000', 'city_municipality_code' => '0704622000',
            'barangay_code' => '0704622009', 'address_line' => '1 Rizal Street'];
        $anas = $this->actingAs($ana)->postJson('/api/me/service-locations', $address)->assertSuccessful()->json('data.id');

        foreach ([$anas, 999999] as $id) {
            $this->actingAs($ben)->getJson("/api/me/service-locations/{$id}")->assertNotFound();
            $this->actingAs($ben)->putJson("/api/me/service-locations/{$id}", $address)->assertNotFound();
            $this->actingAs($ben)->postJson("/api/me/service-locations/{$id}/default")->assertNotFound();
            $this->actingAs($ben)->deleteJson("/api/me/service-locations/{$id}")->assertNotFound();
        }
        $this->assertDatabaseHas('service_locations', ['id' => $anas, 'user_id' => $ana->id]);

        $provider = $this->approvedProvider(User::factory()->create());
        foreach ([$anas, 999999] as $id) {
            $this->actingAs($ben)->postJson('/api/customer/requests', ['providerId' => $provider, 'category' => 'electrical', 'serviceLocationId' => $id,
                'description' => 'Please repair the kitchen outlet.', 'preferredAt' => now()->addDay()->toIso8601String()])->assertNotFound();
        }
    }

    public function test_only_the_people_in_a_request_can_report_it(): void
    {
        $this->seedMarketplaceReferenceData();
        $customer = User::factory()->create();
        $providerUser = User::factory()->create();
        $requestId = DB::table('service_requests')->insertGetId([
            'customer_id' => $customer->id, 'provider_profile_id' => $this->approvedProvider($providerUser),
            'service_category_id' => DB::table('service_categories')->where('slug', 'electrical')->value('id'), 'service_mode' => 'shop',
            'description' => 'Please repair the kitchen outlet.', 'notes' => '', 'preferred_at' => now()->addDay(), 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $report = ['target_type' => 'request', 'target_id' => $requestId, 'reason' => 'other'];

        $this->actingAs(User::factory()->create())->postJson('/api/reports', $report)->assertNotFound();
        $this->actingAs($customer)->postJson('/api/reports', $report)->assertCreated();
        $this->actingAs($providerUser)->postJson('/api/reports', $report)->assertCreated();
    }

    public function test_provider_emails_are_only_for_staff_who_may_see_users(): void
    {
        $this->seedMarketplaceReferenceData();
        $providerId = $this->approvedProvider(User::factory()->create(['email' => 'private-provider@example.test']));
        $this->actingAs(User::factory()->create(['email' => 'private-applicant@example.test']))
            ->postJson('/api/provider/apply', ['displayName' => 'Ana Repairs', 'bio' => 'Appliance repairs at home.', 'yearsExperience' => 3])->assertCreated();

        foreach (['/api/admin/providers', "/api/admin/providers/{$providerId}", '/api/admin/provider-applications', '/api/admin/provider-applications?q=private-applicant'] as $address) {
            $moderator = $this->actingAs($this->admin('moderator'))->getJson($address)->assertOk();
            $this->assertStringNotContainsString('@example.test', (string) $moderator->getContent(), $address);
            $administrator = $this->actingAs($this->admin('admin'))->getJson($address)->assertOk();
            $this->assertStringContainsString('@example.test', (string) $administrator->getContent(), $address);
        }
        // Searching by email would also tell who has an account, one guess at a time.
        $this->actingAs($this->admin('moderator'))->getJson('/api/admin/provider-applications?q=private-applicant')->assertJsonPath('total', 0);
    }

    public function test_other_local_ports_may_call_the_api_only_on_a_developers_computer(): void
    {
        $patterns = function (string $environment): array {
            $before = $_SERVER['APP_ENV'] ?? null;
            $_SERVER['APP_ENV'] = $environment;
            try {
                return (require config_path('cors.php'))['allowed_origins_patterns'];
            } finally {
                $_SERVER['APP_ENV'] = $before;
            }
        };

        $this->assertSame([], $patterns('production'));
        $this->assertNotSame([], $patterns('local'));
    }

    /** @return Collection<int, Route> */
    private function apiRoutes(): Collection
    {
        return collect(Routes::getRoutes()->getRoutes())->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))->values();
    }
}
