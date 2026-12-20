<?php

namespace App\Models\Tenant;

use App\Traits\CUDby;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OutDutyApplication extends Model
{
    use CUDby;
    use SoftDeletes;

    public const IMPORT_EXPORT_COLUMNS = [
        'employee_codes',
        'od_start_date_time',
        'od_end_date_time',
        'reason',
        'approval_status',
    ];

    protected $table = 'out_duty_applications';

    protected $casts = [
        'od_start_date_time' => 'datetime',
        'od_end_date_time' => 'datetime',
        'created_by' => 'int',
        'updated_by' => 'int',
        'deleted_by' => 'int',
    ];

    protected $fillable = [
        'od_start_date_time',
        'od_end_date_time',
        'reason',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    public function Users()
    {
        return $this->belongsToMany(User::class, 'out_duty_application_users')
            ->withPivot('id')
            ->withTimestamps();
    }

    public function approval_status()
    {
        return $this->morphOne(ApprovalStatus::class, 'approvable');
    }

    public function approval_statuses()
    {
        return $this->morphMany(ApprovalStatus::class, 'approvable');
    }

    public function overallApprovalStatus(): string
    {
        $statuses = $this->relationLoaded('approval_statuses')
            ? $this->approval_statuses
            : $this->approval_statuses()->get();

        if ($statuses->isEmpty()) {
            return 'unknown';
        }

        if ($statuses->contains('approval_status', 'rejected')) {
            return 'rejected';
        }

        if ($statuses->contains(static fn (ApprovalStatus $status): bool => in_array(
            $status->approval_status,
            ['draft', 'pending'],
            true,
        ))) {
            return 'pending';
        }

        return $statuses->every(
            static fn (ApprovalStatus $status): bool => $status->approval_status === 'approved',
        ) ? 'approved' : 'unknown';
    }
}
