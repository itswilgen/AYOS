<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ServiceUpdate;
use App\Notifications\WelcomeToAyos;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The emails AYOS sends next to the in-app notifications: the request and job flow, visit time changes, and
 * decisions by AYOS. Each method names who hears about that step.
 *
 * Emails are sent only after the surrounding transaction commits, so a rolled-back change never sends one,
 * and after the response, so nobody waits for the mail server. A mail failure is reported without failing
 * the customer's or provider's action.
 * Before a provider accepts, emails name only the broad area (barangay and city), never the street.
 */
class ServiceEmails
{
    /** A Google sign-up; an email sign-up is welcomed in the verify email. */
    public function welcome(User $user): void
    {
        $this->send($user->id, new WelcomeToAyos);
    }

    /** The provider hears about the request, and the customer gets a copy of what they sent. */
    public function newRequest(int $requestId): void
    {
        $request = $this->request($requestId);
        if (! $request) {
            return;
        }
        $slip = ['Service' => $request->service, 'Preferred time' => $this->manila($request->preferred_at)];
        $place = ['Place' => $request->service_mode === 'shop' ? 'At the shop' : $request->area];

        $this->send($request->provider_user_id, new ServiceUpdate(
            'New request: '.$request->service,
            [
                $request->service_mode === 'shop' ? "A customer wants to visit your shop for {$request->service}." : "A customer in {$request->area} needs {$request->service}.",
                'Open the request to see the details and accept or decline it.',
            ],
            'View the request',
            '/provider/requests/'.$requestId,
            [...$slip, ...$place],
        ));
        $this->send($request->customer_id, new ServiceUpdate(
            'We sent your request for '.$request->service,
            ["{$request->provider} has your request. We will email you when they answer."],
            'View my request',
            '/my-requests#request-'.$requestId,
            ['Provider' => $request->provider, ...$slip, ...$place],
        ));
    }

    public function requestAccepted(int $requestId): void
    {
        $request = $this->request($requestId);
        if (! $request) {
            return;
        }

        $this->send($request->customer_id, new ServiceUpdate(
            "{$request->provider} accepted your request",
            [
                "{$request->provider} accepted your request for {$request->service}.",
                'They will confirm a visit time with you. You can now share contact details in Messages.',
            ],
            'Open My requests',
            '/my-requests#request-'.$requestId,
            ['Provider' => $request->provider, 'Service' => $request->service, 'Preferred time' => $this->manila($request->preferred_at)],
        ));
    }

    public function requestDeclined(int $requestId): void
    {
        $request = $this->request($requestId);
        if (! $request) {
            return;
        }

        $this->send($request->customer_id, new ServiceUpdate(
            'Your request for '.$request->service.' was declined',
            [
                "{$request->provider} can't take your request for {$request->service} right now.",
                'You can send the same request to another provider who serves your area.',
            ],
            'Find another provider',
            '/home#services',
        ));
    }

    public function visitScheduled(int $jobId): void
    {
        $job = $this->job($jobId);
        if (! $job || ! $job->scheduled_at) {
            return;
        }

        $this->send($job->customer_id, new ServiceUpdate(
            'Visit scheduled: '.$job->service,
            ["{$job->provider} scheduled the visit for {$job->service}."],
            'Open My requests',
            '/my-requests#request-'.$job->request_id,
            $this->visitSlip($job),
        ));
    }

    public function workFinished(int $jobId): void
    {
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }

