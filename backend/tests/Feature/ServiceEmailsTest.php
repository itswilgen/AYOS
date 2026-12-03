<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ServiceUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * Email updates across the request and job flow: who gets which email, and what the provider may see before accepting.
 */
class ServiceEmailsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const ADDRESS_LINE = '26 Jesus Street';

    public function test_each_step_emails_the_right_person(): void
    {
        $this->seedMarketplaceReferenceData();
        $providerUser = User::factory()->create(['name' => 'Juan Dela Cruz']);
        $providerId = $this->approvedProvider($providerUser);
        $customer = User::factory()->create(['name' => 'Ana Santos']);
        Notification::fake();

        $requestId = $this->sendRequest($customer, $providerId);
        Notification::assertSentTo($providerUser, ServiceUpdate::class, function (ServiceUpdate $mail) use ($requestId): bool {
            $text = $this->text($mail);

            return $mail->subject === 'New request: Electrical'
                && str_contains($text, 'Barangay IX, Tanjay City')
                && ! str_contains($text, self::ADDRESS_LINE)
                && $mail->path === '/provider/requests/'.$requestId;
        });
        $this->assertEmailed($customer, 'We sent your request for Electrical', 'Juan Electrical Works');

        $jobId = (int) $this->actingAs($providerUser)->postJson("/api/provider/requests/{$requestId}/accept")->assertOk()->json('jobs.0.id');
        Notification::assertSentTo($customer, ServiceUpdate::class, fn (ServiceUpdate $mail): bool => $mail->subject === 'Juan Electrical Works accepted your request');

        $this->actingAs($providerUser)->postJson("/api/provider/jobs/{$jobId}/schedule", ['scheduledAt' => now()->addDays(2)->toIso8601String()])->assertOk();
        Notification::assertSentTo($customer, ServiceUpdate::class, fn (ServiceUpdate $mail): bool => $mail->subject === 'Visit scheduled: Electrical'
            && isset($mail->details['Visit']));

        $this->actingAs($providerUser)->postJson("/api/provider/jobs/{$jobId}/start")->assertOk();
        $this->actingAs($providerUser)->postJson("/api/provider/jobs/{$jobId}/finish")->assertOk();
        Notification::assertSentTo($customer, ServiceUpdate::class, fn (ServiceUpdate $mail): bool => $mail->subject === 'Please confirm the finished work');

        $this->actingAs($customer)->postJson("/api/customer/jobs/{$jobId}/confirm")->assertOk();
        $this->assertEmailed($providerUser, 'Ana confirmed your work', 'Electrical');
        $this->actingAs($customer)->postJson("/api/customer/jobs/{$jobId}/review", ['rating' => 4, 'comment' => 'Neat work.'])->assertCreated();
        $this->assertEmailed($providerUser, 'You have a new review', '4 out of 5');

        // Sent, accepted, scheduled and finished: "started" stays in-app only.
        Notification::assertSentToTimes($customer, ServiceUpdate::class, 4);
        // New request, confirmed and reviewed.
        Notification::assertSentToTimes($providerUser, ServiceUpdate::class, 3);
    }

    public function test_a_declined_request_tells_the_customer_to_try_another_provider(): void
    {
        $this->seedMarketplaceReferenceData();
        $providerUser = User::factory()->create();
        $providerId = $this->approvedProvider($providerUser);
        $customer = User::factory()->create();
        Notification::fake();

        $requestId = $this->sendRequest($customer, $providerId);
        $this->actingAs($providerUser)->postJson("/api/provider/requests/{$requestId}/decline")->assertOk();

        Notification::assertSentTo($customer, ServiceUpdate::class, fn (ServiceUpdate $mail): bool => $mail->subject === 'Your request for Electrical was declined'
            && $mail->path === '/home#services');
    }

    public function test_the_provider_hears_when_the_customer_cancels(): void
    {
        [$customer, $providerUser, , $jobId] = $this->scheduledJob();

        $this->actingAs($customer)->postJson("/api/customer/jobs/{$jobId}/cancel")->assertOk();

        $this->assertEmailed($providerUser, 'Booking cancelled: Electrical', 'Ana cancelled');
        Notification::assertNotSentTo($customer, ServiceUpdate::class);
    }

    #[TestWith(['customer', 'accept'])]
    #[TestWith(['customer', 'decline'])]
    #[TestWith(['customer', 'withdraw'])]
    #[TestWith(['provider', 'accept'])]
    #[TestWith(['provider', 'decline'])]
    #[TestWith(['provider', 'withdraw'])]
    public function test_a_visit_time_change_emails_the_other_person(string $asker, string $answer): void
    {
        [$customer, $providerUser, , $jobId] = $this->scheduledJob();
        $people = ['customer' => $customer, 'provider' => $providerUser];
        $other = $asker === 'customer' ? 'provider' : 'customer';

        $this->actingAs($people[$asker])->postJson("/api/{$asker}/jobs/{$jobId}/reschedule", ['proposedAt' => now()->addDays(4)->toIso8601String()])->assertCreated();
        $this->assertEmailed($people[$other], 'New visit time requested: Electrical');
        Notification::assertNotSentTo($people[$asker], ServiceUpdate::class);

        $answeredBy = $answer === 'withdraw' ? $asker : $other;
        $this->actingAs($people[$answeredBy])->postJson("/api/{$answeredBy}/jobs/{$jobId}/reschedule/{$answer}")->assertOk();

        $told = $people[$answeredBy === 'customer' ? 'provider' : 'customer'];
        if ($answer === 'accept') {
            $this->assertEmailed($customer, 'Visit scheduled: Electrical');
            $asker === 'provider'
                ? $this->assertEmailed($providerUser, 'New visit time agreed: Electrical')
                : Notification::assertSentToTimes($providerUser, ServiceUpdate::class, 1); // only the question; the provider agreed it
            Notification::assertSentToTimes($customer, ServiceUpdate::class, $asker === 'provider' ? 2 : 1);
        } else {
            $this->assertEmailed($told, ['decline' => 'New visit time declined: Electrical', 'withdraw' => 'Time change withdrawn: Electrical'][$answer]);
        }
    }

    #[TestWith(['approved', 'You are approved as an AYOS provider'])]
    #[TestWith(['needs_changes', 'Your provider application needs changes'])]
    #[TestWith(['rejected', 'Your provider application was not approved'])]
    public function test_the_applicant_hears_the_decision_with_the_admins_note(string $status, string $subject): void
    {
        $this->seedMarketplaceReferenceData();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/provider/apply', ['displayName' => 'Jun Plumbing', 'bio' => 'Leaks and pipes.', 'yearsExperience' => 4])->assertCreated();
        $profileId = DB::table('provider_profiles')->where('user_id', $user->id)->value('id');
        $admin = $this->admin();
        Notification::fake();

        $this->actingAs($admin)->postJson("/api/admin/provider-applications/{$profileId}/decision", ['status' => $status, 'note' => 'The ID photo is blurry.'])->assertOk();

        $this->assertEmailed($user, $subject, 'The ID photo is blurry.');
    }

    public function test_a_dispute_emails_the_other_person_and_its_result_emails_both(): void
    {
        [$customer, $providerUser, , $jobId] = $this->scheduledJob();

        $disputeId = (int) $this->actingAs($customer)->postJson("/api/customer/jobs/{$jobId}/disputes", ['reason' => 'quality', 'description' => 'The outlet still sparks after the repair.'])
            ->assertCreated()->json('id');
        $this->assertEmailed($providerUser, 'A concern was reported: Electrical');
        Notification::assertNotSentTo($customer, ServiceUpdate::class);

        $this->actingAs($this->admin())->postJson("/api/admin/disputes/{$disputeId}/resolve", ['status' => 'resolved', 'resolution_note' => 'Private admin note.'])->assertOk();
        foreach ([$customer, $providerUser] as $person) {
            $this->assertEmailed($person, 'AYOS reviewed the concern: Electrical');
            Notification::assertSentTo($person, ServiceUpdate::class, fn (ServiceUpdate $mail): bool => ! str_contains($this->text($mail), 'Private admin note'));
        }
    }

    public function test_the_provider_hears_when_lifetime_access_is_active(): void
    {
        $this->seedMarketplaceReferenceData();
        $providerUser = User::factory()->create();
        $providerId = $this->approvedProvider($providerUser);
        $admin = $this->admin();
        Notification::fake();

        $this->actingAs($admin)->postJson("/api/admin/providers/{$providerId}/activate", ['reason' => 'First provider.'])->assertOk();

        $this->assertEmailed($providerUser, 'Your lifetime access is active');
    }

    public function test_a_mail_failure_never_fails_the_request(): void
    {
        $this->seedMarketplaceReferenceData();
        $providerId = $this->approvedProvider(User::factory()->create());
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->assertGreaterThan(0, $this->sendRequest(User::factory()->create(), $providerId));
    }

    public function test_the_email_links_back_to_the_frontend(): void
    {
        config(['app.frontend_url' => 'https://ayos.example/']);
        $mail = new ServiceUpdate('Subject', ['A line.'], 'Open My requests', '/my-requests');
        $message = $mail->toMail(new User(['name' => 'Ana Santos']));

        $this->assertSame('Hi Ana,', $message->greeting);
        $this->assertSame('https://ayos.example/my-requests', $message->actionUrl);
    }

    /** @return array{User, User, int, int} the customer, the provider's user, the provider and the job; emails are faked from here on */
    private function scheduledJob(): array
    {
        $this->seedMarketplaceReferenceData();
        $providerUser = User::factory()->create(['name' => 'Juan Dela Cruz']);
        $providerId = $this->approvedProvider($providerUser);
        $customer = User::factory()->create(['name' => 'Ana Santos']);
        $requestId = $this->sendRequest($customer, $providerId);
        $jobId = (int) $this->actingAs($providerUser)->postJson("/api/provider/requests/{$requestId}/accept")->assertOk()->json('jobs.0.id');
        $this->actingAs($providerUser)->postJson("/api/provider/jobs/{$jobId}/schedule", ['scheduledAt' => now()->addDays(2)->toIso8601String()])->assertOk();
        Notification::fake();

        return [$customer, $providerUser, $providerId, $jobId];
    }

    private function assertEmailed(User $user, string $subject, string $contains = ''): void
    {
        Notification::assertSentTo($user, ServiceUpdate::class, fn (ServiceUpdate $mail): bool => $mail->subject === $subject && str_contains($this->text($mail), $contains));
    }

    private function text(ServiceUpdate $mail): string
    {
        return implode(' ', [...$mail->lines, ...array_values($mail->details)]);
    }

    private function sendRequest(User $customer, int $providerId): int
    {
        $locationId = (int) $this->actingAs($customer)->postJson('/api/me/service-locations', [
            'label' => 'Home', 'region_code' => '0700000000', 'province_code' => '0704600000',
            'city_municipality_code' => '0704622000', 'barangay_code' => '0704622009',
            'address_line' => self::ADDRESS_LINE, 'is_default' => true,
        ])->assertCreated()->json('data.id');

        return (int) $this->actingAs($customer)->postJson('/api/customer/requests', [
            'providerId' => $providerId, 'category' => 'electrical', 'serviceLocationId' => $locationId,
            'description' => 'Outlet in the kitchen sparks when used.', 'preferredAt' => now()->addDay()->toIso8601String(),
        ])->assertCreated()->json('id');
    }
}
