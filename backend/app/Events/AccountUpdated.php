<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * A small live signal that something on these accounts changed, so an open page loads it again without a
 * reload. It says only what kind of thing changed; the page fetches the details through the normal API.
 */
class AccountUpdated implements ShouldBroadcastNow
{
    /**
     * @param  list<int>  $userIds
     * @param  'notifications'|'covers'|'admin'  $kind  a new notification, or (admins) the covers waiting for review, or anything else the admin menu counts
     */
    public function __construct(public readonly array $userIds, public readonly string $kind) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id): PrivateChannel => new PrivateChannel('user.'.$id), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'account.updated';
    }

    /**
     * @return array{kind: string}
     */
    public function broadcastWith(): array
    {
        return ['kind' => $this->kind];
    }
}
