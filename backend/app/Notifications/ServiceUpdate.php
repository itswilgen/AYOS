<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One email about a request, job, application or payment: a subject, a few short lines, the job slip, and a button
 * back to the right page in AYOS. Built by App\Services\ServiceEmails, which decides who gets which update.
 */
class ServiceUpdate extends Notification
{
    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $details  the job slip: label => value
     */
    public function __construct(
        public string $subject,
        public array $lines,
        public string $actionText,
        public string $path,
        public array $details = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return AyosMessage::for($notifiable, $this->subject)
            ->lines($this->lines)
            ->details($this->details)
            ->action($this->actionText, rtrim((string) config('app.frontend_url'), '/').$this->path);
    }
}
