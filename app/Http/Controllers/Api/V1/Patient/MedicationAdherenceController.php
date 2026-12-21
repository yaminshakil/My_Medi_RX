<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MedicationAdherenceController extends Controller
{
    private function patient(Request $request): Patient
    {
        return Patient::where('user_id', $request->user()->id)
            ->firstOrFail();
    }

    private function logs(Request $request, int $days = 30)
    {
        $from = now()->subDays($days - 1)->startOfDay();

        return $this->patient($request)
            ->medicationLogs()
            ->whereBetween('scheduled_at', [$from, today()->endOfDay()])
            ->dueOrTaken()
            ->whereIn('status', ['taken', 'missed', 'skipped'])
            ->get();
    }

    public function summary(Request $request)
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'between:7,365'],
        ]);

        $logs = $this->logs($request, $data['days'] ?? 30);
        $eligible = $logs->whereIn('status', ['taken', 'missed']);
        $taken = $eligible->where('status', 'taken')->count();
        $total = $eligible->count();

        return response()->json([
            'period_days'          => $data['days'] ?? 30,
            'total_eligible_doses' => $total,
            'taken'                => $taken,
            'missed'               => $eligible->where('status', 'missed')->count(),
            'skipped'              => $logs->where('status', 'skipped')->count(),
            'adherence_percentage' => $total
                ? round(($taken / $total) * 100, 2)
                : null,
        ]);
    }

    public function calendar(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse(
            $data['from'] ?? now()->subDays(29)->toDateString()
        )->startOfDay();

        $to = Carbon::parse(
            $data['to'] ?? now()->toDateString()
        )->endOfDay();

        abort_if(
            $from->diffInDays($to) > 365,
            422,
            'Calendar range cannot exceed 366 days.'
        );

        $logs = $this->patient($request)->medicationLogs()
            ->whereBetween('scheduled_at', [$from, $to])
            ->get()
            ->groupBy(fn ($log) => $log->scheduled_at->toDateString());

        $days = [];

        for ($date = $from->copy(); $date <= $to; $date->addDay()) {
            $items = $logs->get($date->toDateString(), collect());
            $eligible = $items->whereIn('status', ['taken', 'missed']);
            $total = $eligible->count();
            $taken = $eligible->where('status', 'taken')->count();

            $days[] = [
                'date'                 => $date->toDateString(),
                'total'                => $total,
                'taken'                => $taken,
                'missed'               => $eligible->where('status', 'missed')->count(),
                'adherence_percentage' => $total
                    ? round(($taken / $total) * 100, 2)
                    : null,
            ];
        }

        return response()->json(['data' => $days]);
    }

    /**
     * Days in a row without a missed dose. Days with nothing due, or with
     * doses still open, neither add to the streak nor break it.
     */
    public function streaks(Request $request)
    {
        $days = $this->patient($request)->medicationLogs()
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

        return response()->json([
            'current_streak_days' => $current,
            'longest_streak_days' => $longest,
        ]);
    }
}
