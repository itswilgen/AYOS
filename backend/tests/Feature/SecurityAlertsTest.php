<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ServiceUpdate;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * The emails that tell AYOS something is wrong, and what may never be written to the logs.
 */
class SecurityAlertsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = $this->admin();
        $this->admin('moderator');
    }

    public function test_many_failed_sign_ins_on_one_account_email_the_security_admins_once(): void
    {
        Http::fake(['www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true])]);
        $target = User::factory()->create(['email' => 'target@example.test']);
        for ($attempt = 1; $attempt <= 12; $attempt++) {
            if ($attempt === 10) {
                Notification::assertNothingSent();
            }
            $this->travel(1)->minutes();
            $this->postJson('/login', ['email' => $target->email, 'password' => 'wrong-guess', 'captcha_token' => 'token'])->assertUnprocessable();
        }

        Notification::assertSentToTimes($this->admin, ServiceUpdate::class, 1);
        Notification::assertCount(1);
        Notification::assertSentTo($this->admin, ServiceUpdate::class, fn (ServiceUpdate $alert): bool => ! str_contains((string) $alert->toMail($this->admin)->render(), 'target@example.test'));
    }

    public function test_a_crash_on_the_live_site_emails_the_security_admins_once_without_personal_data(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        Route::get('/crash/{token}', fn () => throw new RuntimeException('Ana lives at 1 Rizal Street'));

        $this->get('/crash/a-secret-token')->assertInternalServerError();
        $this->get('/crash/a-secret-token')->assertInternalServerError();

        Notification::assertSentToTimes($this->admin, ServiceUpdate::class, 1);
        Notification::assertSentTo($this->admin, ServiceUpdate::class, function (ServiceUpdate $alert): bool {
            $body = (string) $alert->toMail($this->admin)->render();

            return str_contains($body, 'RuntimeException') && str_contains($body, 'crash/{token}')
                && ! str_contains($body, 'Rizal') && ! str_contains($body, 'a-secret-token');
        });
    }

    public function test_a_developers_crash_sends_no_email(): void
    {
        Route::get('/crash', fn () => throw new RuntimeException('Local mistake'));
        $this->get('/crash')->assertInternalServerError();
        Notification::assertNothingSent();
    }

    public function test_a_failed_database_query_is_logged_without_the_values_people_typed(): void
    {
        Log::spy();
        report(new QueryException('pgsql', 'insert into "users" ("email") values (?)', ['ana@example.test'],
            new \PDOException('SQLSTATE[23505]: Key (email)=(ana@example.test) already exists.')));

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message.json_encode($context), 'insert into')
            && ! str_contains($message.json_encode($context), 'ana@example.test'));
    }
}
