<?php

namespace App\Services\Patients;

use App\Models\Patient;

/**
 * How regularly a patient takes their medicines.
 */
class AdherenceSummaryService
{
    /**
     * @return array{period_days: int, total_eligible_doses: int, taken: int, missed: int, skipped: int, adherence_percentage: float|null}
     */
    public function summary(Patient $patient, int $days = 30): array
    {
        $logs = $patient->medicationLogs()
            ->whereBetween('scheduled_at', [now()->subDays($days - 1)->startOfDay(), today()->endOfDay()])
            ->dueOrTaken()
            ->whereIn('status', ['taken', 'missed', 'skipped'])
            ->toBase()
            ->pluck('status')
            ->countBy();
        $taken = (int) $logs->get('taken', 0);
        $missed = (int) $logs->get('missed', 0);
        $total = $taken + $missed;

        return [
            'period_days'          => $days,
            'total_eligible_doses' => $total,
            'taken'                => $taken,
            'missed'               => $missed,
            'skipped'              => (int) $logs->get('skipped', 0),
            'adherence_percentage' => $total ? round(($taken / $total) * 100, 2) : null,
        ];
    }

    /**
     * Days in a row without a missed dose. Days with nothing due, or with
     * doses still open, neither add to the streak nor break it.
     *
     * @return array{current_streak_days: int, longest_streak_days: int}
     */
    public function streaks(Patient $patient): array
    {
        $days = $patient->medicationLogs()
            ->dueOrTaken()
            ->whereIn('status', ['taken', 'missed'])
            ->selectRaw("DATE(scheduled_at) as day, SUM(CASE WHEN status = 'missed' THEN 1 ELSE 0 END) as missed")
            ->groupByRaw('DATE(scheduled_at)')
            ->orderBy('day')
            ->toBase()
            ->pluck('missed', 'day');
        $longest = $current = 0;

        foreach ($days as $missed) {
            $current = (int) $missed > 0 ? 0 : $current + 1;
            $longest = max($longest, $current);
        }

        return ['current_streak_days' => $current, 'longest_streak_days' => $longest];
    }
}
