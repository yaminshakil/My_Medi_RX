<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\MedicationSchedule;
use App\Models\Patient;
use App\Models\PatientCaregiver;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\CaregiverInvitation;
use App\Services\Patients\MedicationDayDetailsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Lets a patient share a read-only view of their medicines with family or a caregiver.
 */
class FamilyAccessController extends Controller
{
    private const MOST_CAREGIVERS = 10;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $patient = $this->patient($user);

        return Inertia::render('Patient/Family/Index', [
            'hasProfile' => $patient !== null,
            'caregivers' => $patient ? $patient->caregivers()->with('user:id,name')->latest('id')->get()
                ->map(fn (PatientCaregiver $caregiver): array => [
                    'id'           => $caregiver->id,
                    'name'         => $caregiver->user?->name,
                    'email'        => $caregiver->email,
                    'relationship' => $caregiver->relationship,
                    'accepted'     => $caregiver->accepted_at !== null,
                ]) : [],
            'shared' => PatientCaregiver::query()
                ->with('patient:id,name')
                ->whereHas('patient')
                ->where(fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->orWhere(fn (Builder $query) => $query->whereNull('accepted_at')->where('email', strtolower($user->email))))
                ->latest('id')
                ->get()
                ->map(fn (PatientCaregiver $caregiver): array => [
                    'id'       => $caregiver->id,
                    'name'     => $caregiver->patient->name,
                    'accepted' => $caregiver->accepted_at !== null,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim($request->string('email')->toString()))]);
        $data = $request->validate([
            'email'        => ['required', 'email', 'max:255'],
            'relationship' => ['required', 'string', 'max:50'],
        ]);
        $patient = $this->patient($request->user());
        abort_if($patient === null, 404);

        if ($data['email'] === strtolower($request->user()->email)) {
            throw ValidationException::withMessages(['email' => 'This is your own email address.']);
        }

        if ($patient->caregivers()->where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages(['email' => 'You already invited this person.']);
        }

        if ($patient->caregivers()->count() >= self::MOST_CAREGIVERS) {
            throw ValidationException::withMessages(['email' => 'You can invite up to '.self::MOST_CAREGIVERS.' people. Remove someone first.']);
        }

        $patient->caregivers()->create($data);
        $name = $patient->name;

        defer(function () use ($data, $name): void {
            try {
                Notification::route('mail', $data['email'])->notify(new CaregiverInvitation($name));
            } catch (Throwable $error) {
                report($error);
            }
        });

        return back();
    }

    public function accept(Request $request, int $caregiver): RedirectResponse
    {
        PatientCaregiver::query()
            ->whereNull('accepted_at')
            ->where('email', strtolower($request->user()->email))
            ->findOrFail($caregiver)
            ->update(['user_id' => $request->user()->id, 'accepted_at' => now()]);

        return back();
    }

    /**
     * Either side may end it: the patient, or the person who was invited.
     */
    public function destroy(Request $request, int $caregiver): RedirectResponse
    {
        $user = $request->user();

        PatientCaregiver::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('patient_id', Patient::query()->where('user_id', $user->id)->select('id'))
                ->orWhere('user_id', $user->id)
                ->orWhere(fn (Builder $query) => $query->whereNull('accepted_at')->where('email', strtolower($user->email))))
            ->findOrFail($caregiver)
            ->delete();

        return redirect()->route('patient.care.family');
    }

    public function show(Request $request, int $caregiver, MedicationDayDetailsService $day): Response
    {
        $access = PatientCaregiver::query()
            ->whereNotNull('accepted_at')
            ->where('user_id', $request->user()->id)
            ->whereHas('patient')
            ->findOrFail($caregiver);
        $patient = $access->patient;

        return Inertia::render('Patient/Family/Show', [
            'id'            => $access->id,
            'name'          => $patient->name,
            'today'         => $day->getDayDetails($patient->id, today()->toDateString())['items'],
            'prescriptions' => $patient->prescriptions()
                ->where('status', 'issued')
                ->with('doctor:id,name')
                ->limit(20)
                ->get()
                ->map(fn (Prescription $prescription): array => [
                    'uuid'          => $prescription->uuid,
                    'number'        => $prescription->prescription_number,
                    'doctor'        => $prescription->doctor?->name,
                    'issued_on'     => $prescription->created_at->toDateString(),
                    'followup_date' => $prescription->followup_date?->toDateString(),
                ]),
            'medicines' => $patient->medications()
                ->where('status', 'active')
                ->with('schedules')
                ->orderBy('medicine_name')
                ->get()
                ->map(fn (PatientMedication $medicine): array => [
                    'id'           => $medicine->id,
                    'name'         => trim($medicine->medicine_name.' '.$medicine->strength),
                    'dosage'       => $medicine->dosage,
                    'instructions' => $medicine->instructions,
                    'end_date'     => $medicine->end_date?->toDateString(),
                    'times'        => $medicine->schedules
                        ->where('is_active', true)
                        ->map(fn (MedicationSchedule $schedule): string => substr((string) $schedule->scheduled_time, 0, 5))
                        ->sort()->values(),
                ]),
        ]);
    }

    private function patient(User $user): ?Patient
    {
        return Patient::query()->where('user_id', $user->id)->first();
    }
}
