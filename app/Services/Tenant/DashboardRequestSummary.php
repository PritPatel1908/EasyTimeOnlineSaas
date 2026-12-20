<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\ApprovalStatusDetails;
use App\Models\Tenant\Coff;
use App\Models\Tenant\CoffApplication;
use App\Models\Tenant\LeaveApplication;
use App\Models\Tenant\ManualAttendanceApplication;
use App\Models\Tenant\ManualPunchApplication;
use App\Models\Tenant\OutDuty;
use App\Models\Tenant\OutDutyApplication;
use App\Models\Tenant\OvertimeApplication;
use App\Models\Tenant\Scopes\DataPolicyFilter;
use App\Models\Tenant\ShiftChangeApplication;
use App\Models\Tenant\ShortLeaveApplication;
use App\Models\Tenant\WeekOffChangeApplication;
use App\Models\Tenant\WeekOffSwapApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

final class DashboardRequestSummary
{
    /**
     * @param  array<int, string>  $visibleStatuses
     * @return array{counts: array<string, int>, latest: array<int, array{requestType: string, employees: string, status: string, date: string}>}
     */
    public function forUser(int $userId, array $visibleStatuses): array
    {
        $visibleStatuses = array_values(array_intersect(
            ['pending', 'approved', 'upcoming', 'rejected', 'cancelled'],
            $visibleStatuses,
        ));

        if ($visibleStatuses === []) {
            return ['counts' => [], 'latest' => []];
        }

        $approvals = [];
        foreach ($visibleStatuses as $status) {
            $approvals[$status] = match ($status) {
                'pending' => $this->requestApprovalsQuery(PendingApprovalQuery::forUser($userId))
                    ->get(),
                'approved' => $this->approvedApprovals($userId),
                'upcoming' => $this->upcomingApprovals($userId),
                'rejected' => $this->rejectedApprovals($userId),
                'cancelled' => $this->cancelledApprovals($userId),
            };
            $approvals[$status] = $this->uniqueRequests($approvals[$status]);
        }

        $latest = collect($approvals)
            ->flatMap(function (EloquentCollection $items, string $status): array {
                return $items->map(function (ApprovalStatusDetails $approval) use ($status): array {
                    $record = $approval->main_status?->approvable;
                    $date = $approval->updated_at ?? $approval->created_at ?? $approval->timestamp;

                    return [
                        'requestKey' => $approval->main_status->approvable_type.':'.$approval->main_status->approvable_id,
                        'requestType' => $record === null ? 'Request' : Str::headline(class_basename($record)),
                        'employees' => $this->employeeNames($record),
                        'status' => $status,
                        'date' => $date?->format('d M Y') ?? '—',
                        'sort' => $date?->getTimestamp() ?? 0,
                    ];
                })->all();
            })
            ->sortByDesc('sort')
            ->unique('requestKey')
            ->take(5)
            ->map(static function (array $item): array {
                unset($item['sort']);
                unset($item['requestKey']);

                return $item;
            })
            ->values()
            ->all();

        $counts = [];
        foreach ($approvals as $status => $items) {
            $counts[$status] = $items->count();
        }

        return ['counts' => $counts, 'latest' => $latest];
    }

