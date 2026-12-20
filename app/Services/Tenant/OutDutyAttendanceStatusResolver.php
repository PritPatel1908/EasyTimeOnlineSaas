<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use Illuminate\Support\Carbon;

class OutDutyAttendanceStatusResolver
{
    /**
     * @param  array{first: array{0: Carbon, 1: Carbon}, second: array{0: Carbon, 1: Carbon}}  $shiftPeriods
     * @param  array<int, array{0: Carbon, 1: Carbon}>  $outDutyPeriods
     * @return array{code: string, day_count: float, is_half_day: bool, is_absent: bool}|null
     */
    public function resolve(
        array $shiftPeriods,
        array $outDutyPeriods,
        bool $firstHalfWorked,
        bool $secondHalfWorked,
    ): ?array {
        $outDutyFirstHalf = $this->covers($outDutyPeriods, $shiftPeriods['first']);
        $outDutySecondHalf = $this->covers($outDutyPeriods, $shiftPeriods['second']);

        if ($outDutyFirstHalf && $outDutySecondHalf) {
            return [
                'code' => 'OD',
                'day_count' => 1.0,
                'is_half_day' => false,
                'is_absent' => false,
            ];
        }

        if ($outDutyFirstHalf) {
            $isAbsent = ! $secondHalfWorked;

            return [
                'code' => $isAbsent ? 'ODA' : 'ODP',
                'day_count' => $isAbsent ? 0.5 : 1.0,
                'is_half_day' => $isAbsent,
                'is_absent' => $isAbsent,
            ];
        }

        if ($outDutySecondHalf) {
            $isAbsent = ! $firstHalfWorked;

            return [
                'code' => $isAbsent ? 'AOD' : 'POD',
                'day_count' => $isAbsent ? 0.5 : 1.0,
                'is_half_day' => $isAbsent,
                'is_absent' => $isAbsent,
            ];
        }

        return null;
    }

    /**
     * @param  array<int, array{0: Carbon, 1: Carbon}>  $intervals
     * @param  array{0: Carbon, 1: Carbon}  $period
     */
    private function covers(array $intervals, array $period): bool
    {
        usort(
            $intervals,
            static fn (array $left, array $right): int => $left[0]->getTimestamp() <=> $right[0]->getTimestamp(),
        );
        $coveredUntil = $period[0]->copy();

        foreach ($intervals as [$start, $end]) {
            if ($end->lessThanOrEqualTo($coveredUntil)) {
                continue;
            }

            if ($start->greaterThan($coveredUntil)) {
                return false;
            }

            $coveredUntil = $end->copy();
            if ($coveredUntil->greaterThanOrEqualTo($period[1])) {
                return true;
            }
        }

        return false;
    }
}
