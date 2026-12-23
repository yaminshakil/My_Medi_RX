<!DOCTYPE html>
@php
    $t = fn (string $english, string $bangla): string => $isBangla ? $bangla : $english;
    $onDate = fn ($date): string => $date ? \Illuminate\Support\Carbon::parse($date)->locale($isBangla ? 'bn' : 'en')->translatedFormat('d M Y') : '—';
    $vital = $patient->vitals->first();
    $counted = (int) ($doses['taken'] ?? 0) + (int) ($doses['missed'] ?? 0);
    $age = $patient->age;
@endphp
<html lang="{{ $isBangla ? 'bn' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $t('Clinical summary', 'চিকিৎসার সারসংক্ষেপ') }} – {{ $patient->patient_number }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600&display=swap">
    <style>
        body { color: #172033; font-family: 'Noto Sans Bengali', 'Nirmala UI', sans-serif; font-size: 13px; line-height: 1.5; margin: 24px auto; max-width: 820px; padding: 0 16px; }
        h1 { color: #123b62; font-size: 22px; margin: 0; }
        h2 { border-bottom: 1px solid #dbe3ec; color: #123b62; font-size: 15px; margin: 22px 0 8px; padding-bottom: 4px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #dbe3ec; padding: 6px; text-align: left; vertical-align: top; }
        th { background: #eef4f8; }
        tr { break-inside: avoid; }
        .muted { color: #56647a; }
        .facts { display: flex; flex-wrap: wrap; gap: 4px 20px; margin: 10px 0 0; }
        button { background: #123b62; border: 0; border-radius: 6px; color: #fff; cursor: pointer; font: inherit; margin-bottom: 16px; padding: 8px 16px; }
        @media print { button { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <button type="button" onclick="window.print()">{{ $t('Print or save as PDF', 'প্রিন্ট বা পিডিএফ করুন') }}</button>

    <h1>{{ $t('Clinical summary', 'চিকিৎসার সারসংক্ষেপ') }}</h1>
    <p class="muted">{{ $t('Prepared', 'তৈরি') }} {{ $onDate(now()) }} · {{ $viewer->name }}</p>
    <p class="facts">
        <span>{{ $t('Name', 'নাম') }}: <strong>{{ $patient->name }}</strong></span>
        <span>{{ $t('ID', 'আইডি') }}: <strong>{{ $patient->patient_number }}</strong></span>
        <span>{{ $t('Age', 'বয়স') }}: <strong>{{ $age instanceof \DateInterval ? $age->format($t('%y years', '%y বছর')) : '—' }}</strong></span>
        <span>{{ $t('Gender', 'লিঙ্গ') }}: <strong>{{ ['male' => $t('Male', 'পুরুষ'), 'female' => $t('Female', 'মহিলা')][strtolower((string) $patient->gender)] ?? ($patient->gender ?: '—') }}</strong></span>
        <span>{{ $t('Blood group', 'রক্তের গ্রুপ') }}: <strong>{{ $patient->blood_group ?: '—' }}</strong></span>
        <span>{{ $t('Mobile', 'মোবাইল') }}: <strong>{{ $patient->phone ?: '—' }}</strong></span>
    </p>

    @if ($vital)
        <h2>{{ $t('Latest measurements', 'সর্বশেষ শারীরিক মাপ') }} ({{ $onDate($vital->created_at) }})</h2>
        <p class="facts">
            @foreach ([
                $t('Blood pressure', 'রক্তচাপ') => $vital->blood_pressure, $t('Heart rate', 'হৃৎস্পন্দন') => $vital->heart_rate,
                $t('Temperature', 'তাপমাত্রা') => $vital->temperature, $t('Oxygen', 'অক্সিজেন') => $vital->oxygen_saturation,
                $t('Weight', 'ওজন') => $vital->weight, $t('Height', 'উচ্চতা') => $vital->height, 'BMI' => $vital->bmi,
            ] as $label => $value)
                @if ($value)<span>{{ $label }}: <strong>{{ $value }}</strong></span>@endif
            @endforeach
        </p>
    @endif

    <h2>{{ $t('Medical history', 'রোগের ইতিহাস') }}</h2>
    @forelse ($patient->medicalHistory as $entry)
        <p>{{ $entry->category->label() }}: <strong>{{ $entry->title }}</strong>{{ $entry->since_year ? " ({$entry->since_year})" : '' }}{{ $entry->notes ? " – {$entry->notes}" : '' }}</p>
    @empty
        <p class="muted">{{ $t('Nothing recorded.', 'কিছু লেখা নেই।') }}</p>
    @endforelse

    <h2>{{ $t('Medicine taking, last 30 days', 'গত ৩০ দিনে ওষুধ খাওয়া') }}</h2>
    <p>
        @if ($counted > 0)
            <strong>{{ round(($doses['taken'] ?? 0) / $counted * 100) }}%</strong>
            ({{ $doses['taken'] ?? 0 }} {{ $t('taken', 'খেয়েছেন') }}, {{ $doses['missed'] ?? 0 }} {{ $t('missed', 'বাদ গেছে') }})
        @else
            <span class="muted">{{ $t('No doses marked.', 'কোনো ডোজ চিহ্নিত নেই।') }}</span>
        @endif
    </p>

    <h2>{{ $t('Prescriptions', 'প্রেসক্রিপশন') }}</h2>
    @if ($patient->prescriptions->isEmpty())
        <p class="muted">{{ $t('None yet.', 'এখনো নেই।') }}</p>
    @else
        <table>
            <thead><tr><th>{{ $t('Date', 'তারিখ') }}</th><th>{{ $t('Doctor', 'ডাক্তার') }}</th><th>{{ $t('Diagnosis', 'রোগ নির্ণয়') }}</th><th>{{ $t('Medicines', 'ওষুধ') }}</th></tr></thead>
            <tbody>
                @foreach ($patient->prescriptions as $prescription)
                    <tr>
                        <td>{{ $onDate($prescription->created_at) }}<br><span class="muted">{{ $prescription->prescription_number }}</span></td>
                        <td>{{ $prescription->doctor?->name ?? '—' }}</td>
                        <td>{{ $prescription->diagnosis ?: '—' }}</td>
                        <td>
                            @foreach ($prescription->medications as $medicine)
                                {{ $medicine->medicine?->brand_name ?? $medicine->medicine?->generic_name }} {{ $medicine->strength }}, {{ $medicine->dosage }}, {{ $medicine->duration }}<br>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ $t('Visits', 'সাক্ষাৎ') }}</h2>
    @forelse ($patient->appointments as $visit)
        <p>{{ $onDate($visit->appointment_date) }} · {{ $visit->doctor?->name ?? '—' }} · {{ ['pending' => $t('Pending', 'অপেক্ষমাণ'), 'confirmed' => $t('Confirmed', 'নিশ্চিত'), 'completed' => $t('Completed', 'সম্পন্ন'), 'cancelled' => $t('Cancelled', 'বাতিল'), 'absent' => $t('Absent', 'অনুপস্থিত')][$visit->status] ?? $visit->status }}</p>
    @empty
        <p class="muted">{{ $t('None yet.', 'এখনো নেই।') }}</p>
    @endforelse

    <h2>{{ $t('Reports on file', 'জমা থাকা রিপোর্ট') }}</h2>
    @forelse ($patient->documents as $document)
        <p>{{ $onDate($document->document_date ?? $document->created_at) }} · {{ $document->title }} ({{ $document->category->label() }})</p>
    @empty
        <p class="muted">{{ $t('None yet.', 'এখনো নেই।') }}</p>
    @endforelse
</body>
</html>
