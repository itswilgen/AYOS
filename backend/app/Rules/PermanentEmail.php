<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Refuses the best-known throwaway inboxes. Used only when someone creates an account, so it can never lock out a
 * person who is already a customer or a paying provider.
 */
class PermanentEmail implements ValidationRule
{
    private const THROWAWAY = [
        '10minutemail.com', '10minutemail.net', 'burnermail.io', 'dispostable.com', 'emailondeck.com', 'fakeinbox.com', 'getairmail.com',
        'getnada.com', 'grr.la', 'guerrillamail.biz', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com',
        'inboxkitten.com', 'mail-temp.com', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailnesia.com', 'mailsac.com', 'minuteinbox.com',
        'moakt.com', 'mohmal.com', 'mytemp.email', 'sharklasers.com', 'spam4.me', 'spamgourmet.com', 'temp-mail.io', 'temp-mail.org',
        'tempail.com', 'tempinbox.com', 'tempmail.com', 'tempmail.dev', 'tempmail.net', 'tempmailo.com', 'tempr.email', 'throwawaymail.com',
        'trashmail.com', 'trashmail.de', 'yopmail.com', 'yopmail.fr', 'yopmail.net',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domain = is_string($value) ? Str::lower(Str::afterLast($value, '@')) : '';
        // inbox.mailinator.com counts as mailinator.com.
        $parts = explode('.', $domain);
        for ($start = 0; $start < count($parts) - 1; $start++) {
            if (in_array(implode('.', array_slice($parts, $start)), self::THROWAWAY, true)) {
                $fail('Please use a permanent email address. AYOS sends your booking updates there.');

                return;
            }
        }
    }
}
