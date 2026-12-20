<?php

declare(strict_types=1);

namespace App\Support;

use App\Events\NotificationFeedUpdated;
use App\Models\Central\User as CentralUser;
use App\Models\Tenant\User as TenantUser;

class NotificationFeed
{
    /**
     * @return array{count: int, items: list<array<string, mixed>>}
     */
    public function snapshot(object $user): array
    {
        $notifications = $user->unreadNotifications()->limit(5)->get();

        return [
            'count' => $notifications->count(),
            'items' => $notifications->map(fn ($notification) => [
                'id' => $notification->id,
                'title' => data_get($notification->data, 'title', 'Notification'),
                'message' => data_get($notification->data, 'message', ''),
                'url' => data_get($notification->data, 'url', '#'),
                'detail_url' => url('/notifications/'.$notification->id),
                'download_url' => data_get($notification->data, 'download_url'),
                'type' => data_get($notification->data, 'type'),
            ])->values()->all(),
        ];
    }

    public function broadcast(object $user): void
    {
        if ($user instanceof TenantUser) {
            $tenantId = tenant('id');

            if (! is_string($tenantId)) {
                return;
            }
        } elseif ($user instanceof CentralUser) {
            $tenantId = null;
        } else {
            return;
        }

        event(new NotificationFeedUpdated(
            (string) $user->getAuthIdentifier(),
            $this->snapshot($user),
            $tenantId,
        ));
    }
}
