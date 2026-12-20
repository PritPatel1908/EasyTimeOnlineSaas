<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant\AttendanceLog;

class LivePunchPayload
{
    /**
     * @return array{id: int, employee_name: string, direction: string, datetime: string|null, machine_name: string}
     */
    public static function fromLog(AttendanceLog $log): array
    {
        $employeeName = $log->user
            ? trim((string) ($log->user->name ?: implode(' ', array_filter([
                $log->user->fname,
                $log->user->mname,
                $log->user->lname,
            ]))))
            : '';

        return [
            'id' => (int) $log->getKey(),
            'employee_name' => $employeeName !== '' ? $employeeName : 'Employee '.($log->user_code ?: $log->user_id),
            'direction' => $log->is_out ? 'OUT' : 'IN',
            'datetime' => $log->datetime?->format('d-m-Y h:i A'),
            'machine_name' => $log->machine?->name
                ?? ($log->dms_device_id ? 'Device #'.$log->dms_device_id : '—'),
        ];
    }
}
