<?php

namespace App\Services\Hospitals;

use App\Enums\PatientDocumentCategory;
use App\Models\DischargeSummary;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Prescription;
use App\Models\PrescriptionMedicine;
use App\Models\User;
use App\Modules\BloodBank\Models\BloodIssue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A hospital's records for one patient: uploaded documents, discharge
 * summaries and the prescriptions written at the hospital's chambers.
 * Every list only holds what belongs to the given hospital.
 */
class PatientRecordService
{
    public const DISK = 'local';

    public function __construct(private HospitalPatients $hospitalPatients) {}

    /**
     * Whether staff of the hospital may open this patient's record: the patient
     * is already known to the hospital, or staff typed the patient's exact phone
     * or patient number to find them (see HospitalPatients).
     */
    public function canOpen(Hospital $hospital, Patient $patient, ?string $lookup): bool
    {
        $lookup = trim((string) $lookup);

        if ($lookup !== '' && ($lookup === $patient->phone || $lookup === $patient->patient_number)) {
            return true;
        }

        return $this->hospitalPatients->isKnown($hospital, $patient);
    }

    /**
     * @return array<string, mixed>
     */
    public function record(Hospital $hospital, Patient $patient): array
    {
        return [
            'patient'       => $this->presentPatient($patient),
            'documents'     => $this->documents($hospital, $patient),
            'summaries'     => $this->summaries($hospital, $patient),
            'prescriptions' => $this->prescriptions($hospital, $patient),
            'transfusions'  => $this->transfusions($hospital, $patient),
        ];
    }