    private function approvedApprovals(int $userId): EloquentCollection
    {
        return $this->requestApprovalsQuery($this->assignedApprovalsQuery($userId))
            ->where('approval_status_details.approval_status', 'approved')
            ->whereHas('main_status', function (Builder $query): void {
                $query->where('approval_status', 'approved')
                    ->whereIn('approvable_type', PendingApprovalQuery::APPROVABLE_TYPES);
            })
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('approval_statuses as other_statuses')
                    ->join('approval_statuses as current_status', 'current_status.approvable_id', '=', 'other_statuses.approvable_id')
                    ->whereColumn('current_status.approvable_type', 'other_statuses.approvable_type')
                    ->whereColumn('current_status.id', 'approval_status_details.approval_status_id')
                    ->where('other_statuses.approval_status', '!=', 'approved');
            })
            ->latest('approval_status_details.updated_at')
            ->get();
    }

    private function rejectedApprovals(int $userId): EloquentCollection
    {
        return $this->requestApprovalsQuery($this->assignedApprovalsQuery($userId))
            ->where('approval_status_details.approval_status', 'rejected')
            ->whereHas('main_status', function (Builder $query): void {
                $query->where('approval_status', 'rejected')
                    ->whereIn('approvable_type', PendingApprovalQuery::APPROVABLE_TYPES);
            })
            ->latest('approval_status_details.updated_at')
            ->get();
    }

    private function cancelledApprovals(int $userId): EloquentCollection
    {
        return $this->requestApprovalsQuery($this->assignedApprovalsQuery($userId))
            ->whereHas('main_status', function (Builder $query): void {
                $query->where('approval_status', 'cancelled')
                    ->whereIn('approvable_type', PendingApprovalQuery::APPROVABLE_TYPES);
            })
            ->latest('approval_status_details.updated_at')
            ->get();
    }

    private function upcomingApprovals(int $userId): EloquentCollection
    {
        return $this->requestApprovalsQuery($this->assignedApprovalsQuery($userId))
            ->with('main_status.approval_status_details')
            ->where('approval_status_details.approval_status', 'pending')
            ->whereHas('main_status', function (Builder $query): void {
                $query->where('approval_status', 'pending')
                    ->whereIn('approvable_type', PendingApprovalQuery::APPROVABLE_TYPES);
            })
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('approval_statuses as rejected_statuses')
                    ->join('approval_statuses as current_status', 'current_status.approvable_id', '=', 'rejected_statuses.approvable_id')
                    ->whereColumn('current_status.approvable_type', 'rejected_statuses.approvable_type')
                    ->whereColumn('current_status.id', 'approval_status_details.approval_status_id')
                    ->where('rejected_statuses.approval_status', 'rejected');
            })
            ->latest('approval_status_details.created_at')
            ->get()
            ->filter(fn (ApprovalStatusDetails $approval): bool => $this->isUpcoming($approval))
            ->values();
    }

    private function assignedApprovalsQuery(int $userId): Builder
    {
        return ApprovalStatusDetails::query()
            ->whereHas('approval_flow_detail.users', fn (Builder $query) => $query->whereKey($userId))
            ->whereHas('main_status', function (Builder $query): void {
                $query->whereIn('approvable_type', PendingApprovalQuery::APPROVABLE_TYPES);
            });
    }

    private function requestApprovalsQuery(Builder $query): Builder
    {
        $pendingEmployeeUsers = static fn ($relation) => $relation->withoutGlobalScope(DataPolicyFilter::class);

        return $query->with([
            'main_status.approvable' => function (MorphTo $morphTo) use ($pendingEmployeeUsers): void {
                $morphTo->morphWith([
                    LeaveApplication::class => ['users', 'leave_type', 'leave_reason'],
                    Coff::class => ['user'],
                    CoffApplication::class => ['user'],
                    ManualAttendanceApplication::class => ['Users'],
                    ManualPunchApplication::class => ['Users', 'user'],
                    OutDutyApplication::class => ['Users'],
                    OvertimeApplication::class => ['user'],
                    OutDuty::class => ['user'],
                    ShortLeaveApplication::class => ['user'],
                    ShiftChangeApplication::class => ['Users' => $pendingEmployeeUsers],
                    WeekOffChangeApplication::class => ['Users'],
                    WeekOffSwapApplication::class => ['Users'],
                ]);
            },
            'main_status.approval_status_details',
        ]);
    }

    /**
     * @param  EloquentCollection<int, ApprovalStatusDetails>  $approvals
     * @return EloquentCollection<int, ApprovalStatusDetails>
     */
    private function uniqueRequests(EloquentCollection $approvals): EloquentCollection
    {
        return $approvals
            ->unique(static fn (ApprovalStatusDetails $approval): string => (
                $approval->main_status->approvable_type.':'.$approval->main_status->approvable_id
            ))
            ->values();
    }

    private function isUpcoming(ApprovalStatusDetails $approval): bool
    {
        $approvalStatus = $approval->main_status;
        if ($approvalStatus?->approval_status !== 'pending' || $approval->approval_status !== 'pending') {
            return false;
        }

        $previousLevels = $approvalStatus->approval_status_details
            ->filter(fn (ApprovalStatusDetails $detail): bool => $detail->level < $approval->level);
        $currentLevel = $previousLevels->sortByDesc('level')->first();

        return $currentLevel?->approval_status === 'pending'
            && ! $previousLevels->contains(
                fn (ApprovalStatusDetails $detail): bool => $detail->level < $currentLevel->level
                    && $detail->approval_status !== 'approved',
            );
    }

    private function employeeNames(?object $record): string
    {
        if ($record === null) {
            return '—';
        }

        $employees = method_exists($record, 'Users')
            ? $record->Users
            : (method_exists($record, 'users')
                ? $record->users
                : (method_exists($record, 'user') ? $record->user : null));

        if ($employees instanceof EloquentCollection) {
            return $employees->map(
                fn ($user): string => $user->name.($user->code ? ' ('.$user->code.')' : ''),
            )->join(', ') ?: '—';
        }

        return $employees?->name
            ? $employees->name.($employees->code ? ' ('.$employees->code.')' : '')
            : '—';
    }
}
