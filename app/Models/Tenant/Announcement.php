<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models\Tenant;

use App\Models\Tenant\Scopes\DataPolicyFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Announcement extends Model
{
    use SoftDeletes;

    protected $table = 'announcements';

    protected $casts = [
        'from_date' => 'datetime',
        'to_date' => 'datetime',
        'user_id' => 'int',
    ];

    protected $fillable = [
        'from_date',
        'to_date',
        'message',
        'attachment',
        'user_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function departments()
    {
        return $this->belongsToMany(Department::class, 'announcement_department')
            ->withPivot('id')
            ->withTimestamps();
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        $departmentIds = self::visibleDepartmentIdsFor($user);

        if ($departmentIds === null) {
            return $query;
        }

        if ($departmentIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('departments', function (Builder $departmentQuery) use ($departmentIds): void {
            $departmentQuery
                ->withoutGlobalScopes([DataPolicyFilter::class])
                ->whereIn('departments.id', $departmentIds);
        });
    }

    /**
     * A null result means the user may see announcements for every department.
     *
     * @return array<int, int>|null
     */
    public static function visibleDepartmentIdsFor(?User $user): ?array
    {
        if ($user === null || (int) $user->getAuthIdentifier() === 1 || $user->hasRole('super_admin')) {
            return null;
        }

        $policy = $user->data_policy()->first();

        if ($policy === null) {
            return null;
        }

        if ($policy->self_only) {
            $departmentIds = $user->department_id;
            $departmentIds = is_array($departmentIds) ? $departmentIds : ($departmentIds === null ? [] : [$departmentIds]);
        } elseif ($policy->all_departments) {
            return null;
        } else {
            $departmentIds = $policy->departments()
                ->withoutGlobalScopes([DataPolicyFilter::class])
                ->pluck('departments.id')
                ->all();
        }

        return array_values(array_unique(array_map('intval', array_filter(
            $departmentIds,
            static fn ($departmentId): bool => is_numeric($departmentId),
        ))));
    }
}
