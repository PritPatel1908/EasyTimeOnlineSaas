<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\NotificationFeedUpdated;
use App\Events\TenantLivePunchReceived;
use App\Models\Central\User;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Tests\TestCase;

class AdminNotificationLiveUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_notification_poll_returns_unread_notifications_as_json(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.com',
        ]);

        $user->notify(new class extends Notification
        {
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            public function toArray(object $notifiable): array
            {
                return [
                    'title' => 'Tenant ready',
                    'message' => 'Acme tenant is ready to use.',
                    'url' => '/tenants/acme/edit',
                ];
            }

            public function toMail(object $notifiable): MailMessage
            {
                return (new MailMessage)
                    ->subject('Tenant ready');
            }
        });
        $notificationId = $user->notifications()->firstOrFail()->id;

        $this->actingAs($user)
            ->getJson('http://admin.saas.test/notifications/poll')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.title', 'Tenant ready')
            ->assertJsonPath('items.0.detail_url', '/notifications/'.$notificationId);
    }

    public function test_notification_queries_order_by_a_unique_secondary_column(): void
    {
        $user = User::factory()->create([
            'email' => 'admin2@example.com',
        ]);

        $orders = $user->notifications()->toBase()->orders;

        $this->assertNotEmpty($orders);
        $this->assertSame(['created_at', 'id'], array_column($orders, 'column'));
    }

    public function test_realtime_events_use_private_tenant_scoped_channels(): void
    {
        $feed = ['count' => 1, 'items' => [['id' => 'notification-id']]];

        $centralEvent = new NotificationFeedUpdated('12', $feed);
        $tenantEvent = new NotificationFeedUpdated('12', $feed, 'acme');
        $punchEvent = new TenantLivePunchReceived('acme', ['id' => 42]);

        $this->assertSame('private-central.users.12.notifications', $centralEvent->broadcastOn()[0]->name);
        $this->assertSame('database', $centralEvent->connection);
        $this->assertSame('default', $centralEvent->broadcastQueue);

        $this->assertSame('private-tenant.acme.users.12.notifications', $tenantEvent->broadcastOn()[0]->name);
        $this->assertSame('database_tenant', $tenantEvent->connection);
        $this->assertSame('notifications', $tenantEvent->broadcastQueue);

        $this->assertSame('private-tenant.acme.dashboard', $punchEvent->broadcastOn()[0]->name);
        $this->assertInstanceOf(ShouldBroadcastNow::class, $punchEvent);
    }
}
