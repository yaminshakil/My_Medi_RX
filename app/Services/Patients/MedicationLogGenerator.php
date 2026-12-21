<?php

namespace App\Services\Patients;

use App\Models\MedicationLog;
use App\Models\MedicationSchedule;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class MedicationLogGenerator
{
    private const DAYS_AHEAD = 7;

    /**
     * Creates the coming week's doses. Safe to repeat: doses that exist are left alone.
     */
    public function generateUpcoming(MedicationSchedule $schedule): void
    {
        $schedule->loadMissing('medication');

        if (! $schedule->is_active || $schedule->medication?->status !== 'active') {
            return;
        }

        $this->generate(
            $schedule,
            now()->toDateString(),
            now()->addDays(self::DAYS_AHEAD - 1)->toDateString()
        );
    }

    /**
     * Replaces the doses still to come after a schedule or its medicine changed.
     */
    public function refresh(MedicationSchedule $schedule): void
    {
        $schedule->logs()
            ->where('status', 'upcoming')
            ->where('scheduled_at', '>', now())
            ->delete();

        $this->generateUpcoming($schedule);
    }

    /**
     * Doses due before now are not created: they could only ever count as missed.
     */
    public function generate(
        MedicationSchedule $schedule,
        string $from,
        string $to
    ): void {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        if ($schedule->start_date) {
            $start = $start->max($schedule->start_date->copy()->startOfDay());
        }

        foreach ([$schedule->end_date, $schedule->medication->end_date] as $endDate) {
            if ($endDate) {
                $end = $end->min($endDate->copy()->startOfDay());
            }
        }

        if ($start->gt($end)) {
            return;
        }

        // Sunday may be given as 0 or as ISO 7.
        $daysOfWeek = array_map(fn ($day): int => (int) $day % 7, $schedule->days_of_week ?? []);
        $rows = [];

        foreach (CarbonPeriod::create($start, $end) as $date) {
            if ($daysOfWeek !== [] && ! in_array($date->dayOfWeek, $daysOfWeek, true)) {
                continue;
            }

            $scheduledAt = $date->copy()->setTimeFromTimeString($schedule->scheduled_time);

            if ($scheduledAt->isPast()) {
                continue;
            }

            $rows[] = [
                'medication_schedule_id' => $schedule->id,
                'scheduled_at'           => $scheduledAt->toDateTimeString(),
                'patient_id'             => $schedule->medication->patient_id,
                'patient_medication_id'  => $schedule->patient_medication_id,
                'scheduled_date'         => $date->toDateString(),
                'status'                 => 'upcoming',
                'created_at'             => now(),
                'updated_at'             => now(),
            ];
        }

        MedicationLog::query()->insertOrIgnore($rows);
    }
}
