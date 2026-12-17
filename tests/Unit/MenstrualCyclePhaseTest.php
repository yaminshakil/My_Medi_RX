<?php

namespace Tests\Unit;

use App\Models\MenstrualCycleProfile;
use App\Services\MenstrualCycle\MenstrualCycleService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MenstrualCyclePhaseTest extends TestCase
{
    /**
     * A 28-day cycle with a 5-day period that started on 1 November:
     * ovulation is estimated on day 15.
     *
     * @return array<string, array{0: string, 1: int, 2: string}>
     */
    public static function cycleDays(): array
    {
        return [
            'first period day'        => ['2026-11-01', 1, 'Menstrual Phase'],
            'last period day'         => ['2026-11-05', 5, 'Menstrual Phase'],
            'day after the period'    => ['2026-11-06', 6, 'Follicular Phase'],
            'early follicular'        => ['2026-11-08', 8, 'Follicular Phase'],
            'day before ovulation'    => ['2026-11-14', 14, 'Follicular Phase'],
            'ovulation day'           => ['2026-11-15', 15, 'Ovulation Phase'],
            'day after ovulation'     => ['2026-11-16', 16, 'Ovulation Phase'],
            'luteal'                  => ['2026-11-20', 20, 'Luteal Phase'],
            'last day of the cycle'   => ['2026-11-28', 28, 'Luteal Phase'],
            'first day of next cycle' => ['2026-11-29', 1, 'Menstrual Phase'],
        ];
    }

    #[DataProvider('cycleDays')]
    public function test_each_cycle_day_gets_the_right_phase(string $today, int $expectedDay, string $expectedPhase): void
    {
        $profile = new MenstrualCycleProfile([
            'last_period_start' => '2026-11-01',
            'cycle_length'      => 28,
            'period_length'     => 5,
            'is_active'         => true,
        ]);

        $status = (new MenstrualCycleService)->getStatus($profile, Carbon::parse($today));

        $this->assertSame($expectedDay, $status['currentCycleDay']);
        $this->assertSame($expectedPhase, $status['phase']);
    }
}
