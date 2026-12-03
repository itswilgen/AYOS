<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The welcome for someone who signed up with Google, whose email is already verified. An email sign-up is
 * welcomed in the verify email instead (AppServiceProvider), so nobody gets two.
 */
class WelcomeToAyos extends Notification
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return AyosMessage::for($notifiable, 'Welcome to AYOS')
            ->line('Your account is ready. You can now find skilled people near you for home and tech services.')
            ->line('Add your address first, so we can show providers who serve your area.')
            ->action('Find services', rtrim((string) config('app.frontend_url'), '/').'/home')
            ->line('Do you offer a service? You can apply as a provider from your account.');
    }
}
