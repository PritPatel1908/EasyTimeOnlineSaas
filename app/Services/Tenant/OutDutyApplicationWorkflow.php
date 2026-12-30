<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Jobs\Tenant\CreateOutDutyApplicationApprovals;
use App\Models\Tenant\OutDutyApplication;
use App\Models\Tenant\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OutDutyApplicationWorkflow
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $userIds
     */
    public function create(array $payload, array $userIds, int $actorId): OutDutyApplication
    {
        $payload = $this->normalizeDateTimes($payload);

        return DB::transaction(function () use ($payload, $userIds, $actorId): OutDutyApplication {
            $this->lockUsers($userIds);
            $this->ensureNoOverlappingActiveApplication($payload, $userIds);
            $flowIds = $this->approvalFlowIds($userIds);
            $application = OutDutyApplication::query()->create($payload + [
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
            $application->Users()->sync($userIds);

            CreateOutDutyApplicationApprovals::dispatch(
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
    public function update(OutDutyApplication $application, array $payload, array $userIds, int $actorId): void
    {
        $payload = $this->normalizeDateTimes($payload);

        DB::transaction(function () use ($application, $payload, $userIds, $actorId): void {
            $this->lockUsers($userIds);
            $this->ensureNoOverlappingActiveApplication($payload, $userIds, (int) $application->id);
            $flowIds = $this->approvalFlowIds($userIds);
            $application->update($payload + ['updated_by' => $actorId]);
            $application->Users()->sync($userIds);

            CreateOutDutyApplicationApprovals::dispatch(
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
        foreach (['od_start_date_time', 'od_end_date_time'] as $field) {
            $payload[$field] = Carbon::parse($payload[$field])->format('Y-m-d H:i:s');
        }

        return $payload;
    }

    /**
     * @param  array<int, int>  $userIds
     */
    private function lockUsers(array $userIds): void
    {
        User::query()
            ->whereIn('id', array_values(array_unique($userIds)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $userIds
     */
    private function ensureNoOverlappingActiveApplication(
        array $payload,
        array $userIds,
        ?int $exceptApplicationId = null,
    ): void {
        $query = OutDutyApplication::query()
            ->where('od_start_date_time', '<', $payload['od_end_date_time'])
            ->where('od_end_date_time', '>', $payload['od_start_date_time'])
            ->whereHas('Users', static fn ($query) => $query->whereIn('users.id', $userIds))
            ->where(static function ($query): void {
                $query->whereHas('approval_statuses', static fn ($query) => $query
                    ->whereIn('approval_status', ['pending', 'approved']))
                    ->orDoesntHave('approval_statuses');
            });

        if ($exceptApplicationId !== null) {
            $query->whereKeyNot($exceptApplicationId);
        }

        $applications = $query->with('approval_statuses')->get();
        $hasPending = false;
        $hasApproved = false;

        foreach ($applications as $application) {
            $status = $application->approval_statuses->isEmpty()
                ? 'pending'
                : $application->overallApprovalStatus();

            if ($status === 'pending') {
                $hasPending = true;
            } elseif ($status === 'approved') {
                $hasApproved = true;
            }
        }

        if ($hasPending || $hasApproved) {
            throw ValidationException::withMessages([
                'od_start_date_time' => match (true) {
                    $hasPending && $hasApproved => 'One or more selected employees have overlapping OD applications with pending and approved status.',
                    $hasApproved => 'One or more selected employees already have an approved OD application that overlaps the selected period.',
                    default => 'One or more selected employees already have a pending OD application that overlaps the selected period.',
                },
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
            ->with('od_approval_flow.approval_flow_details')
            ->whereIn('id', $userIds)
            ->get();

        if ($users->count() !== count(array_unique($userIds))) {
            throw ValidationException::withMessages([
                'users' => 'One or more selected employees could not be found.',
            ]);
        }

        if ($users->contains(static fn (User $user): bool => $user->od_approval_flow === null)) {
            throw ValidationException::withMessages([
                'users' => 'An OD approval flow must be assigned to every selected employee.',
            ]);
        }

        if ($users->contains(static fn (User $user): bool => $user->od_approval_flow->approval_flow_details->isEmpty())) {
            throw ValidationException::withMessages([
                'users' => 'The assigned OD approval flow has no approval levels.',
            ]);
        }

        return $users->pluck('od_approval_flow_id')
            ->map(static fn (mixed $flowId): int => (int) $flowId)
            ->unique()
            ->values()
            ->all();
    }
}
