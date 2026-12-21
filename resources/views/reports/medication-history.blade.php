<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Health report - {{ $patient->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm; }
        body { font-family: "DejaVu Sans", "Noto Sans Bengali", "Nirmala UI", sans-serif; font-size: 10px; line-height: 1.45; color: #1f2937; }
        h1 { font-size: 18px; margin: 0; color: #0f4c81; }
        h2 { font-size: 13px; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #0f4c81; color: #0f4c81; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eef4fa; }
        th, td { border: 1px solid #d5dde6; padding: 5px 6px; text-align: left; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .plain td { border: 0; padding: 2px 0; }
        .muted { color: #64748b; }
        .block { margin-bottom: 10px; }
        .summary td { text-align: center; font-size: 11px; }
        .summary strong { font-size: 15px; display: block; }
        @media screen { body { max-width: 800px; margin: 24px auto; padding: 0 16px; font-size: 13px; background: #fff; } }
    </style>
</head>
<body>
    @php
        $finished = $logs->whereIn('status', ['taken', 'missed']);
        $taken = $logs->where('status', 'taken')->count();
        $period = $from || $to
            ? ($from?->format('j M Y') ?? 'the start').' to '.($to?->format('j M Y') ?? 'today')
            : 'All records';
    @endphp

    <h1>Health report</h1>
    <table class="plain">
        <tr>
            <td><strong>{{ $patient->name }}</strong> ({{ $patient->patient_number }})</td>
            <td style="text-align: right">{{ $period }}</td>
        </tr>
        <tr>
            <td class="muted">
                Born {{ $patient->date_of_birth?->format('j M Y') ?? 'not given' }}
                @if ($patient->gender) &middot; {{ ucfirst($patient->gender) }} @endif
                @if ($patient->blood_group) &middot; Blood group {{ $patient->blood_group }} @endif
            </td>
            <td class="muted" style="text-align: right">Made on {{ now()->format('j M Y, h:i A') }}</td>
        </tr>
    </table>

    <h2>Prescriptions</h2>
    @forelse ($prescriptions as $prescription)
        <div class="block">
            <p style="margin: 6px 0 4px">
                <strong>{{ $prescription->created_at->format('j M Y') }}</strong>
                &middot; {{ $prescription->doctor?->name ?? 'Doctor not recorded' }}
                &middot; <span class="muted">{{ $prescription->prescription_number }}</span>
                @if (is_string($prescription->diagnosis) && $prescription->diagnosis !== '')
                    <br>Diagnosis: {{ $prescription->diagnosis }}
                @endif
            </p>
            <table>
                <thead><tr><th>Medicine</th><th>Strength</th><th>Dose</th><th>For</th><th>Advice</th></tr></thead>
                <tbody>
                    @foreach ($prescription->medications as $item)
                        <tr>
                            <td>{{ $item->medicine?->brand_name ?? '-' }}</td>
                            <td>{{ $item->strength }}</td>
                            <td>{{ $item->dosage }}</td>
                            <td>{{ $item->duration }}</td>
                            <td>{{ $item->advice }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p class="muted">No prescriptions in this period.</p>
    @endforelse

    <h2>Medicines</h2>
    @if ($medicines->isEmpty())
        <p class="muted">No medicines added.</p>
    @else
        <table>
            <thead><tr><th>Medicine</th><th>Times</th><th>From</th><th>To</th><th>Status</th></tr></thead>
            <tbody>
                @foreach ($medicines as $medicine)
                    <tr>
                        <td>{{ $medicine->medicine_name }} {{ $medicine->strength }}</td>
                        <td>
                            {{ $medicine->schedules->where('is_active', true)->sortBy('scheduled_time')
                                ->map(fn ($time) => date('h:i A', strtotime($time->scheduled_time)).' ('.(float) $time->dose_amount.' '.$time->dose_unit.')')
                                ->implode(', ') ?: '-' }}
                        </td>
                        <td>{{ $medicine->start_date?->format('j M Y') }}</td>
                        <td>{{ $medicine->end_date?->format('j M Y') ?? 'Ongoing' }}</td>
                        <td>{{ ucfirst($medicine->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Dose history</h2>
    @if ($logs->isEmpty())
        <p class="muted">No doses in this period.</p>
    @else
        <table class="summary" style="margin-bottom: 8px">
            <tr>
                <td><strong>{{ $taken }}</strong>Taken</td>
                <td><strong>{{ $logs->where('status', 'missed')->count() }}</strong>Missed</td>
                <td><strong>{{ $logs->where('status', 'skipped')->count() }}</strong>Skipped</td>
                <td><strong>{{ $finished->isEmpty() ? '-' : round($taken / $finished->count() * 100).'%' }}</strong>Taken on schedule</td>
            </tr>
        </table>
        <table>
            <thead><tr><th>Medicine</th><th>Due</th><th>Status</th><th>Taken at</th></tr></thead>
            <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td>{{ $log->medication?->medicine_name }} {{ $log->medication?->strength }}</td>
                        <td>{{ $log->scheduled_at?->format('j M Y, h:i A') }}</td>
                        <td>{{ ucfirst($log->status) }}</td>
                        <td>{{ $log->taken_at?->format('j M Y, h:i A') ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Vaccinations given</h2>
    @if ($vaccinations->isEmpty())
        <p class="muted">No vaccinations recorded.</p>
    @else
        <table>
            <thead><tr><th>Vaccine</th><th>Dose</th><th>For</th><th>Given on</th></tr></thead>
            <tbody>
                @foreach ($vaccinations as $record)
                    <tr>
                        <td>{{ $record->vaccine?->name }}</td>
                        <td>{{ $record->dose_number }}</td>
                        <td>{{ $record->child?->name ?? $patient->name }}</td>
                        <td>{{ $record->administered_at->format('j M Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($printable)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</body>
</html>
