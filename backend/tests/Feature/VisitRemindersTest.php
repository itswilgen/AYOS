<?php

namespace Tests\Feature;

use App\Events\AccountUpdated;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * The provider is reminded at 7 AM (Manila) on the day of a visit, and once the next morning at 7 AM if the
 * job is still open. Each reminder is sent once per visit time, however often the check runs.
 */
class VisitRemindersTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $providerUser;

    private int $jobId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo($this->manila('2026-12-03 10:00')->utc()); // the server runs on UTC
        $this->seedMarketplaceReferenceData();
        $this->providerUser = User::factory()->create();
        $providerId = $this->approvedProvider($this->providerUser);
        $customer = User::factory()->create(['name' => 'Lea Santos']);
        $locationId = (int) $this->actingAs($customer)->postJson('/api/me/service-locations', [
            'label' => 'Home', 'region_code' => '0700000000', 'province_code' => '0704600000',
            'city_municipality_code' => '0704622000', 'barangay_code' => '0704622009', 'address_line' => '26 Jesus Street', 'is_default' => true,
        ])->assertCreated()->json('data.id');
        $requestId = (int) $this->actingAs($customer)->postJson('/api/customer/requests', [
            'providerId' => $providerId, 'category' => 'electrical', 'serviceLocationId' => $locationId,
            'description' => 'Outlet in the kitchen sparks when used.', 'preferredAt' => now()->addDay()->toIso8601String(),
        ])->assertCreated()->json('id');
        $this->jobId = (int) $this->actingAs($this->providerUser)->postJson("/api/provider/requests/{$requestId}/accept")->assertOk()->json('jobs.0.id');
        $this->actingAs($this->providerUser)->postJson("/api/provider/jobs/{$this->jobId}/schedule", ['scheduledAt' => $this->manila('2026-12-05 14:00')->toISOString()])->assertOk();
        // The app sends UTC; PostgreSQL stores it as a plain UTC timestamp, which SQLite (tests) doesn't do by itself.
        DB::table('provider_jobs')->update(['scheduled_at' => $this->manila('2026-12-05 14:00')->utc()]);
        DB::table('provider_notifications')->delete();
    }

    private function manila(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Asia/Manila');
    }

    /** @return list<string> the titles of every reminder so far, oldest first */
    private function remindersAt(string $manilaTime): array
    {
        $this->travelTo($this->manila($manilaTime)->utc());
        $this->artisan('ayos:visit-reminders')->assertSuccessful();

        return DB::table('provider_notifications')->orderBy('id')->pluck('title')->all();
    }

    public function test_it_reminds_at_7_am_on_the_day_and_follows_up_the_next_morning(): void
    {
        $this->assertSame([], $this->remindersAt('2026-12-04 12:00'), 'The day before is too early.');
        $this->assertSame([], $this->remindersAt('2026-12-05 06:59'), 'Not before 7 AM.');
        $this->assertSame(['Visit today'], $this->remindersAt('2026-12-05 07:00'));
        $this->assertSame(['Visit today'], $this->remindersAt('2026-12-05 07:05'), 'Only once.');
        $this->assertSame(['Visit today'], $this->remindersAt('2026-12-05 18:00'), 'The visit time passing is not yet the next morning.');
        $this->assertSame(['Visit today'], $this->remindersAt('2026-12-06 06:59'));
        $this->assertSame(['Visit today', 'Follow up on yesterday’s job'], $this->remindersAt('2026-12-06 07:00'));
        $this->assertSame(['Visit today', 'Follow up on yesterday’s job'], $this->remindersAt('2026-12-07 07:00'), 'One follow-up, not one every day.');

        $this->actingAs($this->providerUser)->getJson('/api/provider/workspace')->assertOk()
            ->assertJsonPath('notifications.0.detail', 'Electrical for Lea was set for Sat, Dec 5 at 2:00 PM. Update the job status.')
            ->assertJsonPath('notifications.0.href', "/provider/jobs/{$this->jobId}")->assertJsonPath('notifications.0.category', 'request')
            ->assertJsonPath('notifications.1.detail', 'Electrical for Lea, today at 2:00 PM.');
    }

    #[TestWith(['provider_finished'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function test_a_job_that_is_done_or_cancelled_gets_no_follow_up(string $status): void
    {
        $this->remindersAt('2026-12-05 07:00');
        DB::table('provider_jobs')->where('id', $this->jobId)->update(['status' => $status]);

        $this->assertSame(['Visit today'], $this->remindersAt('2026-12-06 07:00'));
    }

    public function test_a_job_still_in_progress_gets_the_follow_up(): void
    {
        $this->remindersAt('2026-12-05 07:00');
        DB::table('provider_jobs')->where('id', $this->jobId)->update(['status' => 'in_progress']);

        $this->assertSame(['Visit today', 'Follow up on yesterday’s job'], $this->remindersAt('2026-12-06 07:00'));
    }

    public function test_a_moved_visit_is_reminded_again_on_its_new_day(): void
    {
        $this->remindersAt('2026-12-05 07:00');
        DB::table('provider_jobs')->where('id', $this->jobId)->update(['scheduled_at' => $this->manila('2026-12-08 09:00')->utc()]);

        $this->assertSame(['Visit today'], $this->remindersAt('2026-12-06 07:00'), 'The old day no longer counts.');
        $this->assertSame(['Visit today', 'Visit today'], $this->remindersAt('2026-12-08 07:00'));
    }

    public function test_the_manila_day_counts_not_the_utc_day(): void
    {
        // 7:30 AM in Manila is still the day before in UTC.
        DB::table('provider_jobs')->where('id', $this->jobId)->update(['scheduled_at' => $this->manila('2026-12-05 07:30')->utc()]);

        $this->assertSame([], $this->remindersAt('2026-12-04 07:00'));
        $this->assertSame(['Visit today'], $this->remindersAt('2026-12-05 07:00'));
    }

    public function test_after_server_downtime_it_never_announces_a_visit_whose_time_has_passed(): void
    {
        $this->assertSame([], $this->remindersAt('2026-12-05 15:00'));
        $this->assertSame(['Follow up on your job'], $this->remindersAt('2026-12-08 07:00'), 'An older open job is followed up once, without saying "yesterday".');
    }

    public function test_the_reminder_is_signalled_live_to_the_provider(): void
    {
        Event::fake([AccountUpdated::class]);
        $this->remindersAt('2026-12-05 07:00');

        Event::assertDispatched(AccountUpdated::class, fn (AccountUpdated $event): bool => $event->userIds === [$this->providerUser->id] && $event->kind === 'notifications');
    }

    public function test_the_check_is_on_the_schedule(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command);

        $this->assertTrue($commands->contains(fn (string $command) => str_contains($command, 'ayos:visit-reminders')));
    }
}