        $this->send($job->customer_id, new ServiceUpdate(
            'Please confirm the finished work',
            [
                "{$job->provider} marked the {$job->service} work as finished.",
                'Check the work, then confirm it in My requests. You can leave a review after confirming.',
            ],
            'Confirm the work',
            '/my-requests#request-'.$job->request_id,
            ['Provider' => $job->provider, 'Service' => $job->service],
        ));
    }

    public function workConfirmed(int $jobId): void
    {
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }

        $this->send($job->provider_user_id, new ServiceUpdate(
            "{$job->customer} confirmed your work",
            ["{$job->customer} confirmed the {$job->service} job is complete. Good work."],
            'View the job',
            '/provider/jobs/'.$jobId,
            ['Service' => $job->service],
        ));
    }

    public function reviewed(int $jobId, int $rating): void
    {
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }

        $this->send($job->provider_user_id, new ServiceUpdate(
            'You have a new review',
            ["{$job->customer} reviewed your {$job->service} job."],
            'Read the review',
            '/provider/reviews',
            ['Service' => $job->service, 'Rating' => "{$rating} out of 5"],
        ));
    }

    public function bookingCancelled(int $jobId): void
    {
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }

        $this->send($job->provider_user_id, new ServiceUpdate(
            'Booking cancelled: '.$job->service,
            ["{$job->customer} cancelled this booking. You don't need to go."],
            'View the job',
            '/provider/jobs/'.$jobId,
            $this->visitSlip($job, 'customer'),
        ));
    }

    /** One side ("customer" or "provider") asked to move the visit; the other side hears the new time. */
    public function newTimeRequested(int $jobId, string $askedBy): void
    {
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }

        $this->send($this->otherSide($job, $askedBy), new ServiceUpdate(
            'New visit time requested: '.$job->service,
            ["{$job->{$askedBy}} asked to move the visit. Accept or decline the new time in AYOS. The current time stays until you accept."],
            'Answer the request',
            $this->jobPath($job, $askedBy),
            ['Service' => $job->service, 'Current time' => $this->manila($job->scheduled_at), 'New time' => $this->manila($this->proposedTime($jobId))],
        ));
    }

    /**
     * The open time change was answered ("accept", "decline" or "withdraw") by one side; the other side hears it.
     * Call after the answer is saved. An agreed time also sends the customer "Visit scheduled", so a customer who
     * asked gets only that one.
     */
    public function newTimeAnswered(int $jobId, string $answeredBy, string $answer): void
    {
        if ($answer === 'accept') {
            $this->visitScheduled($jobId);
            if ($answeredBy === 'provider') {
                return;
            }
        }
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }
        [$subject, $line] = [
            'accept' => ['New visit time agreed', "{$job->{$answeredBy}} accepted the new time."],
            'decline' => ['New visit time declined', "{$job->{$answeredBy}} can't make the new time. The visit stays at the original time."],
            'withdraw' => ['Time change withdrawn', "{$job->{$answeredBy}} withdrew the request for a new time. The visit stays at the original time."],
        ][$answer];

        $this->send($this->otherSide($job, $answeredBy), new ServiceUpdate(
            "{$subject}: {$job->service}",
            [$line],
            'View the visit',
            $this->jobPath($job, $answeredBy),
            $this->visitSlip($job, $answeredBy),
        ));
    }

    /** @param  'approved'|'needs_changes'|'rejected'  $status */
    public function applicationDecided(int $providerId, string $status, ?string $note): void
    {
        [$subject, $line, $action] = [
            'approved' => ['You are approved as an AYOS provider', 'Your provider workspace is ready. Add your services and areas, then turn on new requests.', 'Open my workspace'],
            'needs_changes' => ['Your provider application needs changes', 'We reviewed your application. Please fix the points below, then send it again.', 'Update my application'],
            'rejected' => ['Your provider application was not approved', 'We reviewed your application and could not approve it this time. You can apply again.', 'View my application'],
        ][$status];

        $this->send($this->providerUserId($providerId), new ServiceUpdate(
            $subject,
            array_values(array_filter([$line, filled($note) ? 'Note from AYOS: '.$note : null])),
            $action,
            '/provider',
        ));
    }

    public function lifetimeAccessActive(int $providerId): void
    {
        $this->send($this->providerUserId($providerId), new ServiceUpdate(
            'Your lifetime access is active',
            ['Thank you. You can now take new requests on AYOS without the free client limit.'],
            'View my access',
            '/provider/access',
        ));
    }

    /** The person who reported it already knows; the other side hears that AYOS is looking into it. */
    public function disputeOpened(int $jobId, int $openedBy): void
    {
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }
        $reporter = (int) $job->customer_id === $openedBy ? 'customer' : 'provider';

        $this->send($this->otherSide($job, $reporter), new ServiceUpdate(
            'A concern was reported: '.$job->service,
            ['A concern was reported about this job. AYOS is reviewing it and may contact you.'],
            'View the job',
            $this->jobPath($job, $reporter),
            ['Service' => $job->service],
        ));
    }

    /** Both sides hear that the review is finished; the admin's note stays internal. */
    public function disputeClosed(int $jobId): void
    {
        $job = $this->job($jobId);
        if (! $job) {
            return;
        }
        foreach (['customer', 'provider'] as $side) {
            $this->send($this->otherSide($job, $side), new ServiceUpdate(
                'AYOS reviewed the concern: '.$job->service,
                ['We finished reviewing the concern about this job and closed it. Reply to this email if you have questions.'],
                'View the job',
                $this->jobPath($job, $side),
                ['Service' => $job->service],
            ));
        }
    }

    private function send(?int $userId, Notification $notification): void
    {
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user || ! $user->email) {
            return;
        }

        DB::afterCommit(fn () => defer(function () use ($user, $notification): void {
            try {
                $user->notify($notification);
            } catch (Throwable $exception) {
                report($exception);
            }
        }));
    }

    /** The user on the opposite side of a job from $side ("customer" or "provider"). */
    private function otherSide(object $job, string $side): int
    {
        return (int) ($side === 'customer' ? $job->provider_user_id : $job->customer_id);
    }

    /** Where the opposite side of $side opens this job. */
    private function jobPath(object $job, string $side): string
    {
        return $side === 'customer' ? '/provider/jobs/'.$job->id : '/my-requests#request-'.$job->request_id;
    }

    /** @return array<string, string> the job slip for a visit, naming the person on $with's side */
    private function visitSlip(object $job, string $with = 'provider'): array
    {
        return array_filter([
            ucfirst($with) => $job->{$with},
            'Service' => $job->service,
            'Visit' => $job->scheduled_at ? $this->manila($job->scheduled_at) : null,
        ]);
    }

    private function providerUserId(int $providerId): ?int
    {
        return DB::table('provider_profiles')->where('id', $providerId)->value('user_id');
    }

    private function proposedTime(int $jobId): string
    {
        return (string) DB::table('job_reschedule_requests')->where('provider_job_id', $jobId)->orderByDesc('id')->value('proposed_at');
    }

    /** A request with the names an email needs, and only the broad area of its address. */
    private function request(int $requestId): ?object
    {
        return DB::table('service_requests as r')
            ->join('service_categories as c', 'c.id', '=', 'r.service_category_id')
            ->join('provider_profiles as p', 'p.id', '=', 'r.provider_profile_id')
            ->leftJoin('service_locations as l', 'l.id', '=', 'r.service_location_id') // a shop visit has none
            ->leftJoin('city_municipalities as city', 'city.code', '=', 'l.city_municipality_code')
            ->leftJoin('barangays as b', 'b.code', '=', 'l.barangay_code')
            ->where('r.id', $requestId)
            ->first([
                'r.customer_id', 'r.preferred_at', 'r.service_mode', 'c.name as service', 'p.display_name as provider', 'p.user_id as provider_user_id',
                DB::raw("COALESCE(b.name || ', ' || city.name, city.name) as area"),
            ]);
    }

    /** A job with both people; the customer by first name only, like the in-app visit reminders. */
    private function job(int $jobId): ?object
    {
        $job = DB::table('provider_jobs as j')
            ->join('service_requests as r', 'r.id', '=', 'j.service_request_id')
            ->join('service_categories as c', 'c.id', '=', 'r.service_category_id')
            ->join('provider_profiles as p', 'p.id', '=', 'j.provider_profile_id')
            ->join('users as u', 'u.id', '=', 'j.customer_id')
            ->where('j.id', $jobId)
            ->first(['j.id', 'j.customer_id', 'j.scheduled_at', 'r.id as request_id', 'c.name as service', 'p.display_name as provider', 'p.user_id as provider_user_id', 'u.name as customer']);
        if ($job) {
            $job->customer = explode(' ', trim($job->customer ?: 'Customer'))[0];
        }

        return $job;
    }

    private function manila(string $timestamp): string
    {
        return CarbonImmutable::parse($timestamp)->setTimezone('Asia/Manila')->format('D, M j \a\t g:i A');
    }
}
