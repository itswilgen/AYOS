<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The numbers beside the admin menu. Work waiting counts until it is handled; new records count until the
 * admin opens that section (each admin has their own "last opened" time). An admin only gets the sections
 * their role may open. Keys are the admin section ids the frontend uses.
 */
class AdminAlerts
{
    /** Work waiting for an admin: section => permission. */
    private const WORK = [
        'applications' => 'providers.review',
        'listings' => 'listings.manage',
        'reports' => 'reports.manage',
        'disputes' => 'disputes.manage',
        'payments' => 'payments.manage',
    ];

    /** New records since the admin last opened the section: section => permission. */
    public const NEW = [
        'users' => 'users.view',
        'requests' => 'requests.view',
        'reviews' => 'reviews.view',
        'audit' => 'audit.view',
        'security' => 'security.view',
    ];

    /** @return array<string, int> */
    public function counts(User $admin): array
    {
        $counts = [];
        $permissions = $admin->adminPermissions();
        foreach (self::WORK as $section => $permission) {
            if (in_array($permission, $permissions, true)) {
                $counts[$section] = $this->waiting($section)->count();
            }
        }
        $new = array_keys(array_filter(self::NEW, fn (string $permission): bool => in_array($permission, $permissions, true)));
        if ($new !== []) {
            // The first look at a section sets the starting point, so old records don't all show as new.
            DB::table('admin_alert_views')->insertOrIgnore(array_map(fn (string $section): array => ['user_id' => $admin->id, 'section' => $section, 'seen_at' => now()], $new));
            $seen = DB::table('admin_alert_views')->where('user_id', $admin->id)->whereIn('section', $new)->pluck('seen_at', 'section');
            foreach ($new as $section) {
                $counts[$section] = $this->added($section, (int) $admin->id)->where('created_at', '>', $seen[$section])->count();
            }
        }

        return $counts;
    }

    public function markSeen(User $admin, string $section): void
    {
        DB::table('admin_alert_views')->updateOrInsert(['user_id' => $admin->id, 'section' => $section], ['seen_at' => now()]);
    }

    private function waiting(string $section): Builder
    {
        return match ($section) {
            // The same rules as the Overview page's numbers.
            'applications' => DB::table('provider_profiles')->whereIn('status', ['pending', 'needs_changes']),
            'listings' => DB::table('provider_services')->where('cover_status', 'pending'),
            'reports' => DB::table('content_reports')->where('status', 'open'),
            'disputes' => DB::table('service_disputes')->whereIn('status', ['open', 'in_review']),
            'payments' => DB::table('activation_payments')->where('status', 'pending'),
        };
    }

    private function added(string $section, int $adminId): Builder
    {
        // The admin's own actions are never new to them.
        $byOthers = fn (Builder $query): Builder => $query->where(fn (Builder $who) => $who->whereNull('user_id')->orWhere('user_id', '!=', $adminId));

        return match ($section) {
            'users' => DB::table('users'),
            'requests' => DB::table('service_requests'),
            'reviews' => DB::table('provider_reviews'),
            'audit' => $byOthers(DB::table('security_audits')),
            // What the Admin security page lists: admin events.
            'security' => $byOthers(DB::table('security_audits'))->where('event_type', 'like', 'ADMIN_%'),
        };
    }
}
