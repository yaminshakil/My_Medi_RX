<?php

namespace App\Services\Hospitals;

use App\Models\Appointment;
use App\Models\DoctorRoster;
use App\Models\Hospital;
use App\Models\QueueToken;
use App\Modules\BloodBank\Models\BloodBag;
use App\Modules\BloodBank\Models\BloodIssue;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns the hospital's appointments, queue, duty roster, blood stock and blood
 * issue log into a CSV or PDF file.
 */
class HospitalListExporter
{
    /** A longer PDF is slow to draw; the CSV file always holds every row. */
    public const PDF_ROWS = 500;

    public function download(?Hospital $hospital, string $list, string $format, CarbonImmutable $from, CarbonImmutable $to): Response
    {
        [$title, $columns, $query, $row] = match ($list) {
            'appointments' => $this->appointments($hospital, $from, $to),
            'queue'        => $this->queue($hospital, $from, $to),
            'roster'       => $this->roster($hospital, $from, $to),
            'blood-stock'  => $this->bloodStock($hospital),
            'blood-issues' => $this->bloodIssues($hospital, $from, $to),
        };
        $period = match (true) {
            $list === 'blood-stock' => 'As of '.now()->format('d M Y, g:i A'),
            $from->isSameDay($to)   => $from->format('d M Y'),
            default                 => $from->format('d M Y').' – '.$to->format('d M Y'),
        };
        $file = 'hospital-'.($hospital?->id ?? 'all')."-{$list}-".($list === 'blood-stock' ? today()->toDateString() : $from->toDateString().'-to-'.$to->toDateString());

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($columns, $query, $row): void {
                $output = fopen('php://output', 'wb');

                if ($output === false) {
                    throw new \RuntimeException('Unable to open the export output stream.');
                }

                // Excel needs this mark to show Bangla correctly.
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, $columns, ',', '"', '');

                foreach ($query->lazy(500) as $record) {
                    fputcsv($output, array_map($this->spreadsheetSafe(...), $row($record)), ',', '"', '');
                }

                fclose($output);
            }, "{$file}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $view = [
            'title'    => $title,
            'hospital' => $hospital?->hospital_name ?? 'All hospitals',
            'period'   => $period,
            'columns'  => $columns,
            'total'    => (clone $query)->count(),
            'rows'     => $query->limit(self::PDF_ROWS)->get()->map($row),
        ];

        // The PDF maker cannot draw Bangla; the browser can, and prints it to PDF.
        if (preg_match('/\p{Bengali}/u', $html = view('reports.hospital-list', [...$view, 'print' => true])->render()) === 1) {
            return response($html);
        }

        return Pdf::loadView('reports.hospital-list', [...$view, 'print' => false])->setPaper('a4', 'landscape')->download("{$file}.pdf");
    }

    /**
     * @return array{0: string, 1: list<string>, 2: Builder<Appointment>, 3: \Closure(Appointment): list<mixed>}
     */
    private function appointments(Hospital $hospital, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'Appointments',
            ['Date', 'Time', 'Appointment no.', 'Patient', 'Patient no.', 'Phone', 'Doctor', 'Status'],
            $this->between(Appointment::query()->whereIn('chamber_id', $hospital->chambers()->select('id')), 'appointment_date', $from, $to)
                ->with(['patient:id,name,phone,patient_number', 'doctor:id,name'])
                ->orderBy('appointment_date')->orderBy('appointment_time')->orderBy('id'),
            fn (Appointment $appointment): array => [
                $appointment->appointment_date->format('d M Y'),
                $appointment->appointment_time?->format('g:i A'),
                $appointment->appointment_number,
                $appointment->patient?->name,
                $appointment->patient?->patient_number,
                $appointment->patient?->phone,
                $appointment->doctor?->name,
                $appointment->status === 'absent' ? 'Did not come' : Str::ucfirst($appointment->status),
            ],
        ];
    }

    /**
     * @return array{0: string, 1: list<string>, 2: Builder<QueueToken>, 3: \Closure(QueueToken): list<mixed>}
     */
    private function queue(Hospital $hospital, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'OPD queue',
            ['Date', 'Token', 'Patient', 'Patient no.', 'Doctor', 'Came by', 'Priority', 'Status', 'Checked in', 'Called', 'Finished'],
            $this->between(QueueToken::query()->where('hospital_id', $hospital->id), 'queue_date', $from, $to)
                ->with(['patient:id,name,patient_number', 'doctor:id,name'])
                ->orderBy('queue_date')->orderBy('doctor_id')->orderBy('token_number')->orderBy('id'),
            fn (QueueToken $token): array => [
                $token->queue_date->format('d M Y'),
                $token->token_number,
                $token->patient?->name,
                $token->patient?->patient_number,
                $token->doctor?->name,
                $token->appointment_id === null ? 'Walk-in' : 'Appointment',
                Str::ucfirst($token->priority),
                Str::headline($token->status->value),
                $token->checked_in_at?->format('g:i A'),
                $token->called_at?->format('g:i A'),
                $token->finished_at?->format('g:i A'),
            ],
        ];
    }

    /**
     * @return array{0: string, 1: list<string>, 2: Builder<DoctorRoster>, 3: \Closure(DoctorRoster): list<mixed>}
     */
    private function roster(Hospital $hospital, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'Doctor duty roster',
            ['Date', 'Doctor', 'Department', 'Shift', 'Starts', 'Ends', 'Room', 'Status', 'Notes'],
            $this->between(DoctorRoster::query()->where('hospital_id', $hospital->id), 'roster_date', $from, $to)
                ->with(['doctor:id,name', 'department:id,name', 'shift:id,name'])
                ->orderBy('roster_date')->orderBy('start_time')->orderBy('id'),
            fn (DoctorRoster $duty): array => [
                $duty->roster_date->format('d M Y'),
                $duty->doctor?->name,
                $duty->department?->name,
                $duty->shift?->name,
                substr($duty->start_time, 0, 5),
                substr($duty->end_time, 0, 5).(ShiftTimes::isOvernight($duty->start_time, $duty->end_time) ? ' (next day)' : ''),
                $duty->room_label,
                Str::ucfirst($duty->status),
                $duty->notes,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: list<string>, 2: Builder<BloodBag>, 3: \Closure(BloodBag): list<mixed>}
     */
    private function bloodStock(?Hospital $hospital): array
    {
        return [
            'Blood stock',
            ['Bag no.', 'Batch no.', 'Group', 'Component', 'Volume (ml)', 'Storage', 'Collected', 'Expires', 'Status'],
            BloodBag::query()
                ->when($hospital, fn (Builder $query) => $query->whereHas('storageUnit', fn (Builder $unit) => $unit->where('hospital_id', $hospital->id)))
                ->available()
                ->with('storageUnit:id,name')
                ->orderBy('expires_at')->orderBy('id'),
            fn (BloodBag $bag): array => [
                $bag->bag_number,
                $bag->batch_number,
                $bag->blood_group->value,
                $bag->component->label(),
                $bag->volume_ml,
                $bag->storageUnit?->name,
                $bag->collected_at?->format('d M Y'),
                $bag->expires_at->format('d M Y, g:i A'),
                Str::headline($bag->status->value),
            ],
        ];
    }

    /**
     * @return array{0: string, 1: list<string>, 2: Builder<BloodIssue>, 3: \Closure(BloodIssue): list<mixed>}
     */
    private function bloodIssues(?Hospital $hospital, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'Transfusion and issue log',
            ['Issued', 'Issue no.', 'Bag no.', 'Group', 'Component', 'Patient', 'Patient no.', 'Physician', 'Ward', 'Reason', 'Reaction'],
            $this->between(BloodIssue::query()->when($hospital, fn (Builder $query) => $query->where('hospital_id', $hospital->id)), 'issued_at', $from, $to)
                ->with(['bag', 'patient', 'physician'])
                ->orderBy('issued_at')->orderBy('id'),
            fn (BloodIssue $issue): array => [
                $issue->issued_at->format('d M Y, g:i A'),
                $issue->issue_number,
                $issue->bag?->bag_number,
                $issue->bag?->blood_group->value,
                $issue->bag?->component->label(),
                $issue->patient?->name,
                $issue->patient?->patient_number,
                $issue->physician?->name,
                $issue->ward,
                $issue->indication,
                $issue->reaction_noted ? trim('Yes. '.$issue->reaction_notes) : 'None noted',
            ],
        ];
    }

    private function between(Builder $query, string $column, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query->whereDate($column, '>=', $from->toDateString())->whereDate($column, '<=', $to->toDateString());
    }

    /** Stops a spreadsheet from running a value such as "=HYPERLINK(...)" as a formula. */
    private function spreadsheetSafe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
