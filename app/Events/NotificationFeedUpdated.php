<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationFeedUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $connection;
    public string $broadcastQueue;

    /**
     * @param  array{count: int, items: list<array<string, mixed>>}  $feed
     */
    public function __construct(
        public string $userId,
        public array $feed,
        public ?string $tenantId = null,
    ) {
        $this->connection = $tenantId === null ? 'database' : 'database_tenant';
        $this->broadcastQueue = $tenantId === null ? 'default' : 'notifications';
    }

    public function broadcastOn(): array
    {
        $channel = $this->tenantId === null
            ? 'central.users.'.$this->userId.'.notifications'
            : 'tenant.'.$this->tenantId.'.users.'.$this->userId.'.notifications';

        return [new PrivateChannel($channel)];
    }

    public function broadcastAs(): string
    {
        return 'notification.feed.updated';
    }

    public function broadcastWith(): array
    {
        return $this->feed;
    }
}