    public function storeDocument(Hospital $hospital, Patient $patient, User $uploader, UploadedFile $file, array $details): PatientDocument
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs(
            "patient-documents/{$hospital->id}/{$patient->id}",
            Str::uuid()->toString().'.'.$extension,
            self::DISK,
        );

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be saved. Please try again.']);
        }

        return PatientDocument::query()->create([
            'hospital_id'   => $hospital->id,
            'patient_id'    => $patient->id,
            'category'      => $details['category'],
            'title'         => $details['title'],
            'document_date' => $details['document_date'] ?? null,
            'notes'         => $details['notes'] ?? null,
            'disk'          => self::DISK,
            'file_path'     => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type'     => $file->getMimeType() ?? 'application/octet-stream',
            'file_size'     => $file->getSize(),
            'uploaded_by'   => $uploader->id,
        ]);
    }

    /**
     * Saves a discharge summary. Finalizing locks it; a finalized summary is never changed.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveSummary(Hospital $hospital, Patient $patient, User $author, array $data, bool $finalize, ?DischargeSummary $summary = null): DischargeSummary
    {
        if ($summary?->isFinalized()) {
            throw ValidationException::withMessages(['summary' => 'This discharge summary is finalized and can no longer be changed.']);
        }

        if ($finalize && empty($data['doctor_id'])) {
            throw ValidationException::withMessages(['doctor_id' => 'Choose the attending doctor before finalizing.']);
        }

        $attributes = [
            ...$data,
            'discharge_medications' => array_values(array_filter(
                $data['discharge_medications'] ?? [],
                fn (array $medication): bool => trim((string) ($medication['name'] ?? '')) !== '',
            )),
        ];

        if ($finalize) {
            $attributes += [
                'status'       => DischargeSummary::STATUS_FINALIZED,
                'finalized_at' => now(),
                'finalized_by' => $author->id,
            ];
        }

        return DB::transaction(function () use ($hospital, $patient, $author, $attributes, $summary): DischargeSummary {
            if ($summary === null) {
                return DischargeSummary::query()->create([
                    ...$attributes,
                    'hospital_id' => $hospital->id,
                    'patient_id'  => $patient->id,
                    'created_by'  => $author->id,
                ]);
            }

            $summary->update($attributes);

            return $summary;
        });
    }

    /**
     * The doctors who work at the hospital: chamber doctors and department members.
     *
     * @return list<array{id: int, name: string}>
     */
    public function doctorOptions(Hospital $hospital): array
    {
        $doctorIds = $hospital->chambers()->pluck('doctor_id')
            ->merge(
                DB::table('department_doctor')
                    ->join('departments', 'departments.id', '=', 'department_doctor.department_id')
                    ->where('departments.hospital_id', $hospital->id)
                    ->whereNull('departments.deleted_at')
                    ->pluck('department_doctor.user_id')
            )
            ->unique()
            ->values();

        return User::query()
            ->whereIn('id', $doctorIds)
            ->get(['id', 'name', 'first_name', 'last_name'])
            ->map(fn (User $doctor): array => ['id' => $doctor->id, 'name' => $this->personName($doctor)])
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function departmentOptions(Hospital $hospital): array
    {
        return $hospital->departments()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($department): array => ['id' => $department->id, 'name' => $department->name])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentSummary(DischargeSummary $summary): array
    {
        return [
            'uuid'                   => $summary->uuid,
            'doctor_id'              => $summary->doctor_id,
            'department_id'          => $summary->department_id,
            'ward_bed'               => $summary->ward_bed,
            'admission_date'         => $summary->admission_date?->toDateString(),
            'discharge_date'         => $summary->discharge_date?->toDateString(),
            'admission_diagnosis'    => $summary->admission_diagnosis,
            'final_diagnosis'        => $summary->final_diagnosis,
            'presenting_complaints'  => $summary->presenting_complaints,
            'hospital_course'        => $summary->hospital_course,
            'procedures'             => $summary->procedures,
            'investigations'         => $summary->investigations,
            'condition_at_discharge' => $summary->condition_at_discharge,
            'discharge_medications'  => $summary->discharge_medications ?? [],
            'follow_up_instructions' => $summary->follow_up_instructions,
            'follow_up_date'         => $summary->follow_up_date?->toDateString(),
            'status'                 => $summary->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentPatient(Patient $patient): array
    {
        return [
            'uuid'           => $patient->uuid,
            'name'           => $patient->name,
            'patient_number' => $patient->patient_number,
            'phone'          => $patient->phone,
            'email'          => $patient->email,
            'gender'         => $patient->gender ? ucfirst($patient->gender) : null,
            'age'            => $patient->date_of_birth ? $patient->date_of_birth->age.' years' : ($patient->getRawOriginal('age') ?: null),
            'blood_group'    => $patient->blood_group,
            'address'        => collect([$patient->address, $patient->city])->filter()->implode(', ') ?: null,
            'emergency'      => $patient->emergency_contact_name
                ? trim($patient->emergency_contact_name.' ('.($patient->emergency_contact_relationship ?: 'contact').') '.$patient->emergency_contact_phone)
                : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documents(Hospital $hospital, Patient $patient): array
    {
        return PatientDocument::query()
            ->where('hospital_id', $hospital->id)
            ->where('patient_id', $patient->id)
            ->with('uploader:id,name,first_name,last_name')
            ->latest('document_date')
            ->latest('id')
            ->get()
            ->map(fn (PatientDocument $document): array => [
                'id'             => $document->id,
                'category'       => $document->category->value,
                'category_label' => $document->category->label(),
                'title'          => $document->title,
                'document_date'  => $document->document_date?->toDateString(),
                'notes'          => $document->notes,
                'original_name'  => $document->original_name,
                'mime_type'      => $document->mime_type,
                'file_size'      => $document->file_size,
                'viewable'       => $document->isViewableInline(),
                'uploaded_by'    => $document->uploader ? $this->personName($document->uploader) : null,
                'uploaded_at'    => $document->created_at?->toDateString(),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function summaries(Hospital $hospital, Patient $patient): array
    {
        return DischargeSummary::query()
            ->where('hospital_id', $hospital->id)
            ->where('patient_id', $patient->id)
            ->with(['doctor:id,name,first_name,last_name', 'department:id,name'])
            ->latest('discharge_date')
            ->latest('id')
            ->get()
            ->map(fn (DischargeSummary $summary): array => [
                'uuid'            => $summary->uuid,
                'admission_date'  => $summary->admission_date->toDateString(),
                'discharge_date'  => $summary->discharge_date->toDateString(),
                'length_of_stay'  => $summary->lengthOfStayDays(),
                'final_diagnosis' => $summary->final_diagnosis,
                'doctor'          => $summary->doctor ? $this->personName($summary->doctor) : null,
                'department'      => $summary->department?->name,
                'condition'       => $summary->conditionLabel(),
                'status'          => $summary->status,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function prescriptions(Hospital $hospital, Patient $patient): array
    {
        return Prescription::query()
            ->whereIn('chamber_id', $hospital->chambers()->select('id'))
            ->where('patient_id', $patient->id)
            ->with(['doctor:id,name,first_name,last_name', 'medications.medicine:id,brand_name'])
            ->latest()
            ->limit(100)
            ->get(['id', 'uuid', 'prescription_number', 'doctor_id', 'diagnosis', 'created_at'])
            ->map($this->presentPrescription(...))
            ->all();
    }

    /**
     * @return array{uuid: string, number: ?string, date: ?string, doctor: ?string, diagnosis: ?string, medicines: list<array{name: string, how: string}>}
     */
    public function presentPrescription(Prescription $prescription): array
    {
        return [
            'uuid'      => $prescription->uuid,
            'number'    => $prescription->prescription_number,
            'date'      => $prescription->created_at?->toDateString(),
            'doctor'    => $prescription->doctor ? $this->personName($prescription->doctor) : null,
            'diagnosis' => $this->plainText($prescription->diagnosis),
            'medicines' => $prescription->medications->map(fn (PrescriptionMedicine $line): array => [
                'name' => trim(($line->medicine?->brand_name ?? 'Medicine').' '.$line->strength),
                'how'  => collect([$line->dosage, $line->meal_time, $line->duration])->filter()->implode(' · '),
            ])->values()->all(),
        ];
    }

    /**
     * Blood given to the patient at this hospital, with the attending physician.
     *
     * @return list<array<string, mixed>>
     */
    private function transfusions(Hospital $hospital, Patient $patient): array
    {
        return BloodIssue::query()
            ->where('hospital_id', $hospital->id)
            ->where('patient_id', $patient->id)
            ->with(['bag:id,bag_number,blood_group,component,volume_ml', 'physician:id,name'])
            ->latest('issued_at')
            ->get()
            ->map(fn (BloodIssue $issue): array => [
                'id'         => $issue->id,
                'number'     => $issue->issue_number,
                'issued_at'  => $issue->issued_at->toDateString(),
                'bag'        => $issue->bag?->bag_number,
                'group'      => $issue->bag?->blood_group->value,
                'component'  => $issue->bag?->component->label(),
                'volume'     => $issue->bag?->volume_ml,
                'physician'  => $issue->physician?->name,
                'indication' => $issue->indication,
                'completed'  => $issue->transfusion_completed_at !== null,
                'reaction'   => $issue->reaction_noted ? ($issue->reaction_notes ?: 'Reaction noted') : null,
            ])
            ->all();
    }

    /**
     * Prescription diagnosis may be stored as JSON or HTML; show it as one short line.
     */
    private function plainText(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decoded = is_string($value) ? json_decode($value, true) : $value;

        if (is_array($decoded)) {
            $value = Collection::make($decoded)->flatten()->filter(fn ($item): bool => is_scalar($item))->implode(', ');
        }

        return Str::limit(trim(strip_tags((string) $value)), 120) ?: null;
    }

    private function personName(User $user): string
    {
        $fullName = trim($user->first_name.' '.$user->last_name);

        return $fullName !== '' ? $fullName : (string) $user->name;
    }

    /**
     * Every category a document can have, for the upload form.
     *
     * @return list<array{value: string, label: string}>
     */
    public function categoryOptions(): array
    {
        return PatientDocumentCategory::options();
    }
}
