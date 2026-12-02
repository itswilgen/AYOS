<?php

namespace App\Services;

use App\Events\AccountUpdated;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sends live "something changed" signals once the change is saved. If the live server is down, the change is
 * still saved and the error is only logged: open pages also check on a timer (see ChatSignals for the same rule).
 */
class AccountSignals
{
    public function notifications(int $userId): void
    {
        $this->send(fn (): array => [$userId], 'notifications');
    }

    /** Tells the admins who review listings that the covers waiting for review changed. */
    public function covers(): void
    {
        $this->send(fn (): array => User::query()->where('is_admin', true)->where('status', 'active')
            ->whereHas('roles.permissions', fn ($query) => $query->where('permissions.slug', 'listings.manage'))
            ->pluck('id')->map(fn ($id): int => (int) $id)->all(), 'covers');
    }

    /**
     * @param  callable(): list<int>  $userIds
     * @param  'notifications'|'covers'  $kind
     */
    private function send(callable $userIds, string $kind): void
    {
        DB::afterCommit(function () use ($userIds, $kind): void {
            $ids = $userIds();
            if ($ids !== []) {
                // event(), not broadcast(): see ChatSignals.
                rescue(fn () => event(new AccountUpdated($ids, $kind)));
            }
        });
    }
}
