@php
    $rate = fn ($value) => $value === null ? '—' : $value.'%';
    $summary = $report['summary'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Hospital Report · {{ $report['hospital']['name'] }}</title>
    @if ($print)
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600&display=swap">
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
    <style>
        body { color: #172033; font-family: {!! $print ? "'Noto Sans Bengali', 'Nirmala UI', sans-serif" : 'DejaVu Sans, sans-serif' !!}; font-size: 10px; }
        h1, h2 { color: #123b62; }
        h1 { margin-bottom: 2px; }
        h2 { font-size: 13px; margin: 20px 0 6px; }
        .muted { color: #64748b; }
        .metrics { border-collapse: collapse; width: 100%; }
        .metrics th, .metrics td { border: 1px solid #dbe3ec; padding: 5px 6px; text-align: left; }
        .metrics th { background: #eef4f8; }
        .metrics td.num, .metrics th.num { text-align: right; }
        .cards { border-collapse: separate; border-spacing: 6px 0; margin: 10px -6px 0; width: calc(100% + 12px); }
        .cards td { background: #f5f8fb; border: 1px solid #dbe3ec; border-radius: 4px; padding: 8px; width: 16%; }
        .cards .value { color: #123b62; display: block; font-size: 16px; font-weight: bold; margin-top: 2px; }
        .note { color: #64748b; font-size: 9px; margin-top: 18px; }
    </style>
</head>
<body>
    <h1>Hospital Report</h1>
    <div>{{ $report['hospital']['name'] }}</div>
    <div class="muted">
        {{ \Carbon\Carbon::parse($report['period']['from'])->format('d M Y') }} to {{ \Carbon\Carbon::parse($report['period']['to'])->format('d M Y') }}
        ({{ $report['period']['days'] }} days) · Generated {{ now()->format('d M Y H:i') }}
    </div>

    <table class="cards">
        <tr>
            <td>Appointments<span class="value">{{ $summary['appointments'] }}</span></td>
            <td>Completed visits<span class="value">{{ $summary['completed'] }}</span>{{ $summary['walk_ins'] }} walk-ins</td>
            <td>Unique patients<span class="value">{{ $summary['unique_patients'] }}</span></td>
            <td>New patients<span class="value">{{ $summary['new_patients'] }}</span></td>
            <td>Fulfilment rate<span class="value">{{ $rate($summary['fulfilment_rate']) }}</span></td>
            <td>No-show rate<span class="value">{{ $rate($summary['no_show_rate']) }}</span></td>
        </tr>
    </table>

    <h2>Patient visits and appointments by {{ $report['period']['group_by'] === 'month' ? 'month' : 'day' }}</h2>
    <table class="metrics">
        <thead>
            <tr>
                <th>{{ $report['period']['group_by'] === 'month' ? 'Month' : 'Date' }}</th>
                <th class="num">Appointments</th>
                <th class="num">Completed visits</th>
                <th class="num">Unique patients</th>
                <th class="num">Cancelled</th>
                <th class="num">No-shows</th>
                <th class="num">Fulfilment rate</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['trend'] as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="num">{{ $row['appointments'] }}</td>
                    <td class="num">{{ $row['completed'] }}</td>
                    <td class="num">{{ $row['unique_patients'] }}</td>
                    <td class="num">{{ $row['cancelled'] }}</td>
                    <td class="num">{{ $row['absent'] }}</td>
                    <td class="num">{{ $rate($row['fulfilment_rate']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Doctor workload</h2>
    <table class="metrics">
        <thead>
            <tr>
                <th>Doctor</th>
                <th>Departments</th>
                <th class="num">Appointments</th>
                <th class="num">Consultations</th>
                <th class="num">Unique patients</th>
                <th class="num">Prescriptions</th>
                <th class="num">Cancelled</th>
                <th class="num">No-shows</th>
                <th class="num">Fulfilment rate</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['doctors'] as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['departments'] ?? '—' }}</td>
                    <td class="num">{{ $row['appointments'] }}</td>
                    <td class="num">{{ $row['completed'] }}</td>
                    <td class="num">{{ $row['unique_patients'] }}</td>
                    <td class="num">{{ $row['prescriptions'] }}</td>
                    <td class="num">{{ $row['cancelled'] }}</td>
                    <td class="num">{{ $row['absent'] }}</td>
                    <td class="num">{{ $rate($row['fulfilment_rate']) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">No doctors are linked to this hospital yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Department utilization</h2>
    <table class="metrics">
        <thead>
            <tr>
                <th>Department</th>
                <th class="num">Doctors</th>
                <th class="num">Appointments</th>
                <th class="num">Completed visits</th>
                <th class="num">Share of visits</th>
                <th class="num">Rostered shifts</th>
                <th class="num">Rostered hours</th>
                <th class="num">Visits per shift</th>
                <th class="num">Fulfilment rate</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['departments'] as $row)
                <tr>
                    <td>{{ $row['name'] }}@if ($row['code']) ({{ $row['code'] }})@endif</td>
                    <td class="num">{{ $row['doctors'] ?? '—' }}</td>
                    <td class="num">{{ $row['appointments'] }}</td>
                    <td class="num">{{ $row['completed'] }}</td>
                    <td class="num">{{ $rate($row['share_of_visits']) }}</td>
                    <td class="num">{{ $row['rostered_shifts'] }}</td>
                    <td class="num">{{ $row['rostered_hours'] }}</td>
                    <td class="num">{{ $row['visits_per_shift'] ?? '—' }}</td>
                    <td class="num">{{ $rate($row['fulfilment_rate']) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">This hospital has no departments yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Blood bank</h2>
    <table class="metrics">
        <thead>
            <tr>
                <th>Blood group</th>
                <th>Component</th>
                <th class="num">In stock now</th>
                <th class="num">Collected</th>
                <th class="num">Issued</th>
                <th class="num">Discarded</th>
                <th class="num">Expired</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['blood'] as $row)
                <tr>
                    <td>{{ $row['group'] }}</td>
                    <td>{{ $row['component'] }}</td>
                    <td class="num">{{ $row['in_stock'] }}</td>
                    <td class="num">{{ $row['collected'] }}</td>
                    <td class="num">{{ $row['issued'] }}</td>
                    <td class="num">{{ $row['discarded'] }}</td>
                    <td class="num">{{ $row['expired'] }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">No blood units in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Doctor attendance</h2>
    <table class="metrics">
        <thead>
            <tr>
                <th>Doctor</th>
                <th class="num">Days</th>
                <th class="num">Check-ins</th>
                <th class="num">Hours</th>
                <th class="num">Not checked out</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['attendance'] as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ $row['days'] }}</td>
                    <td class="num">{{ $row['visits'] }}</td>
                    <td class="num">{{ $row['hours'] }}</td>
                    <td class="num">{{ $row['open'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No check-ins in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="note">
        A visit is a completed appointment, or a walk-in the doctor has seen. Fulfilment rate = completed appointments ÷ (completed + cancelled + no-shows), without walk-ins; appointments still pending or confirmed are left out.
        An appointment counts toward the department the doctor was rostered in that day, otherwise the doctor's first department at this hospital.
    </p>
</body>
</html>
