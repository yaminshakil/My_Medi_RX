@php
    $patient = $summary->patient;
    $person = fn ($user) => $user ? (trim($user->first_name.' '.$user->last_name) ?: $user->name) : null;
    $sections = [
        'Presenting complaints' => $summary->presenting_complaints,
        'Admission diagnosis' => $summary->admission_diagnosis,
        'Final diagnosis' => $summary->final_diagnosis,
        'Course in hospital and treatment' => $summary->hospital_course,
        'Procedures performed' => $summary->procedures,
        'Key investigations' => $summary->investigations,
    ];
    $medications = $summary->discharge_medications ?? [];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Discharge Summary · {{ $patient->name }}</title>
    <style>
        body { color: #172033; font-family: DejaVu Sans, sans-serif; font-size: 10.5px; line-height: 1.45; }
        h1 { color: #123b62; font-size: 18px; margin: 0; }
        h2 { border-bottom: 1px solid #dbe3ec; color: #123b62; font-size: 12px; margin: 16px 0 6px; padding-bottom: 3px; }
        .muted { color: #64748b; }
        .header { border-bottom: 2px solid #123b62; margin-bottom: 10px; padding-bottom: 8px; width: 100%; }
        .header td { vertical-align: top; }
        .hospital { font-size: 13px; font-weight: bold; }
        .draft { border: 2px solid #b45309; color: #b45309; display: inline-block; font-size: 11px; font-weight: bold; padding: 2px 8px; }
        .facts { border-collapse: collapse; width: 100%; }
        .facts td { border: 1px solid #dbe3ec; padding: 4px 6px; width: 25%; }
        .facts .label { background: #f5f8fb; color: #64748b; font-size: 9px; display: block; }
        .text { white-space: pre-line; }
        .meds { border-collapse: collapse; width: 100%; }
        .meds th, .meds td { border: 1px solid #dbe3ec; padding: 4px 6px; text-align: left; vertical-align: top; }
        .meds th { background: #eef4f8; }
        .signature { margin-top: 36px; width: 100%; }
        .signature td { width: 50%; vertical-align: bottom; }
        .line { border-top: 1px solid #172033; display: inline-block; padding-top: 3px; width: 220px; }
        .footer { color: #64748b; font-size: 8.5px; margin-top: 20px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <h1>Discharge Summary</h1>
                <div class="hospital">{{ $summary->hospital->hospital_name }}</div>
                <div class="muted">{{ collect([$summary->hospital->address ?? null, $summary->hospital->phone_number ?? null])->filter()->implode(' · ') }}</div>
            </td>
            <td style="text-align: right;">
                @if ($summary->isFinalized())
                    <div class="muted">Finalized {{ $summary->finalized_at?->format('d M Y H:i') }}</div>
                @else
                    <span class="draft">DRAFT – NOT FINAL</span>
                @endif
            </td>
        </tr>
    </table>

    <table class="facts">
        <tr>
            <td><span class="label">Patient</span>{{ $patient->name }}</td>
            <td><span class="label">Patient number</span>{{ $patient->patient_number }}</td>
            <td><span class="label">Age / sex</span>{{ $patient->date_of_birth ? $patient->date_of_birth->age.' y' : ($patient->getRawOriginal('age') ?: '—') }} / {{ $patient->gender ? ucfirst($patient->gender) : '—' }}</td>
            <td><span class="label">Phone</span>{{ $patient->phone ?: '—' }}</td>
        </tr>
        <tr>
            <td><span class="label">Admitted</span>{{ $summary->admission_date->format('d M Y') }}</td>
            <td><span class="label">Discharged</span>{{ $summary->discharge_date->format('d M Y') }}</td>
            <td><span class="label">Length of stay</span>{{ $summary->lengthOfStayDays() }} {{ \Illuminate\Support\Str::plural('day', $summary->lengthOfStayDays()) }}</td>
            <td><span class="label">Condition at discharge</span>{{ $summary->conditionLabel() }}</td>
        </tr>
        <tr>
            <td colspan="2"><span class="label">Attending doctor</span>{{ $person($summary->doctor) ?? '—' }}</td>
            <td><span class="label">Department</span>{{ $summary->department?->name ?? '—' }}</td>
            <td><span class="label">Ward / bed</span>{{ $summary->ward_bed ?: '—' }}</td>
        </tr>
    </table>

    @foreach ($sections as $title => $text)
        @if (filled($text))
            <h2>{{ $title }}</h2>
            <div class="text">{{ $text }}</div>
        @endif
    @endforeach

    <h2>Medicines on discharge</h2>
    @if (count($medications) === 0)
        <div class="muted">No medicines prescribed on discharge.</div>
    @else
        <table class="meds">
            <thead>
                <tr><th>#</th><th>Medicine</th><th>Dose</th><th>How often</th><th>For how long</th><th>Instructions</th></tr>
            </thead>
            <tbody>
                @foreach ($medications as $index => $medication)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $medication['name'] ?? '' }}</td>
                        <td>{{ $medication['dose'] ?? '' }}</td>
                        <td>{{ $medication['frequency'] ?? '' }}</td>
                        <td>{{ $medication['duration'] ?? '' }}</td>
                        <td>{{ $medication['instructions'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (filled($summary->follow_up_instructions) || $summary->follow_up_date)
        <h2>Follow-up</h2>
        @if ($summary->follow_up_date)
            <div><strong>Next visit:</strong> {{ $summary->follow_up_date->format('d M Y') }}</div>
        @endif
        @if (filled($summary->follow_up_instructions))
            <div class="text">{{ $summary->follow_up_instructions }}</div>
        @endif
    @endif

    <table class="signature">
        <tr>
            <td>&nbsp;</td>
            <td style="text-align: right;">
                <span class="line">{{ $person($summary->doctor) ?? 'Attending doctor' }}</span>
            </td>
        </tr>
    </table>

    <div class="footer">
        Generated {{ now()->format('d M Y H:i') }} from MediRx.
        @unless ($summary->isFinalized())
            This is a draft and is not valid as a discharge record until it is finalized.
        @endunless
    </div>
</body>
</html>
