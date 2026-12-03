<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AdminPasswordChanged;
use App\Notifications\ServiceUpdate;
use App\Notifications\WelcomeToAyos;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Every email AYOS sends uses the one AYOS template, as designed HTML and as plain text.
 */
class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.frontend_url' => 'https://ayos.example/', 'mail.default' => 'array']);
    }

    /** @return array<string, array{BaseNotification}> */
    public static function emails(): array
    {
        return [
            'verify email' => [new VerifyEmail],
            'reset password' => [new ResetPassword('a-token')],
            'welcome' => [new WelcomeToAyos],
            'admin password changed' => [new AdminPasswordChanged(now(), '203.0.113.7', 'Safari on Mac')],
            'request or job update' => [new ServiceUpdate('New request: Aircon', ['A customer needs Aircon.'], 'View the request', '/provider/requests/1')],
        ];
    }

    #[DataProvider('emails')]
    public function test_every_email_uses_the_ayos_template(BaseNotification $notification): void
    {
        $email = $this->deliver($notification);
        $html = (string) $email->getHtmlBody();

        $this->assertStringContainsString('https://ayos.example/images/email/ayos-logo.png', $html);
        $this->assertStringContainsString('Hi Ana,', $html);
        $this->assertStringContainsString('mailto:hello@ayosofficial.com', $html);
        $this->assertStringContainsString('https://ayos.example/privacy', $html);
        $this->assertStringNotContainsString('Laravel', $html);
        $this->assertStringContainsString('Hi Ana,', (string) $email->getTextBody());
    }

    public function test_the_job_slip_button_and_text_version_carry_the_same_details(): void
    {
        $email = $this->deliver(new ServiceUpdate('New request: Aircon', ['A customer needs Aircon.'], 'View the request', '/provider/requests/1',
            details: ['Service' => 'Aircon', 'Preferred time' => 'Sat, Dec 5 at 9:00 AM']));

        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            $this->assertStringContainsString('Preferred time', $body);
            $this->assertStringContainsString('Sat, Dec 5 at 9:00 AM', $body);
            $this->assertStringContainsString('https://ayos.example/provider/requests/1', $body);
        }
    }

    public function test_text_from_people_cannot_add_html_to_an_email(): void
    {
        $html = (string) $this->deliver(new ServiceUpdate('Update', ['<a href="https://bad.example">Click</a>'], 'Open', '/my-requests',
            details: ['Provider' => '<img src=x onerror=alert(1)>']))->getHtmlBody();

        $this->assertStringNotContainsString('<a href="https://bad.example">', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_a_new_account_gets_one_email_that_welcomes_and_verifies(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Ana Santos']);
        $message = (new VerifyEmail)->toMail($user);

        $this->assertSame('Welcome to AYOS. Please verify your email', $message->subject);
        $this->assertSame('Verify my email', $message->actionText);
        $this->get($message->actionUrl)->assertRedirect('https://ayos.example/verify-email?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_reset_email_opens_the_reset_page(): void
    {
        $message = (new ResetPassword('a-token'))->toMail(new User(['name' => 'Ana', 'email' => 'ana@example.test']));

        $this->assertSame('https://ayos.example/reset-password?token=a-token&email=ana%40example.test', $message->actionUrl);
    }

    public function test_a_google_sign_up_gets_the_welcome_email_and_no_verify_email(): void
    {
        Notification::fake();

        $this->withSession(['google.pending_profile' => ['google_id' => 'g-1', 'email' => 'ana@example.test', 'name' => 'Ana Santos']])
            ->postJson('/auth/google/complete', ['mobile_number' => '+639171234567', 'terms_accepted' => true])->assertOk();

        $user = User::query()->where('email', 'ana@example.test')->firstOrFail();
        Notification::assertSentToTimes($user, WelcomeToAyos::class, 1);
        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    public function test_the_contact_address_moves_to_the_real_domain_but_an_admins_own_choice_stays(): void
    {
        $migration = require database_path('migrations/2026_12_03_170000_use_the_real_contact_email.php');
        $address = fn (): string => (string) json_decode((string) DB::table('system_settings')->where('key', 'support_email')->value('value'));
        $this->assertSame('hello@ayosofficial.com', $address());

        DB::table('system_settings')->where('key', 'support_email')->update(['value' => json_encode('help@ayos.example')]);
        $migration->up();
        $this->assertSame('help@ayos.example', $address());
    }

    private function deliver(BaseNotification $notification): Email
    {
        $user = User::factory()->create(['name' => 'Ana Santos']);
        $user->notifyNow($notification);
        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->last();
        $this->assertInstanceOf(\Symfony\Component\Mailer\SentMessage::class, $sent instanceof SentMessage ? $sent->getSymfonySentMessage() : $sent);
        $email = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }
}
