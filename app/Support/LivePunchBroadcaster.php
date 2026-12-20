<?php

declare(strict_types=1);

namespace App\Support;

use App\Events\TenantLivePunchReceived;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\GeneralConfiguration;
use Illuminate\Support\Facades\Log;

class LivePunchBroadcaster
{
    public function broadcastAfterCommit(AttendanceLog $log): void
    {
        $tenantId = tenant('id');

        if (! is_string($tenantId)) {
            Log::channel('attprocess')->warning('Live punch broadcast skipped because tenant context is unavailable.', [
                'attendance_log_id' => $log->getKey(),
            ]);

            return;
        }

        $settings = GeneralConfiguration::query()
            ->whereIn('key', ['show_live_punch_pop_up', 'live_punch_show_live'])
            ->pluck('value', 'key');

        if (
            (string) ($settings['show_live_punch_pop_up'] ?? '0') !== '1'
            || (string) ($settings['live_punch_show_live'] ?? '1') !== '1'
        ) {
            return;
        }

        $log->loadMissing(['user', 'machine']);
        $payload = LivePunchPayload::fromLog($log);

        $log->getConnection()->afterCommit(static function () use ($tenantId, $payload): void {
            broadcast(new TenantLivePunchReceived($tenantId, $payload));
            Log::channel('attprocess')->info('Live punch broadcast dispatched.', [
                'tenant_id' => $tenantId,
                'attendance_log_id' => $payload['id'],
            ]);
        });
    }
}
