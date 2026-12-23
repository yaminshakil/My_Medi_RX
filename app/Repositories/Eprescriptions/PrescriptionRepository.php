<?php

namespace App\Repositories\Eprescriptions;

use App\Http\Resources\Prescriptions\PrescriptionResource;
use App\Interfaces\Eprescriptions\GynaeHistoryRepositoryInterface;
use App\Interfaces\Eprescriptions\PrescriptionRepositoryInterface;
use App\Jobs\SendFirebasePushNotification;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionMedicine;
use App\Models\User;
use App\Models\Vital;
use App\Notifications\PrescriptionIssuedNotification;
use App\Services\Eprescriptions\PrescriptionNumberService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class PrescriptionRepository implements PrescriptionRepositoryInterface
{
    protected $prescriptionnumber;

    protected $gynaeHistoryRepo;

    protected $user;

    protected $doctor_id;

    protected $patient_id;

    public function __construct(
        PrescriptionNumberService $prescriptionnumber,
        GynaeHistoryRepositoryInterface $gynaeHistoryRepo
    ) {
        $this->prescriptionnumber = $prescriptionnumber;
        $this->gynaeHistoryRepo = $gynaeHistoryRepo;
        $this->user = Auth::user();

        if ($this->user->hasRole('Doctor')) {
            $this->doctor_id = $this->user->id;
        } elseif ($this->user->hasRole('Assistant')) {
            $this->doctor_id = $this->user->doctor_assistant->doctor_id;
        } elseif ($this->user->hasRole('Patient')) {
            $this->patient_id = $this->user->patient?->id;
        } else {
            $this->doctor_id = null;
            $this->patient_id = null;
        }
    }

    public function all($filters, $parPage)
    {
        $prescriptions = Prescription::with(['patient', 'doctor', 'doctor.doctor', 'vitals', ...($this->patient_id ? ['latestPharmacyOrder.pharmacy:id,name,phone'] : [])]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $prescriptions->where(fn (Builder $query) => $query
                ->where('prescription_number', $search)
                ->orWhereHas('patient', fn (Builder $query) => $query->matching((string) $search)));
        }

        if ($this->doctor_id) {
            $prescriptions = $prescriptions->where('doctor_id', $this->doctor_id);
        } elseif ($this->patient_id) {
            $prescriptions = $prescriptions->where('patient_id', $this->patient_id);
        } elseif (! $this->user->hasRole('Admin')) {
            // Only administrators see everyone's records, so an account without a profile sees none.
            $prescriptions->whereRaw('1 = 0');
        }

        $prescriptions = $prescriptions->latest()->paginate($parPage)->withQueryString();
        $prescriptions->getCollection()->transform(fn ($prescription, $index) => [
            'id'                  => $prescription->id,
            'uuid'                => $prescription->uuid,
            'prescription_number' => $prescription->prescription_number,
            'doctor'              => $prescription->doctor,
            'patient'             => $prescription->patient,
            'vitals'              => $prescription->vitals,
            'status'              => $prescription->status,
            'created_at'          => $prescription->created_at->format('Y-m-d'),
            // Only the patient follows where the medicines are.
            ...($this->patient_id ? ['latest_pharmacy_order' => $prescription->latestPharmacyOrder] : []),
        ]);

        return $prescriptions;
    }

    public function find($id)
    {
        $prescription = Prescription::with(['patient', 'doctor', 'doctor.chamber',
            'doctor.medicine_doses' => function ($query) {
                $query->where('active', true);
            },
            'doctor.medicine_durations' => function ($query) {
                $query->where('is_active', true);
            },
            'vitals', 'medications', 'medications.medicines',
            'gynaeHistory',
        ])->findOrFail($id);
        // dd($prescription->patient->id);
        $vitals = Vital::where('patient_id', $prescription->patient?->id)
            ->latest()
            ->select(
                'id',
                'temperature',
                'blood_pressure',
                'heart_rate',
                'respiratory_rate',
                'oxygen_saturation',
                'weight',
                'height',
                'bmi',
                'notes'
            )->first();

        return [
            'data'   => new PrescriptionResource($prescription),
            'vitals' => $vitals,
        ];
    }

    public function store(array $data)
    {
        DB::beginTransaction();

        try {
            $prescriptionnumber = $this->prescriptionnumber->generate();
            $data += ['prescription_number' => $prescriptionnumber];
            $gynae_history = $data['gynae_history'] ?? [];
            unset($data['gynae_history']);

            $chamber = $this->user->chamber;

            if ($chamber === null) {
                throw ValidationException::withMessages(['chamber' => 'Add a chamber and make it active before writing a prescription.']);
            }

            $data += ['header_left' => $chamber->header_left];
            $data += ['header_right' => $chamber->header_right];
            $data += ['footer_info' => $chamber->footer_info];
            $data += ['chamber_logo' => $chamber->chamber_logo];
            $data += ['chamber_id' => $chamber->id];

            $data += ['doctor_id' => $this->doctor_id];
            // As they were on the day, whatever happens to the account later.
            $profile = User::query()->find($this->doctor_id)?->doctor;
            $data += [
                'signature_path'         => $profile?->signature_path,
                'doctor_registration_no' => $profile?->registration_no,
                'doctor_qualification'   => $profile?->qualification,
            ];

            $prescription = Prescription::create($data);

            $this->saveDetails($prescription, $data['medications'], $gynae_history);

            $this->notifyPatientOfIssuedPrescription($prescription);

            DB::commit();

            return $prescription;
        } catch (ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();

            logger()->error('Prescription store failed', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);
            throw $e;
        }
    }

    /**
     * Only a draft can change: what a patient was given stays on record as it was.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data): Prescription
    {
        return DB::transaction(function () use ($id, $data): Prescription {
            $prescription = Prescription::query()->lockForUpdate()->findOrFail($id);

            if ($prescription->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft can be changed. Write a new prescription instead.']);
            }

            $gynaeHistory = $data['gynae_history'] ?? [];
            unset($data['gynae_history']);

            $prescription->update($data);
            $prescription->medications()->delete();
            $prescription->gynaeHistory()->delete();
            $this->saveDetails($prescription, $data['medications'], $gynaeHistory);
            $this->notifyPatientOfIssuedPrescription($prescription);

            return $prescription;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $medications
     * @param  array<string, mixed>  $gynae_history
     */
    private function saveDetails(Prescription $prescription, array $medications, array $gynae_history): void
    {
        foreach ($medications as $medicine) {
            // There is no column of its own for it, so an extra timing note is printed with the advice.
            $frequency = trim((string) ($medicine['frequency'] ?? ''));
            $advice = collect([$frequency === $medicine['dosage'] ? null : $frequency, $medicine['advice'] ?? null])->filter()->implode('. ');

            PrescriptionMedicine::create([
                'medicine_id'     => $medicine['medicine_id'],
                'prescription_id' => $prescription->id,
                'type'            => $medicine['type'],
                'strength'        => $medicine['strength'],
                'dosage'          => $medicine['dosage'],
                'duration'        => $medicine['duration'],
                'advice'          => $advice ?: null,
                'meal_time'       => $medicine['meal_time'] ?? null,
            ]);
        }

        // handle gynae history if provided
        if ($gynae_history['marital_status'] ?? null) {
            $validatedHistory = $this->validateGynaeHistory($gynae_history);
            $validatedHistory['prescription_id'] = $prescription->id;
            $cleaned = array_filter($validatedHistory, function ($value, $key) {
                if (in_array($key, ['dysmenorrhea', 'contraceptive_use']) && ! $value) {
                    return false; // skip if empty or false
                }

                return ! is_null($value) && $value !== '';
            }, ARRAY_FILTER_USE_BOTH);
            $this->gynaeHistoryRepo->create($cleaned);
        }
    }

    private function notifyPatientOfIssuedPrescription(Prescription $prescription): void
    {
        if ($prescription->status !== 'issued') {
            return;
        }

        $prescription->loadMissing(['patient.user', 'doctor']);
        $patientUser = $prescription->patient?->user;

        if ($patientUser === null) {
            return;
        }

        $actionRoute = route('api.v1.prescriptions.show', [
            'prescription' => $prescription->id,
        ], absolute: false);
        $doctorName = $prescription->doctor?->name ?? 'your doctor';
        $notification = new PrescriptionIssuedNotification(
            prescriptionId: (string) $prescription->id,
            prescriptionNumber: (string) $prescription->prescription_number,
            doctorName: $doctorName,
            actionRoute: $actionRoute,
        );

        Notification::send($patientUser, $notification);

        foreach ($patientUser->firebaseDeviceTokens()->pluck('id') as $deviceTokenId) {
            SendFirebasePushNotification::dispatch(
                (int) $deviceTokenId,
                'New Prescription',
                "Dr. {$doctorName} issued your prescription {$prescription->prescription_number}.",
                [
                    'type'                => 'prescription_issued',
                    'prescription_id'     => (string) $prescription->id,
                    'prescription_number' => (string) $prescription->prescription_number,
                    'actionRoute'         => $actionRoute,
                ],
            );
        }
    }

    public function delete($id)
    {
        $prescription = Prescription::find($id);

        return $prescription->delete();
    }

    /**
     * The whole library, or the best matches by brand or generic name.
     */
    public function getAllMedicine(?string $search = null)
    {
        $term = addcslashes(trim((string) $search), '%_\\');

        return Medicine::query()
            ->when($search !== null, fn (Builder $query) => $query
                ->where('is_active', 1)
                ->where(fn (Builder $query) => $query
                    ->where('brand_name', 'like', "{$term}%")
                    ->orWhere('generic_name', 'like', "%{$term}%"))
                ->orderByRaw('CASE WHEN brand_name LIKE ? THEN 0 ELSE 1 END', ["{$term}%"])
                ->limit(30))
            ->orderBy('brand_name')
            ->get(['id', 'brand_name', 'generic_name', 'strength', 'type']);
    }

    public function saveAndNewPrescription()
    {
        // Dummy doctor & chamber for example
        $doctor = User::with(['medicine_doses', 'medicine_durations'])->where('id', Auth::user()->id)->first();
        $doctor = [
            'id'             => $doctor->id,
            'name'           => $doctor->name,
            'medicine_doses' => $doctor->medicine_doses()->active()->get()->map(function ($query) {
                return [
                    'label' => $query->name,
                    'value' => $query->name,
                ];
            }),
            'medicine_durations' => $doctor->medicine_durations()->active()->orderBy('days')->latest()->get()->map(function ($query) {
                return [
                    'label' => $query->name,
                    'value' => $query->name,
                ];
            }),
            'chamber' => $doctor->chamber,
        ];

        return [
            'doctor' => $doctor,
        ];
    }

    public function searchPatients(?string $search, ?int $patientId = null)
    {
        $patients = Patient::query()
            ->when(
                $patientId !== null,
                fn (Builder $query) => $query->whereKey($patientId),
                fn (Builder $query) => $query->matching((string) $search)->orderBy('name')->limit(20),
            )
            ->get();
        $patients->load(['vital', 'appointment', 'prescriptions' => function ($prescriptionQuery) {
            $prescriptionQuery->where('doctor_id', $this->doctor_id)
                ->latest(); // order prescriptions by latest
        }]);

        $patients = $patients->map(function ($patient) {
            return [
                'id'             => $patient->id,
                'name'           => $patient->name,
                'patient_number' => $patient->patient_number,
                'mobile'         => $patient->phone,
                'vital'          => $patient->vital,
                'prescriptions'  => $patient->prescriptions,
                'appointment'    => $patient->appointment,
                'gender'         => ucfirst(strtolower($patient->gender)),
                'age'            => $patient->age,
                'current_date'   => Carbon::now()->format('d-M-Y'),
            ];
        });

        return $patients;
    }

    private function validateGynaeHistory(array $data): array
    {
        return validator($data, [
            // Marriage
            'marital_status'    => 'nullable|string',
            'marriage_duration' => 'nullable|string',
            'consanguinity'     => 'nullable|string',

            // Menstrual
            'menarche_age'      => 'nullable|string',
            'lmp'               => 'nullable|date',
            'cycle'             => 'nullable|string',
            'flow'              => 'nullable|string',
            'dysmenorrhea'      => 'nullable|boolean',
            'contraceptive_use' => 'nullable|boolean',

            // Obstetrical
            'gravida'         => 'nullable|integer',
            'para'            => 'nullable|integer',
            'abortion'        => 'nullable|integer',
            'living_children' => 'nullable|integer',

            // Current Pregnancy
            'edd' => 'nullable|date',
            'anc' => 'nullable|string',
            // Notes
            'other_history' => 'nullable|string',
        ])->validate();
    }

    public function getPrescriMedication($id)
    {
        $medicines = PrescriptionMedicine::with(['medicines'])->where('prescription_id', $id)->get();

        return $medicines;
    }
}
