<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Jobs\Tenant\CreateManualAttendanceApplicationApprovals;
use App\Models\Tenant\ManualAttendanceApplication;
use App\Models\Tenant\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualAttendanceApplicationWorkflow
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $userIds
     */
    public function create(array $payload, array $userIds, int $actorId): ManualAttendanceApplication
    {
        $payload = $this->normalizeDateTimes($payload);

        return DB::transaction(function () use ($payload, $userIds, $actorId): ManualAttendanceApplication {
            $this->ensureNoOverlappingApplications($payload, $userIds);
            $flowIds = $this->approvalFlowIds($userIds);
            $application = ManualAttendanceApplication::query()->create($payload + [
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
            $application->Users()->sync($userIds);

            CreateManualAttendanceApplicationApprovals::dispatch(
                (int) $application->id,
                $flowIds,
                $actorId,
            )->onConnection('database_tenant')->onQueue('processing')->afterCommit();

            return $application;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $userIds
     */
    public function update(ManualAttendanceApplication $application, array $payload, array $userIds, int $actorId): void
    {
        $payload = $this->normalizeDateTimes($payload);

        DB::transaction(function () use ($application, $payload, $userIds, $actorId): void {
            $this->ensureNoOverlappingApplications($payload, $userIds, (int) $application->id);
            $flowIds = $this->approvalFlowIds($userIds);
            $application->update($payload + ['updated_by' => $actorId]);
            $application->Users()->sync($userIds);

            CreateManualAttendanceApplicationApprovals::dispatch(
                (int) $application->id,
                $flowIds,
                $actorId,
            )->onConnection('database_tenant')->onQueue('processing')->afterCommit();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeDateTimes(array $payload): array
    {
        foreach (['in_time', 'out_time'] as $field) {
            if (isset($payload[$field])) {
                $payload[$field] = CarbonImmutable::parse($payload[$field])->format('Y-m-d H:i:s');
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $userIds
     */
    private function ensureNoOverlappingApplications(
        array $payload,
        array $userIds,
        ?int $exceptApplicationId = null,
    ): void {
        User::query()
            ->whereIn('id', $userIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        $query = ManualAttendanceApplication::query()
            ->where('in_time', '<', $payload['out_time'])
            ->where('out_time', '>', $payload['in_time'])
            ->whereHas('Users', static fn ($query) => $query->whereIn('users.id', $userIds))
            ->where(function ($query): void {
                $query->whereDoesntHave(
                    'approval_statuses',
                    static fn ($statuses) => $statuses->whereNull('deleted_at'),
                )->orWhere(function ($query): void {
                    $query->whereHas(
                        'approval_statuses',
                        static fn ($statuses) => $statuses->whereNull('deleted_at'),
                    )->whereDoesntHave(
                        'approval_statuses',
                        static fn ($statuses) => $statuses
                            ->whereNull('deleted_at')
                            ->where('approval_status', 'rejected'),
                    )->where(function ($query): void {
                        $query->whereHas(
                            'approval_statuses',
                            static fn ($statuses) => $statuses
                                ->whereNull('deleted_at')
                                ->whereIn('approval_status', ['draft', 'pending']),
                        )->orWhereDoesntHave(
                            'approval_statuses',
                            static fn ($statuses) => $statuses
                                ->whereNull('deleted_at')
                                ->where('approval_status', '<>', 'approved'),
                        );
                    });
                });
            });

        if ($exceptApplicationId !== null) {
            $query->where('id', '<>', $exceptApplicationId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'in_time' => 'The selected time period overlaps a pending or approved manual attendance application for one or more employees.',
            ]);
        }
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    private function approvalFlowIds(array $userIds): array
    {
        $users = User::query()
            ->with('manual_attendance_approval_flow.approval_flow_details')
            ->whereIn('id', $userIds)
            ->get();

        if ($users->count() !== count(array_unique($userIds))) {
            throw ValidationException::withMessages([
                'users' => 'One or more selected employees could not be found.',
            ]);
        }

        if ($users->contains(static fn (User $user): bool => $user->manual_attendance_approval_flow === null)) {
            throw ValidationException::withMessages([
                'users' => 'A manual attendance approval flow must be assigned to every selected employee.',
            ]);
        }

        if ($users->contains(static fn (User $user): bool => $user->manual_attendance_approval_flow->approval_flow_details->isEmpty())) {
            throw ValidationException::withMessages([
                'users' => 'The assigned manual attendance approval flow has no approval levels.',
            ]);
        }

        return $users->pluck('manual_attendance_approval_flow_id')
            ->map(static fn (mixed $flowId): int => (int) $flowId)
            ->unique()
            ->values()
            ->all();
    }
}
