<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reminds providers about their visits, in Manila time: from 7 AM on the day of a visit that is still ahead,
 * and once from 7 AM the next morning if the job is still open. `job_visit_reminders` remembers what was sent
 * for which visit time, so running this often never repeats a reminder, and a moved visit gets new ones.
 */
class VisitReminders
{
    private const TIMEZONE = 'Asia/Manila';

    private const FIRST_HOUR = 7;

    public function __construct(private ProviderWorkspace $workspace) {}

    /** @return int how many reminders were sent */
    public function send(): int
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        if ($now->hour < self::FIRST_HOUR) {
            return 0;
        }
        $today = $now->startOfDay();
        $sent = 0;

        foreach ($this->jobs()->where('j.status', 'scheduled')->where('j.scheduled_at', '>', $now->utc())->where('j.scheduled_at', '<', $today->addDay()->utc())->get() as $job) {
            $visit = $this->manila($job->scheduled_at);
            $sent += (int) $this->remind($job, 'today', 'Visit today', "{$job->service} for {$this->firstName($job->customer)}, today at {$visit->format('g:i A')}.");
        }
        foreach ($this->jobs()->whereIn('j.status', ['scheduled', 'in_progress'])->where('j.scheduled_at', '<', $today->utc())->get() as $job) {
            $visit = $this->manila($job->scheduled_at);
            $sent += (int) $this->remind($job, 'follow_up', $visit->isSameDay($today->subDay()) ? 'Follow up on yesterday’s job' : 'Follow up on your job',
                "{$job->service} for {$this->firstName($job->customer)} was set for {$visit->format('D, M j \a\t g:i A')}. Update the job status.");
        }

        return $sent;
    }

    private function jobs(): Builder
    {
        return DB::table('provider_jobs as j')->join('provider_profiles as p', 'p.id', '=', 'j.provider_profile_id')
            ->join('service_requests as r', 'r.id', '=', 'j.service_request_id')->join('service_categories as c', 'c.id', '=', 'r.service_category_id')
            ->join('users as u', 'u.id', '=', 'j.customer_id')->where('p.status', 'approved')->orderBy('j.id')
            ->select('j.id', 'j.provider_profile_id', 'j.scheduled_at', 'c.name as service', 'u.name as customer');
    }

    private function remind(object $job, string $kind, string $title, string $detail): bool
    {
        return DB::transaction(function () use ($job, $kind, $title, $detail): bool {
            $new = DB::table('job_visit_reminders')->insertOrIgnore([
                'provider_job_id' => $job->id, 'kind' => $kind, 'visit_at' => $job->scheduled_at, 'created_at' => now(),
            ]);
            if ($new) {
                $this->workspace->notify((int) $job->provider_profile_id, $title, $detail, '/provider/jobs/'.$job->id);
            }

            return (bool) $new;
        });
    }

    private function manila(string $timestamp): CarbonImmutable
    {
        return CarbonImmutable::parse($timestamp, 'UTC')->setTimezone(self::TIMEZONE);
    }

    private function firstName(?string $name): string
    {
        return explode(' ', trim($name ?: 'Customer'))[0];
    }
}
