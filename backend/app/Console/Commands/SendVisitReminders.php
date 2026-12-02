<?php

namespace App\Console\Commands;

use App\Services\VisitReminders;
use Illuminate\Console\Command;

class SendVisitReminders extends Command
{
    protected $signature = 'ayos:visit-reminders';

    protected $description = 'Notify providers about visits today and follow up on open jobs from earlier days';

    public function handle(VisitReminders $reminders): int
    {
        $this->info($reminders->send().' visit reminder(s) sent.');

        return self::SUCCESS;
    }
}
