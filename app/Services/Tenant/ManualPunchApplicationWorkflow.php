<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Jobs\Tenant\CreateManualPunchApplicationApprovals;
use App\Models\Tenant\ManualPunchApplication;
use App\Models\Tenant\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualPunchApplicationWorkflow
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $userIds
     * @return Collection<int, ManualPunchApplication>
     */
    public function create(array $payload, array $userIds, int $actorId): Collection
    {
        return DB::transaction(function () use ($payload, $userIds, $actorId): Collection {
            $this->lockUsers($userIds);
            $groups = $this->usersByApprovalFlow($userIds);
            $this->ensureNoActiveDuplicate($payload, $groups);
            $application = ManualPunchApplication::query()->create($payload + [
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
            $application->Users()->sync($userIds);
            CreateManualPunchApplicationApprovals::dispatch(
                (int) $application->id,
                array_map('intval', array_keys($groups)),
                $actorId,
            )->onConnection('database_tenant')->onQueue('processing')->afterCommit();

            return new Collection([$application]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $userIds
     */
    public function update(ManualPunchApplication $application, array $payload, array $userIds, int $actorId): void
    {
        DB::transaction(function () use ($application, $payload, $userIds, $actorId): void {
            $this->lockUsers($userIds);
            $groups = $this->usersByApprovalFlow($userIds);
            $this->ensureNoActiveDuplicate($payload, $groups, (int) $application->id);
            $application->update($payload + ['updated_by' => $actorId]);
            $application->Users()->sync($userIds);
            CreateManualPunchApplicationApprovals::dispatch(
                (int) $application->id,
                array_map('intval', array_keys($groups)),
                $actorId,
            )->onConnection('database_tenant')->onQueue('processing')->afterCommit();
        });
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
     * @param  array<int, Collection<int, User>>  $groups
     */
    private function ensureNoActiveDuplicate(
        array $payload,
        array $groups,
        ?int $exceptApplicationId = null,
    ): void {
        $duplicateStatuses = collect();

        foreach ($groups as $approvalFlowId => $users) {
            $query = ManualPunchApplication::query()
                ->where('punch_type', $payload['punch_type'])
                ->whereDate('punch_date', $payload['punch_date'])
                ->whereHas('Users', static function ($query) use ($users): void {
                    $query->whereIn('users.id', $users->modelKeys());
                })
                ->with(['approval_statuses' => static function ($query) use ($approvalFlowId): void {
                    $query
                        ->where('approval_flow_id', $approvalFlowId)
                        ->whereIn('approval_status', ['pending', 'approved']);
                }])
                ->whereHas('approval_statuses', static function ($query) use ($approvalFlowId): void {
                    $query
                        ->where('approval_flow_id', $approvalFlowId)
                        ->whereIn('approval_status', ['pending', 'approved']);
                });

            if ($exceptApplicationId !== null) {
                $query->whereKeyNot($exceptApplicationId);
            }

            $duplicateStatuses = $duplicateStatuses->merge(
                $query->get()->flatMap(
                    static fn (ManualPunchApplication $application) => $application->approval_statuses->pluck('approval_status'),
                ),
            );
        }

        $hasPending = $duplicateStatuses->contains('pending');
        $hasApproved = $duplicateStatuses->contains('approved');
        if ($hasPending || $hasApproved) {
            $message = match (true) {
                $hasPending && $hasApproved => 'One or more selected employees already have a pending or approved application for this punch type and date.',
                $hasApproved => 'A punch application for this type and date has already been approved for one or more selected employees.',
                default => 'A punch application for this type and date is already pending approval for one or more selected employees.',
            };

            throw ValidationException::withMessages([
                'users' => $message,
            ]);
        }
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, Collection<int, User>>
     */
    private function usersByApprovalFlow(array $userIds): array
    {
        $users = User::query()
            ->with('manual_punch_approval_flow.approval_flow_details')
            ->whereIn('id', $userIds)
            ->get();

        if ($users->count() !== count(array_unique($userIds))) {
            throw ValidationException::withMessages([
                'users' => 'One or more selected employees could not be found.',
            ]);
        }

        $missingFlow = $users->filter(
            static fn (User $user): bool => $user->manual_punch_approval_flow === null,
        );
        if ($missingFlow->isNotEmpty()) {
            throw ValidationException::withMessages([
                'users' => 'A manual punch approval flow must be assigned to every selected employee.',
            ]);
        }

        $missingDetails = $users->filter(
            static fn (User $user): bool => $user->manual_punch_approval_flow->approval_flow_details->isEmpty(),
        );
        if ($missingDetails->isNotEmpty()) {
            throw ValidationException::withMessages([
                'users' => 'The assigned manual punch approval flow has no approval levels.',
            ]);
        }

        return $users->groupBy(
            static fn (User $user): int => (int) $user->manual_punch_approval_flow_id,
        )->all();
    }
}
