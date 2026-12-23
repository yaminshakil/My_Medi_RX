<!DOCTYPE html>
@php
    $isBangla = ($prescription->language ?? 'en') === 'bn';
    $t = fn (string $english, string $bangla): string => $isBangla ? $bangla : $english;
    $digits = fn (?string $value): string => $isBangla
        ? strtr((string) $value, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']))
        : (string) $value;
    $onDate = fn ($date): string => $date ? $digits($date->locale($isBangla ? 'bn' : 'en')->translatedFormat('d M Y')) : '-';
    // Fixed choices from the form; anything the doctor typed is printed as it is.
    $words = [
        'before meal' => 'খাবারের আগে', 'after meal' => 'খাবারের পরে', 'with meal' => 'খাবারের সঙ্গে',
        'empty stomach' => 'খালি পেটে', 'at bedtime' => 'ঘুমানোর আগে', 'any time' => 'যেকোনো সময়',
        'as needed' => 'প্রয়োজন হলে', 'continue' => 'চলবে',
        'male' => 'পুরুষ', 'female' => 'মহিলা', 'other' => 'অন্যান্য',
    ];
    $say = function (?string $value) use ($isBangla, $words, $digits): string {
        if (blank($value)) {
            return '-';
        }

        if (! $isBangla) {
            return $value;
        }

        $known = $words[strtolower(trim($value))] ?? null;

        return $known ?? $digits((string) preg_replace(['/\bdays?\b/i', '/\bweeks?\b/i', '/\bmonths?\b/i'], ['দিন', 'সপ্তাহ', 'মাস'], $value));
    };
    $age = $prescription->patient?->age;
@endphp
<html lang="{{ $isBangla ? 'bn' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600&display=swap">
    <title>{{ $prescription->patient?->patient_number }}</title>
    <link rel="icon" href="{{ ($appSettings['favicon'] ?? '') ? asset('storage/' . $appSettings['favicon']) : asset('default/favicon.ico')  }}" type="image/x-icon"/>
    <script src="{{ asset('assets/js/tailwindcss.js') }}"></script>
    <script>
        // Auto open browser print dialog on page load
        window.onload = function() {
            window.print();
        };
    </script>
    @php
        $hexToRgb = function ($hex) {
            $hex = str_replace('#', '', $hex);
            if (strlen($hex) === 3) {
                $r = hexdec(str_repeat(substr($hex, 0, 1), 2));
                $g = hexdec(str_repeat(substr($hex, 1, 1), 2));
                $b = hexdec(str_repeat(substr($hex, 2, 1), 2));
            } else {
                $r = hexdec(substr($hex, 0, 2));
                $g = hexdec(substr($hex, 2, 2));
                $b = hexdec(substr($hex, 4, 2));
            }
            return "$r, $g, $b";
        };

        $themeColor = $appSettings['site_base_color'] ?? '#16a34a';  // fallback if not set
        $themeRgb = $hexToRgb($themeColor);
    @endphp

    <style>
        :root {
            --base-color-rgb: {{ $themeRgb }};
            --base-color: {{ $appSettings['site_base_color'] ?? '#16a34a' }};
        }
    </style>
    <style>
     @media print {
        @page {
            margin: 40px 40px 0px 40px;
        }
        body {
            font-family: 'Noto Sans Bengali', sans-serif;
            margin:0;
        }
        .watermark {
            position: absolute;
            top: 35%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-20deg);
            font-size: 120px;
            color: rgba(var(--base-color-rgb), 0.1); /* Tailwind green-500 opacity */
            font-weight: bold;
            z-index: -1;
            pointer-events: none;
        }
        h1, h2, h3, h4, h5, h6 {
            margin: 0;
            padding: 0;
            font-weight: normal; /* Removes default bolding */
            font-size: 1em; /* Resets font size to the inherited size */
            }
        header h1 span { font-size: 2em; }
        header h2 span { font-size: 1.25rem !important; font-weight: 500 !important;}
        header h3 span { font-size: 1.17em; }
         p { margin: 0 0 0.2em 0; font-size: 12px; }
         ul { list-style: disc; padding-left: 1.5em; }
         ol { list-style: decimal; padding-left: 1.5em; }
         blockquote { border-left: 4px solid #ccc; margin: 0; padding-left: 1em; color: #666; }
         a { color: #06c; text-decoration: underline; }
         ul.instructions { page-break-inside: avoid; }

         .footer-area {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
         }

        .signature {
            text-align: right;
            margin-bottom: 10px;
        }

        .print-footer {
            border-top: 2px solid var(--base-color);
            background: white;
            text-align: center;
            font-size: 10px;
            padding: 4px 0;
            width: 100vw; /* ensures full viewport width in print */
            position: relative;
            left: 50%;
            transform: translateX(-50%);
            box-sizing: border-box;
        }

        .border-base {
            border-color: var(--base-color) !important;
        }
        .text-base-color {
            color: var(--base-color);
        }

        }
     /* Phones only: the printed page keeps its own layout. */
     @media screen and (max-width: 767px) {
        body { padding: 12px; overflow-wrap: anywhere; }
        .rx-patient { flex-wrap: wrap; gap: 4px 16px; }
        body .rx-columns { display: block; }
        .rx-table { overflow-x: auto; overflow-wrap: normal; }
     }
    </style>
</head>
<body class="bg-white text-gray-800 text-[12px] min-h-screen flex flex-col relative">

    <!-- Watermark -->
    <div class="watermark">℞</div>

    <!-- Main Wrapper -->
    <div class="flex-1 flex flex-col">

        <!-- Header -->
        <header class="flex justify-between items-start gap-3 border-b-2 border-base pb-2 mb-4">
            <div class="w-1/3">
                
                    {!! trim($prescription?->header_left) !!}
                
            </div>
            @if ($prescription->chamber_logo)
            <div class="flex w-1/3 justify-center">
                 
                    <img src="{{ asset('storage/'.$prescription->chamber_logo) }}" alt="Chamber logo" class="h-20">
                
                
            </div>
            @endif
            <div class="text-right w-1/3">
                
                    {!! trim($prescription?->header_right) !!}
                
            </div>
        </header>

        <!-- Patient Info -->
        <section class="rx-patient flex justify-between items-center text-xs mb-4">
            <div>{{ $t('Name', 'নাম') }}: <strong>{{ $prescription->patient?->name ?? '-' }}</strong></div>
            <div>{{ $t('ID', 'আইডি') }}: <strong>{{ $prescription->patient?->patient_number ?? '-' }}</strong></div>
            <div>{{ $t('Age', 'বয়স') }}: <strong>{{ $age instanceof \DateInterval ? $digits($age->format($t('%y Yrs, %m Mo', '%y বছর, %m মাস'))) : '-' }}</strong></div>
            <div>{{ $t('Gender', 'লিঙ্গ') }}: <strong>{{ $isBangla ? $say($prescription->patient?->gender) : (ucfirst((string) $prescription->patient?->gender) ?: '-') }}</strong></div>
            <div>{{ $t('Date', 'তারিখ') }}: <strong>{{ $onDate($prescription->created_at) }}</strong></div>
        </section>

        <!-- Content with Sidebar -->
         <div class="flex-1 flex flex-col pb-10">
            <div class="rx-columns grid grid-cols-4 gap-4 flex-1">
            <!-- Sidebar -->
            <aside class="col-span-1 border-r pr-3">
                <div class="mb-3">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-1">{{ $t('Chief Complaint', 'প্রধান সমস্যা') }}</h2>
                    <ul class="list-disc list-inside space-y-1">
                        @forelse($prescription->symptoms ?? [] as $symptom)
                            <li>{{ $symptom['name'] ?? '-' }}</li>
                        @empty
                            <li>{{ $t('No Complaint found', 'কোনো সমস্যা লেখা নেই') }}</li>
                        @endforelse
                    </ul>
                </div>
                @if ($prescription->vitals)
                <div class="mb-3">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-1">{{ $t('Vital', 'শারীরিক পরিমাপ') }}</h2>
                    <ul class="list-disc list-inside space-y-1">
                        
                        @if ($prescription->vitals->blood_pressure)
                        <li>BP: {{ $prescription->vitals->blood_pressure ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->heart_rate)
                        <li>HR: {{ $prescription->vitals->heart_rate ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->temperature)
                        <li>Temp: {{ $prescription->vitals->temperature ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->respiratory_rate)
                        <li>RR: {{ $prescription->vitals->respiratory_rate ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->oxygen_saturation)
                        <li>O₂ Sat: {{ $prescription->vitals->oxygen_saturation ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->weight)
                        <li>Wt: {{ $prescription->vitals->weight ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->height)
                        <li>Ht: {{ $prescription->vitals->height ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->bmi)
                        <li>BMI: {{ $prescription->vitals->bmi ?? 'N/A' }}</li>
                        @endif
                        @if ($prescription->vitals->notes)
                        <li>Notes: {{ $prescription->vitals->notes ?? 'N/A' }}</li>
                        @endif
                    </ul>
                </div>
                @endif
                <!-- On Examinations -->
                @if ($prescription->onexaminations)
                <div class="mb-3">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-1">{{ $t('On Examination (O/Ex)', 'শারীরিক পরীক্ষা') }}</h2>
                    <ul class="list-disc list-inside space-y-1">
                        @forelse($prescription->onexaminations ?? [] as $onexamination)
                            <li>{{ $onexamination['name'] ?? '-' }}</li>
                        @empty
                            <li>{{ $t('No Examination found', 'নেই') }}</li>
                        @endforelse
                    </ul>
                </div>
                @endif
                
                <!-- Investigations -->
                @if ($prescription->investigations)
                <div class="mb-3">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-1">{{ $t('Investigation', 'পরীক্ষা-নিরীক্ষা') }}</h2>
                    <ul class="list-disc list-inside space-y-1">
                        @forelse($prescription->investigations ?? [] as $investigation)
                            <li>{{ $investigation['name'] ?? '-' }}</li>
                        @empty
                            <li>{{ $t('No Investigation found', 'নেই') }}</li>
                        @endforelse
                    </ul>
                </div>
                @endif

                <!-- Gyne. & Obs. History -->
                @if ($prescription->gynaeHistory)
                <div class="mb-3">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-1">{{ $t('Gyne. & Obs. History', 'স্ত্রীরোগ ও প্রসূতি ইতিহাস') }}</h2>
                    <ul class="list-disc list-inside space-y-1">
                        @php
                            $history = $prescription->gynaeHistory->toArray();

                            // Fields to exclude
                            $exclude = ['id', 'prescription_id', 'created_at', 'updated_at'];
                        @endphp

                        @forelse($history as $key => $value)
                            @if (!in_array($key, $exclude) && !is_null($value) && $value !== '' && $value !== false)
                                <li>
                                    <strong>{{ ucwords(str_replace('_', ' ', $key)) }}:</strong>
                                    @if (is_bool($value))
                                        {{ $value ? 'Yes' : 'No' }}
                                    @else
                                        {{ $value }}
                                    @endif
                                </li>
                            @endif
                        @empty
                            <li>{{ $t('Gyne. & Obs. History not found', 'নেই') }}</li>
                        @endforelse
                    </ul>
                </div>
                @endif



                <!-- diagnosis -->
                @if ($prescription->diagnosis)
                <div class="mb-3">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-1">{{ $t('Diagnosis', 'রোগ নির্ণয়') }}</h2>
                    <ul class="list-disc list-inside space-y-1">
                        
                            <li>{{ $prescription->diagnosis ?? '-' }}</li>
                       
                    </ul>
                </div>
                @endif
            </aside>

            <!-- Main Content -->
            <section class="col-span-3">
                <div class="rx-table mb-4">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-2">{{ $t('Medicine', 'ওষুধ') }}</h2>
                    <table class="w-full border border-gray-300 text-xs">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="border p-2">{{ $t('Type', 'ধরন') }}</th>
                                <th class="border p-2">{{ $t('Medicine Name', 'ওষুধের নাম') }}</th>
                                <th class="border p-2">{{ $t('Strength', 'মাত্রা') }}</th>
                                <th class="border p-2">{{ $t('Doses', 'সেবনবিধি') }}</th>
                                <th class="border p-2">{{ $t('Duration', 'মেয়াদ') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($prescription->medications as $med)
                                <tr>
                                    <td class="border p-2">{{ $med->type ?? '-'}}</td>
                                    <td class="border p-2">{{ $med->medicines->brand_name ?? '-' }}</td>
                                    <td class="border p-2">{{ $med->strength ?? '-' }}</td>
                                    <td class="border p-2">{{ $say($med->dosage) }}@if ($med->meal_time)<br>{{ $say($med->meal_time) }}@endif</td>
                                    <td class="border p-2">{{ $say($med->duration) }}</td>
                                </tr>        
                                @if ($med->advice)                                
                                <tr>
                                    <td colspan="5" class="border p-2 col-span-2">{{ $t('Advice', 'পরামর্শ') }}: {{ $med->advice ?? '-'}}</td>
                                </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (trim((string) $prescription->instructions) !== '')
                <div class="mb-4">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-2">{{ $t('Advice / Instructions', 'পরামর্শ / নির্দেশনা') }}</h2>
                    <ul class="list-disc list-inside space-y-1 instructions">
                        @foreach (explode("\n", $prescription->instructions) as $line)
                            @if (trim($line) !== "")
                                <li>{{ $line }}</li>
                            @endif
                        @endforeach
                    </ul>
                </div>
                @endif
                @if ($prescription->follow_up_advice)
                <div class="mb-4">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-2">{{ $t('Follow-up Advice', 'ফলো-আপ পরামর্শ') }}</h2>
                    <p>{{ $prescription->follow_up_advice ?? '-' }}</p>
                </div>
                @endif
                <div class="mb-4">
                    <h2 class="text-base-color font-semibold border-b pb-1 mb-2">{{ $t('Follow-up Date', 'পরবর্তী সাক্ষাৎ') }}</h2>
                    <p>{{ $onDate($prescription->followup_date) }}</p>
                </div>
            </section>
        </div>
    </div>
    </div>

<!-- Wrapper at the very end of body -->
<div class="footer-area">
    <div class="flex items-end justify-between gap-4">
        <div>
            @if (! empty($qrCode))
                <img src="{{ $qrCode }}" alt="{{ $t('Prescription code', 'প্রেসক্রিপশনের কোড') }}" class="h-24 w-24">
                <p class="text-[10px]">{{ $t('Scan to verify, or to add these medicines to your account', 'যাচাই করতে বা ওষুধ নিজের অ্যাকাউন্টে নিতে স্ক্যান করুন') }}</p>
            @endif
        </div>
        <div class="signature flex flex-col items-end">
            @if (! empty($signature))
                <img src="{{ $signature }}" alt="{{ $t('Signature', 'স্বাক্ষর') }}" class="h-14 max-w-[200px] object-contain">
            @endif
            <p class="font-semibold text-base-color">_________________________</p>
            <p>{{ $prescription->doctor?->name ?? '-' }}</p>
            @foreach ($prescription->doctorCredentials() as $line)
                <p class="text-[10px]">{{ $line }}</p>
            @endforeach
        </div>
    </div>

    <footer class="print-footer w-full border-t-2 border-base mt-2 pt-2 text-center text-xs">
        {!! trim($prescription->footer_info) !!}
    </footer>

    <div class="poweredby text-right">
        <p class="text-base-color">Powered by {{ $appSettings['site_title'] ?? config('app.name') }}</p>
    </div>
</div>


</body>
</html>
