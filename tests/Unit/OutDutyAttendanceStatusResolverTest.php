<?php

namespace Tests\Unit;

use App\Services\Tenant\OutDutyAttendanceStatusResolver;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class OutDutyAttendanceStatusResolverTest extends TestCase
{
    public function test_second_half_out_duty_with_first_half_work_resolves_to_pod(): void
    {
        $result = (new OutDutyAttendanceStatusResolver)->resolve(
            $this->shiftPeriods(),
            [[Carbon::parse('2026-12-20 14:00'), Carbon::parse('2026-12-20 18:00')]],
            true,
            false,
        );

        $this->assertSame('POD', $result['code']);
        $this->assertSame(1.0, $result['day_count']);
        $this->assertFalse($result['is_half_day']);
        $this->assertFalse($result['is_absent']);
    }

    public function test_first_half_out_duty_with_second_half_work_resolves_to_odp(): void
    {
        $result = (new OutDutyAttendanceStatusResolver)->resolve(
            $this->shiftPeriods(),
            [[Carbon::parse('2026-12-20 09:00'), Carbon::parse('2026-12-20 13:00')]],
            false,
            true,
        );

        $this->assertSame('ODP', $result['code']);
        $this->assertSame(1.0, $result['day_count']);
        $this->assertFalse($result['is_half_day']);
        $this->assertFalse($result['is_absent']);
    }

    /**
     * @return array{first: array{0: Carbon, 1: Carbon}, second: array{0: Carbon, 1: Carbon}}
     */
    private function shiftPeriods(): array
    {
        return [
            'first' => [Carbon::parse('2026-12-20 09:00'), Carbon::parse('2026-12-20 13:00')],
            'second' => [Carbon::parse('2026-12-20 14:00'), Carbon::parse('2026-12-20 18:00')],
        ];
    }
}
