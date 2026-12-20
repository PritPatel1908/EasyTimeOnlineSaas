<?php

declare(strict_types=1);

namespace App\Observers;

use App\Events\TenantLivePunchReceived;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\GeneralConfiguration;
use App\Support\LivePunchPayload;

class AttendanceLogObserver
{
    public function created(AttendanceLog $log): void
    {
        $tenantId = tenant('id');

        if (! is_string($tenantId) || (string) GeneralConfiguration::query()
            ->where('key', 'show_live_punch_pop_up')
            ->value('value') !== '1') {
            return;
        }

        $log->loadMissing(['user', 'machine']);

        event(new TenantLivePunchReceived(
            $tenantId,
            LivePunchPayload::fromLog($log),
        ));
    }
}
