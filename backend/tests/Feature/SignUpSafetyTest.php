<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountAlreadyExists;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Creating an account and resetting a password: what a stranger or a bot may learn or trigger.
 */
class SignUpSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::fake(['www.google.com/recaptcha/api/siteverify' => fn ($request) => Http::response(['success' => $request['response'] === 'good-token'])]);
    }

    public function test_sign_up_answers_the_same_for_a_new_and_a_taken_email_and_signs_nobody_in(): void
    {
        $owner = User::factory()->create(['email' => 'taken@example.test', 'name' => 'Real Owner']);

        $new = $this->signUp(['email' => 'new@example.test'])->assertCreated();
        $this->assertGuest();
        $taken = $this->signUp(['email' => 'TAKEN@example.test'])->assertCreated();
        $this->assertGuest();

        $this->assertSame($new->json(), $taken->json());
        $this->assertSame('Real Owner', $owner->fresh()->name);
        $this->assertDatabaseCount('users', 2);
        Notification::assertSentTo(User::query()->where('email', 'new@example.test')->firstOrFail(), VerifyEmail::class);
        Notification::assertSentTo($owner, AccountAlreadyExists::class);
        Notification::assertNotSentTo($owner, VerifyEmail::class);
    }

    public function test_the_owner_of_a_taken_email_gets_at_most_one_notice_an_hour(): void
    {
        $owner = User::factory()->create(['email' => 'taken@example.test']);

        $this->signUp(['email' => 'taken@example.test'])->assertCreated();
        $this->signUp(['email' => 'taken@example.test'])->assertCreated();
        Notification::assertSentToTimes($owner, AccountAlreadyExists::class, 1);
    }

    public function test_the_server_checks_the_captcha_on_sign_up_and_forgot_password(): void
    {
        User::factory()->create(['email' => 'known@example.test']);

        foreach ([null, 'bad-token'] as $token) {
            $this->signUp(['captcha_token' => $token])->assertUnprocessable()->assertJsonValidationErrors('captcha');
            $this->postJson('/forgot-password', ['email' => 'known@example.test', 'captcha_token' => $token])
                ->assertUnprocessable()->assertJsonValidationErrors('captcha');
        }
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }

    public function test_a_bot_that_fills_the_hidden_field_gets_the_usual_answer_but_no_account(): void
    {
        $this->signUp(['extra_details' => 'https://spam.example'])->assertCreated()->assertJsonStructure(['message']);

        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public function test_throwaway_email_addresses_cannot_sign_up(): void
    {
        $this->signUp(['email' => 'someone@mailinator.com'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->signUp(['email' => 'someone@inbox.mailinator.com'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_password_from_a_known_leak_is_refused_wherever_a_password_is_chosen(): void
    {
        $this->app->extend(UncompromisedVerifier::class, fn () => new class implements UncompromisedVerifier
        {
            public function verify($data): bool
            {
                return $data['value'] !== 'leaked-passphrase-123';
            }
        });
        $leaked = ['password' => 'leaked-passphrase-123', 'password_confirmation' => 'leaked-passphrase-123'];

        $this->signUp($leaked)->assertUnprocessable()->assertJsonValidationErrors('password');
        $user = User::factory()->create(['password' => 'a-long-passphrase-for-ayos']);
        $this->actingAs($user)->putJson('/api/account/password', ['current_password' => 'a-long-passphrase-for-ayos', ...$leaked])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_a_failed_reset_says_the_same_for_an_unknown_email_and_a_wrong_token(): void
    {
        User::factory()->create(['email' => 'known@example.test']);
        $new = ['token' => 'wrong', 'password' => 'a-new-long-passphrase', 'password_confirmation' => 'a-new-long-passphrase'];

        $known = $this->postJson('/reset-password', ['email' => 'known@example.test', ...$new])->assertUnprocessable();
        $unknown = $this->postJson('/reset-password', ['email' => 'unknown@example.test', ...$new])->assertUnprocessable();
        $this->assertSame($known->json(), $unknown->json());
    }

    public function test_a_mail_problem_never_shows_in_the_forgot_password_answer(): void
    {
        Notification::swap(new ChannelManager($this->app));
        config(['mail.default' => 'unconfigured-mailer']);
        User::factory()->create(['email' => 'known@example.test']);

        $this->postJson('/forgot-password', ['email' => 'known@example.test', 'captcha_token' => 'good-token'])->assertOk();
    }

    public function test_one_address_can_try_to_sign_in_only_30_times_a_minute_even_with_different_emails(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson('/login', ['email' => "person{$attempt}@example.test", 'password' => 'guess', 'captcha_token' => 'bad-token'])->assertUnprocessable();
        }
        $this->postJson('/login', ['email' => 'another@example.test', 'password' => 'guess', 'captcha_token' => 'bad-token'])->assertTooManyRequests();
    }

    public function test_a_broken_sign_in_email_value_is_a_normal_error_not_a_crash(): void
    {
        $this->postJson('/login', ['email' => ['not', 'text'], 'password' => 'guess'])->assertUnprocessable();
    }

    public function test_verification_emails_have_a_daily_limit(): void
    {
        $user = User::factory()->unverified()->create();
        for ($sent = 0; $sent < 20; $sent++) {
            $this->actingAs($user)->postJson('/api/email/verification-notification')->assertOk();
            $this->travel(1)->minutes();
        }
        $this->actingAs($user)->postJson('/api/email/verification-notification')->assertTooManyRequests();
    }

    /** @param array<string, mixed> $changes */
    private function signUp(array $changes = []): TestResponse
    {
        return $this->postJson('/register', [
            'name' => 'Maya Santos', 'email' => 'maya@example.test', 'mobile_number' => '+63 917 123 4567',
            'password' => 'a-long-passphrase-for-ayos', 'password_confirmation' => 'a-long-passphrase-for-ayos',
            'terms_accepted' => true, 'captcha_token' => 'good-token', ...$changes,
        ]);
    }
}
