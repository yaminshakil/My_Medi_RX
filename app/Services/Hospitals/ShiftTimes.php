<?php

namespace App\Services\Hospitals;

/**
 * Working hours that may run past midnight. An end at or before the start means
 * the shift ends the next day.
 */
class ShiftTimes
{
    public static function isOvernight(string $start, string $end): bool
    {
        return substr($end, 0, 5) <= substr($start, 0, 5);
    }

    /**
     * Whether two shifts share any time, in days counted from the same first day.
     *
     * @param  array{day: int, start: string, end: string}  $a
     * @param  array{day: int, start: string, end: string}  $b
     */
    public static function overlap(array $a, array $b): bool
    {
        [$startA, $endA] = self::minutes($a);
        [$startB, $endB] = self::minutes($b);

        return $startA < $endB && $endA > $startB;
    }

    /**
     * @param  array{day: int, start: string, end: string}  $shift
     * @return array{0: int, 1: int}
     */
    private static function minutes(array $shift): array
    {
        $at = fn (string $time): int => $shift['day'] * 1440 + (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
        $end = $at($shift['end']);

        return [$at($shift['start']), self::isOvernight($shift['start'], $shift['end']) ? $end + 1440 : $end];
    }
}
