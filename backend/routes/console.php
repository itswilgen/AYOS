<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Every 5 minutes, not once at 7 AM: a visit booked later for the same day, or a server that was down at 7 AM,
// still gets its reminder. VisitReminders sends each one only once. Runs in the `scheduler` container.
Schedule::command('ayos:visit-reminders')->everyFiveMinutes();
