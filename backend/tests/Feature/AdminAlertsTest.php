<?php

namespace Tests\Feature;

use App\Events\AccountUpdated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * The admin menu's live alerts. Work waiting (applications, covers, reports, disputes, payments) counts until it
 * is handled; new records (users, requests, reviews, audit logs, admin security) count until the admin opens
 * that section. Each admin sees only the sections their role may open.
 */
class AdminAlertsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const ALL_SECTIONS = ['applications', 'audit', 'disputes', 'listings', 'payments', 'reports', 'requests', 'reviews', 'security', 'users'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMarketplaceReferenceData();
    }

    /** @return array<string, int> */
    private function alerts(User $admin): array
    {
        return $this->actingAs($admin)->getJson('/api/admin/alerts')->assertOk()->json('data');
    }

    public function test_each_admin_gets_only_the_sections_they_may_open(): void
    {
        $sections = array_keys($this->alerts($this->admin()));
        sort($sections);
        $this->assertSame(self::ALL_SECTIONS, $sections);

        $sections = array_keys($this->alerts($this->admin('support')));
        sort($sections);
        $this->assertSame(['disputes', 'reports', 'requests', 'users'], $sections);
    }

    public function test_only_admins_can_read_the_alerts(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/admin/alerts')->assertForbidden();
    }

    public function test_work_waiting_counts_until_it_is_handled(): void
    {
        $admin = $this->admin();
        $providerUser = User::factory()->create();
        $this->actingAs($providerUser)->postJson('/api/provider/apply', ['displayName' => 'Ben Plumbing', 'bio' => 'Pipes and fixtures.', 'yearsExperience' => 3])->assertCreated();
        $profileId = (int) DB::table('provider_profiles')->where('user_id', $providerUser->id)->value('id');
        $this->actingAs(User::factory()->create())->postJson('/api/reports', ['target_type' => 'provider', 'target_id' => $profileId, 'reason' => 'spam'])->assertCreated();
        DB::table('activation_payments')->insert(['provider_profile_id' => $profileId, 'amount' => 499, 'reference' => 'TEST-1', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $alerts = $this->alerts($admin);
        $this->assertSame([1, 1, 1], [$alerts['applications'], $alerts['reports'], $alerts['payments']]);

        // Opening a section does not clear work that still waits.
        $this->actingAs($admin)->getJson('/api/admin/provider-applications')->assertOk();
        $this->assertSame(1, $this->alerts($admin)['applications']);

        $this->actingAs($admin)->postJson("/api/admin/provider-applications/{$profileId}/decision", ['status' => 'approved'])->assertOk();
        DB::table('content_reports')->update(['status' => 'resolved']);
        DB::table('activation_payments')->update(['status' => 'confirmed']);
        $alerts = $this->alerts($admin);
        $this->assertSame([0, 0, 0], [$alerts['applications'], $alerts['reports'], $alerts['payments']]);
    }

    public function test_new_records_count_until_the_admin_opens_that_section(): void
    {
        $admin = $this->admin();
        $this->assertSame(0, $this->alerts($admin)['users']); // the first look sets the starting point
        $this->travel(1)->minutes();
        User::factory()->count(2)->create();

        $this->assertSame(2, $this->alerts($admin)['users']);

        $this->actingAs($admin)->postJson('/api/admin/alerts/users/seen')->assertNoContent();
        $this->assertSame(0, $this->alerts($admin)['users']);
        // Each admin has their own starting point.
        $this->assertSame(0, $this->alerts($this->admin())['users']);
    }

    public function test_the_admins_own_actions_are_not_new_to_them(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $this->alerts($admin);
        $this->travel(1)->minutes();
        DB::table('security_audits')->insert([
            ['user_id' => $admin->id, 'event_type' => 'ADMIN_ACCOUNT_CREATED', 'created_at' => now()],
            ['user_id' => $otherAdmin->id, 'event_type' => 'ADMIN_ACCOUNT_CREATED', 'created_at' => now()],
            ['user_id' => null, 'event_type' => 'LOGIN_FAILED', 'created_at' => now()],
        ]);

        $alerts = $this->alerts($admin);
        $this->assertSame(2, $alerts['audit']);    // the other admin's action and the failed sign-in
        $this->assertSame(1, $alerts['security']); // admin events only, as on the Admin security page
    }

    public function test_only_sections_with_new_records_can_be_marked_as_seen(): void
    {
        $this->actingAs($this->admin())->postJson('/api/admin/alerts/disputes/seen')->assertNotFound();
        $this->actingAs($this->admin())->postJson('/api/admin/alerts/nothing/seen')->assertNotFound();
        $this->actingAs($this->admin('support'))->postJson('/api/admin/alerts/audit/seen')->assertForbidden();
    }

    public function test_new_records_signal_every_active_admin_live(): void
    {
        $admin = $this->admin('support');
        $customer = User::factory()->create();
        Event::fake([AccountUpdated::class]);

        User::factory()->create();

        Event::assertDispatched(AccountUpdated::class, fn (AccountUpdated $event): bool => $event->kind === 'admin'
            && in_array($admin->id, $event->userIds, true) && ! in_array($customer->id, $event->userIds, true));
    }

    public function test_a_new_report_signals_the_admins_live(): void
    {
        $admin = $this->admin();
        $providerId = $this->approvedProvider(User::factory()->create());
        Event::fake([AccountUpdated::class]);

        $this->actingAs(User::factory()->create())->postJson('/api/reports', ['target_type' => 'provider', 'target_id' => $providerId, 'reason' => 'spam'])->assertCreated();

        Event::assertDispatched(AccountUpdated::class, fn (AccountUpdated $event): bool => $event->kind === 'admin' && in_array($admin->id, $event->userIds, true));
    }
}
