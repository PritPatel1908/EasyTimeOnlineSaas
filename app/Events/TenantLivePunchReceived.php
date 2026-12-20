<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TenantLivePunchReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, int|string|null>  $punch
     */
    public function __construct(
        public string $tenantId,
        public array $punch,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.'.$this->tenantId.'.dashboard'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'live-punch.received';
    }

    public function broadcastWith(): array
    {
        return ['punch' => $this->punch];
    }
}
