<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when someone signs up with an email that already has an account. The sign-up page answers the same either
 * way, so this email is the only place that says the account exists.
 */
class AccountAlreadyExists extends Notification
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
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return AyosMessage::for($notifiable, 'You already have an AYOS account')
            ->line('Someone tried to create an AYOS account with this email, but you already have one.')
            ->line('If it was you, sign in. If you forgot your password, choose "Forgot password?" on the sign-in page.')
            ->action('Sign in', $frontend.'/login')
            ->line("If it wasn't you, ignore this email. Nothing about your account changed.");
    }
}
