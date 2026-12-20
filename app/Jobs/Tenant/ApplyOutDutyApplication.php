<?php

declare(strict_types=1);

namespace App\Jobs\Tenant;

use App\Helpers\AttendanceLogWriter;
use App\Jobs\Tenant\ProcessPendingLogsBatch;
use App\Models\Tenant\ApprovalStatus;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\OutDutyApplication;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ApplyOutDutyApplication implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public int $applicationId) {}

    public function handle(): void
    {
        $application = OutDutyApplication::query()
            ->with('Users')
            ->findOrFail($this->applicationId);
        $statuses = ApprovalStatus::query()
            ->where('approvable_type', OutDutyApplication::class)
            ->where('approvable_id', $application->id)
            ->get();

        if ($statuses->isEmpty() || $statuses->contains(
            static fn (ApprovalStatus $status): bool => $status->approval_status !== 'approved',
        )) {
            return;
        }

        if ($application->Users->isEmpty()) {
            throw new RuntimeException('The approved OD application has no employees.');
        }

        $referenceTypes = [
            'out_duty_application_start',
            'out_duty_application_end',
        ];
        $userIds = $application->Users->modelKeys();
        $staleLogs = AttendanceLog::query()
            ->whereIn('referance_type', $referenceTypes)
            ->where('referance_id', $application->id)
            ->whereNotIn('user_id', $userIds);
        if ((clone $staleLogs)->where('is_locked', true)->exists()) {
            throw new RuntimeException('A removed employee has a locked OD attendance log.');
        }

        $startDateTime = Carbon::parse($application->od_start_date_time)->format('Y-m-d H:i:s');
        $endDateTime = Carbon::parse($application->od_end_date_time)->format('Y-m-d H:i:s');

        DB::transaction(function () use (
            $application,
            $referenceTypes,
            $startDateTime,
            $endDateTime,
            $staleLogs,
        ): void {
            $logsChanged = $staleLogs->where('is_locked', false)->delete() > 0;

            foreach ($application->Users as $user) {
                foreach ([
                    [$referenceTypes[0], $startDateTime, 1, false],
                    [$referenceTypes[1], $endDateTime, 2, true],
                ] as [$referenceType, $datetime, $punchType, $isOut]) {
                    $updated = AttendanceLogWriter::updateUnlessLocked(
                        [
                            'user_id' => $user->id,
                            'referance_type' => $referenceType,
                            'referance_id' => $application->id,
                        ],
                        [
                            'user_code' => $user->code,
                            'datetime' => $datetime,
                            'punch_type' => $punchType,
                            'is_out' => $isOut,
                            'is_calculated' => false,
                            'is_ignored' => false,
                            'is_staged' => false,
                            'is_manual' => true,
                        ],
                    );

                    if (! $updated) {
                        throw new RuntimeException(
                            "Attendance log for employee {$user->id} at {$datetime} is locked.",
                        );
                    }

                    $logsChanged = true;
                }
            }

            if ($logsChanged) {
                ProcessPendingLogsBatch::dispatch()
                    ->onConnection('database_tenant')
                    ->onQueue('processing')
                    ->afterCommit();
                Log::channel('attprocess')->debug('OD application punches queued for attendance processing', [
                    'out_duty_application_id' => $application->id,
                ]);
            }
        });
    }
}
