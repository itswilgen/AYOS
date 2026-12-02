<?php

namespace Tests\Feature;

use App\Events\AccountUpdated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * A provider application's result reaches the applicant in their customer bell (the provider workspace is
 * closed to them until they are approved), with the admin's note, and a rejected person can apply again.
 */
class ApplicationResultTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private function apply(User $user, string $name = 'Jun Plumbing')
    {
        return $this->actingAs($user)->postJson('/api/provider/apply', ['displayName' => $name, 'bio' => 'Leaks and pipes.', 'yearsExperience' => 4]);
    }

    private function decide(User $user, string $status, ?string $note = null)
    {
        $profileId = DB::table('provider_profiles')->where('user_id', $user->id)->value('id');

        return $this->actingAs($this->admin())->postJson("/api/admin/provider-applications/{$profileId}/decision", array_filter(['status' => $status, 'note' => $note]));
    }

    #[TestWith(['rejected', 'Provider application not approved'])]
    #[TestWith(['needs_changes', 'Provider application needs changes'])]
    #[TestWith(['approved', 'Provider application approved'])]
    public function test_the_applicant_gets_the_result_with_the_admins_note_in_their_customer_bell(string $status, string $title): void
    {
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();

        $this->decide($user, $status, 'The ID photo is blurry.')->assertOk();

        $this->actingAs($user)->getJson('/api/customer/notifications')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', $title)
            ->assertJsonPath('data.0.description', 'Note from AYOS: The ID photo is blurry.')
            ->assertJsonPath('data.0.href', '/provider')->assertJsonPath('data.0.unread', true);
    }

    public function test_an_approval_without_a_note_still_says_what_is_next(): void
    {
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $this->decide($user, 'approved')->assertOk();

        $this->actingAs($user)->getJson('/api/customer/notifications')
            ->assertJsonPath('data.0.description', 'Your provider workspace is ready to use.');
    }

    public function test_the_result_is_signalled_live_to_that_account_only_and_carries_no_text(): void
    {
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        Event::fake([AccountUpdated::class]);

        $this->decide($user, 'rejected', 'The ID photo is blurry.')->assertOk();

        Event::assertDispatched(AccountUpdated::class, fn (AccountUpdated $event): bool => $event->broadcastWith() === ['kind' => 'notifications']
            && array_map(fn ($channel) => $channel->name, $event->broadcastOn()) === ['private-user.'.$user->id]);
    }

    #[TestWith(['rejected'])]
    #[TestWith(['needs_changes'])]
    public function test_a_person_sees_the_note_and_can_apply_again_right_away(string $status): void
    {
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $this->decide($user, $status, 'The ID photo is blurry.')->assertOk();

        $this->actingAs($user)->getJson('/api/provider/workspace')->assertOk()
            ->assertJsonPath('applicationStatus', $status)->assertJsonPath('applicationNote', 'The ID photo is blurry.');

        $this->apply($user, 'Jun Reyes Plumbing')->assertCreated()->assertJsonPath('applicationStatus', 'pending')->assertJsonPath('applicationNote', null);

        $this->assertDatabaseCount('provider_profiles', 1);
        $this->assertDatabaseHas('provider_profiles', ['user_id' => $user->id, 'status' => 'pending', 'display_name' => 'Jun Reyes Plumbing', 'review_note' => null]);
        // The second application can be decided like the first one.
        $this->decide($user, 'approved')->assertOk();
    }

    #[TestWith(['pending'])]
    #[TestWith(['approved'])]
    #[TestWith(['suspended'])]
    public function test_nobody_else_can_replace_their_application(string $status): void
    {
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        DB::table('provider_profiles')->where('user_id', $user->id)->update(['status' => $status]);

        $this->apply($user, 'Someone else')->assertConflict();
        $this->assertDatabaseHas('provider_profiles', ['user_id' => $user->id, 'status' => $status, 'display_name' => 'Jun Plumbing']);
    }
}
