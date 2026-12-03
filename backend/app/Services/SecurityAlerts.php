<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ServiceUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Emails the administrators who may see the security page when AYOS is under attack or broken.
 * Each kind of alert is sent at most once an hour, and no alert contains a person's data.
 */
class SecurityAlerts
{
    /** Failed sign-ins on one account in an hour before the admins hear about it. */
    private const FAILURES_PER_ACCOUNT = 10;

    /** Failed sign-ins on all of AYOS in ten minutes: many accounts tried a few times each. */
    private const FAILURES_OVERALL = 50;

    /** A wrong password or a wrong two-step code. */
    public function signInFailed(?int $userId): void
    {
        $onAccount = $userId ? RateLimiter::hit('failed-sign-ins:'.$userId, 3600) : 0;
        $overall = RateLimiter::hit('failed-sign-ins:all', 600);

        if ($onAccount === self::FAILURES_PER_ACCOUNT || $overall === self::FAILURES_OVERALL) {
            $this->email('failed-sign-ins', 'Many failed sign-ins', [
                $onAccount === self::FAILURES_PER_ACCOUNT
                    ? 'One account had '.self::FAILURES_PER_ACCOUNT.' failed sign-ins within an hour. Someone may be guessing its password.'
                    : 'AYOS had '.self::FAILURES_OVERALL.' failed sign-ins within ten minutes. Someone may be trying passwords on many accounts.',
                'Open the security page to see which accounts and addresses are involved.',
            ]);
        }
    }

    /** An error nobody handled, on the live site only. The message itself stays in the server log: it can hold personal data. */
    public function crashed(Throwable $exception, Request $request): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $route = $request->route();
        $this->email('crash', 'Something broke on AYOS', [
            'AYOS had an error it could not handle. The details are in the server log.',
            'More errors in the next hour will not send another email.',
        ], array_filter([
            'Error' => class_basename($exception),
            'Where' => basename($exception->getFile()).':'.$exception->getLine(),
            'Address' => is_object($route) ? $route->uri() : null,
        ]));
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $details
     */
    private function email(string $kind, string $subject, array $lines, array $details = []): void
    {
        // A broken database, cache or mail server must never turn an alert into a second error.
        try {
            if (! Cache::add('security-alert:'.$kind, true, now()->addHour())) {
                return;
            }
            $admins = User::query()->where('is_admin', true)->where('status', 'active')
                ->whereHas('roles.permissions', fn ($query) => $query->where('permissions.slug', 'security.view'))->get();
            $alert = new ServiceUpdate("AYOS alert: {$subject}", $lines, 'Open the security page', '/admin/security', $details);
        } catch (Throwable) {
            return;
        }

        // always(): an alert belongs to a failed request, whose later work Laravel would otherwise skip.
        defer(function () use ($admins, $alert): void {
            foreach ($admins as $admin) {
                try {
                    $admin->notify($alert);
                } catch (Throwable) {
                    // The original problem is already in the log.
                }
            }
        })->always();
    }
}
