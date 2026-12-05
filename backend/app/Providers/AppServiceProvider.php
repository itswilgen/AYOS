<?php

namespace App\Providers;

use App\Models\SecurityAudit;
use App\Models\User;
use App\Notifications\AyosMessage;
use App\Services\AccountSignals;
use App\Services\SecurityAlerts;
use App\Services\SecurityAuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Auth\Notifications\VerifyEmail as VerifyEmailNotification;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The leaked-password check (haveibeenpwned.com, which only gets the first 5 characters of a hash) may not
        // hold up a sign-up: after 3 seconds without an answer the password is accepted.
        $this->app->extend(UncompromisedVerifier::class, fn (UncompromisedVerifier $verifier, Application $app): NotPwnedVerifier => new NotPwnedVerifier($app->make(HttpFactory::class), 3));
    }

    public function boot(): void
    {
        $this->configureRateLimits();

        $this->configureAccountEmails();

        // The admin menu counts new accounts and audit events live (see AdminAlerts).
        User::created(fn () => app(AccountSignals::class)->admins());
        SecurityAudit::created(fn () => app(AccountSignals::class)->admins());

        Event::listen(Login::class, function (Login $event): void {
            app(SecurityAuditLogger::class)->record('LOGIN_SUCCEEDED', $event->user->id, request());
        });
        Event::listen(Failed::class, function (Failed $event): void {
            $user = $event->user instanceof User ? $event->user : null;
            app(SecurityAuditLogger::class)->record('LOGIN_FAILED', $user?->id, request());
            app(SecurityAlerts::class)->signInFailed($user?->id);
        });
        Event::listen(Logout::class, function (Logout $event): void {
            app(SecurityAuditLogger::class)->record('LOGOUT', $event->user?->id, request());
        });
        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            app(SecurityAuditLogger::class)->record('PASSWORD_RESET', $event->user->id, request());
        });
        Event::listen(Verified::class, function (Verified $event): void {
            app(SecurityAuditLogger::class)->record('EMAIL_VERIFIED', $event->user->id, request());
        });
        Event::listen(TwoFactorAuthenticationEnabled::class, fn ($event) => app(SecurityAuditLogger::class)->record('MFA_ENABLED', $event->user->id, request()));
        Event::listen(TwoFactorAuthenticationConfirmed::class, fn ($event) => app(SecurityAuditLogger::class)->record('MFA_CONFIRMED', $event->user->id, request()));
        Event::listen(TwoFactorAuthenticationDisabled::class, fn ($event) => app(SecurityAuditLogger::class)->record('MFA_DISABLED', $event->user->id, request()));
        Event::listen(RecoveryCodesGenerated::class, fn ($event) => app(SecurityAuditLogger::class)->record('MFA_RECOVERY_CODES_REGENERATED', $event->user->id, request()));
        Event::listen(TwoFactorAuthenticationFailed::class, function (TwoFactorAuthenticationFailed $event): void {
            app(SecurityAuditLogger::class)->record('MFA_CHALLENGE_FAILED', $event->user->id, request());
            app(SecurityAlerts::class)->signInFailed($event->user->id);
        });
        Event::listen(RecoveryCodeReplaced::class, fn ($event) => app(SecurityAuditLogger::class)->record('MFA_RECOVERY_CODE_USED', $event->user->id, request()));
    }

    /** Laravel's own "verify email" and "reset password" emails, in the AYOS template and words. */
    private function configureAccountEmails(): void
    {
        $resetUrl = fn (User $user, string $token): string => rtrim((string) config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]);
        ResetPasswordNotification::toMailUsing(fn (User $user, string $token): AyosMessage => AyosMessage::for($user, 'Reset your AYOS password', 'Reset your password')
            ->line('We got a request to reset the password for your AYOS account.')
            ->action('Choose a new password', $resetUrl($user, $token))
            ->line('This link works for '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes.')
            ->line("If you didn't ask for this, ignore this email. Your password stays the same."));

        VerifyEmailNotification::toMailUsing(fn (User $user, string $url): AyosMessage => AyosMessage::for($user, 'Welcome to AYOS. Please verify your email', 'Welcome to AYOS')
            ->line('Your account is almost ready. Verify your email to finish setting it up, then find skilled people near you.')
            ->action('Verify my email', $url)
            ->line('This link works for '.config('auth.verification.expire', 60).' minutes. You can ask for a new one in AYOS.')
            ->line("If you didn't create an AYOS account, ignore this email."));
    }

    /**
     * General API limits (applied to every /api route, see bootstrap/app.php), plus search and messages.
     * A signed-in person is counted per account, so people sharing one Wi-Fi don't block each other; a
     * signed-out visitor per IP. The counters live in the cache (Redis), shared by both PHP containers.
     * The stricter per-route limits (sign-in, 2FA, reports, …) still apply on top.
     */
    private function configureRateLimits(): void
    {
        $who = fn (Request $request): string => $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();

        RateLimiter::for('api', fn (Request $request) => $request->user()
            ? Limit::perMinute(120)->by('api:'.$who($request))
            : Limit::perMinute(60)->by('api:'.$who($request)));
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(30)->by('search:'.$who($request)));
        // These send emails, so they also have a daily limit: one account can't use up the day's email allowance.
        RateLimiter::for('service-requests', fn (Request $request) => [
            Limit::perMinute(12)->by('service-requests:'.$who($request)),
            Limit::perDay(30)->by('service-requests-day:'.$who($request)),
        ]);
        RateLimiter::for('verification-emails', fn (Request $request) => [
            Limit::perMinute(6)->by('verification-emails:'.$who($request)),
            Limit::perDay(20)->by('verification-emails-day:'.$who($request)),
        ]);
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(20)->by('messages:'.$who($request)));
    }
}
