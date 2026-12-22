<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\Patients\AdherenceSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MedicationAdherenceController extends Controller
{
    public function __construct(private readonly AdherenceSummaryService $adherence) {}

    private function patient(Request $request): Patient
    {
        return Patient::where('user_id', $request->user()->id)
            ->firstOrFail();
    }

    public function summary(Request $request)
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'between:7,365'],
        ]);

        return response()->json($this->adherence->summary($this->patient($request), (int) ($data['days'] ?? 30)));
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

    public function streaks(Request $request)
    {
        return response()->json($this->adherence->streaks($this->patient($request)));
    }
}
