<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\Central\User as CentralUser;
use App\Models\Tenant\User as TenantUser;
use App\Support\NotificationFeed;
use Illuminate\Notifications\Events\NotificationSent;

class BroadcastNotificationFeed
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database') {
            return;
        }

        $notifiable = $event->notifiable;

        if (! $notifiable instanceof CentralUser && ! $notifiable instanceof TenantUser) {
            return;
        }

        app(NotificationFeed::class)->broadcast($notifiable);
    }
}
