<?php

namespace Tests\Feature;

use App\Events\AccountUpdated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The admin menu's number of covers waiting for review, and the live signal that keeps it fresh. */
class PendingCoversTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $providerUser;

    private int $serviceId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seedMarketplaceReferenceData();
        $this->providerUser = User::factory()->create();
        $providerId = $this->approvedProvider($this->providerUser);
        $this->serviceId = (int) DB::table('provider_services')->where('provider_profile_id', $providerId)->value('id');
    }

    private function uploadCover(): void
    {
        $this->actingAs($this->providerUser)->postJson("/api/provider/services/{$this->serviceId}/cover", [
            'cover' => UploadedFile::fake()->image('cover.jpg', 1200, 700), 'fit' => 'cover', 'focusX' => 50, 'focusY' => 50,
        ])->assertOk();
    }

    private function assertWaiting(int $count): void
    {
        $this->actingAs($this->admin())->getJson('/api/admin/pending-covers')->assertOk()->assertExactJson(['data' => ['count' => $count]]);
    }

    public function test_the_number_goes_up_when_a_cover_is_sent_and_down_when_it_is_decided(): void
    {
        $this->assertWaiting(0); // a service without a cover needs no review
        $this->uploadCover();
        $this->assertWaiting(1);

        $this->actingAs($this->admin())->postJson("/api/admin/listings/service/{$this->serviceId}/cover-review", ['decision' => 'approved'])->assertOk();
        $this->assertWaiting(0);
    }

    public function test_removing_a_waiting_cover_takes_it_off_the_number(): void
    {
        $this->uploadCover();
        $this->actingAs($this->providerUser)->deleteJson("/api/provider/services/{$this->serviceId}/cover")->assertOk();
        $this->assertWaiting(0);
    }

    public function test_every_change_signals_only_the_admins_who_review_listings(): void
    {
        $reviewer = $this->admin('moderator');
        $support = $this->admin('support'); // can't moderate listings
        Event::fake([AccountUpdated::class]);

        $this->uploadCover();

        Event::assertDispatched(AccountUpdated::class, fn (AccountUpdated $event): bool => $event->kind === 'covers'
            && in_array($reviewer->id, $event->userIds, true)
            && ! in_array($support->id, $event->userIds, true)
            && ! in_array($this->providerUser->id, $event->userIds, true));
    }

    public function test_only_admins_who_review_listings_can_read_the_number(): void
    {
        $this->actingAs($this->providerUser)->getJson('/api/admin/pending-covers')->assertForbidden();
        $this->actingAs($this->admin('support'))->getJson('/api/admin/pending-covers')->assertForbidden();
    }
}
