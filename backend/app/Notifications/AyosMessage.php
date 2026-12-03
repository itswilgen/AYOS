<?php

namespace App\Notifications;

use App\Services\PlatformSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The one AYOS email design (resources/views/mail): logo, headline, short text, an optional "job slip" with the
 * details, one button and the footer. Every email AYOS sends is one of these, so a design change is made once.
 */
class AyosMessage extends MailMessage
{
    /** @var array{html: string, text: string} */
    public $view = ['html' => 'mail.ayos', 'text' => 'mail.ayos-text'];

    public static function for(object $notifiable, string $subject, ?string $headline = null): self
    {
        $firstName = explode(' ', trim((string) ($notifiable->name ?? '')))[0];
        $message = (new self)->subject($subject)->greeting($firstName !== '' ? "Hi {$firstName}," : 'Hi,');
        $message->viewData = [
            'headline' => $headline ?? $subject,
            'details' => [],
            'siteUrl' => rtrim((string) config('app.frontend_url'), '/'),
            'supportEmail' => app(PlatformSettings::class)->get('support_email'),
        ];

        return $message;
    }

    /**
     * The job slip: label => value rows, such as 'Service' => 'Aircon'.
     *
     * @param  array<string, string>  $details
     */
    public function details(array $details): self
    {
        $this->viewData['details'] = $details;

        return $this;
    }
}
