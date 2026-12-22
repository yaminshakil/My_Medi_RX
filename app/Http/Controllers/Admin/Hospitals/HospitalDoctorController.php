<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\HospitalDoctorRequest;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\User;
use App\Rules\BmdcNumber;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\HospitalDashboardService;
use App\Services\Hospitals\HospitalDoctors;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The hospital's own list of doctors. */
class HospitalDoctorController extends Controller
{
    public function __construct(
        private readonly CurrentHospital $currentHospital,
        private readonly HospitalDoctors $doctors,
        private readonly HospitalDashboardService $dashboard,
    ) {}

    public function index(Request $request): Response
    {
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $hospital = $this->currentHospital->fromRequest($request);
        $search = trim($request->string('search')->toString());
        $today = $hospital ? collect($this->dashboard->onDuty($hospital, CarbonImmutable::now()))->unique('doctorId')->keyBy('doctorId') : collect();

        return Inertia::render('Admin/Hospitals/Doctors/Index', [
            'hospital'    => $hospital?->only(['id', 'hospital_name']),
            'hospitals'   => $this->currentHospital->choices($request->user()),
            'filters'     => ['search' => $search],
            'departments' => $hospital?->departments()->where('status', true)->orderBy('name')->get(['id', 'name']) ?? [],
            'doctors'     => $hospital
                ? $this->doctors->query($hospital)
                    ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                        ->where('name', 'like', "%{$search}%")
                        ->orWhereHas('doctor', fn ($profile) => $profile
                            ->where('registration_no', 'like', "%{$search}%")
                            ->orWhere('specialization', 'like', "%{$search}%"))))
                    ->with([
                        'doctor',
                        'departments' => fn ($query) => $query->where('departments.hospital_id', $hospital->id),
                        'chambers'    => fn ($query) => $query->where('hospital_id', $hospital->id)->whereNull('ended_at'),
                    ])
                    ->orderBy('name')
                    ->paginate(20)
                    ->withQueryString()
                    ->through(fn (User $doctor): array => $this->present($hospital, $doctor, $today->get($doctor->id)['state'] ?? null))
                : null,
        ]);
    }

    /** Finds a doctor by BMDC number, so an existing account is reused. */
    public function lookup(Request $request): JsonResponse
    {
        $request->merge(['registration_no' => BmdcNumber::normalize($request->input('registration_no'))]);
        $data = $request->validate(['registration_no' => ['required', 'string', new BmdcNumber]]);
        $hospital = $this->currentHospital->fromRequest($request);
        abort_if($hospital === null, 404);

        $profile = Doctor::query()->with('user:id,name')->where('registration_no', $data['registration_no'])->first();

        return response()->json([
            'registration_no' => $data['registration_no'],
            'doctor'          => $profile?->user === null ? null : [
                'name'           => $profile->user->name,
                'qualification'  => $profile->qualification,
                'specialization' => $profile->specialization,
                'designation'    => $profile->designation,
                'listed'         => $this->doctors->query($hospital)->whereKey($profile->user_id)->exists(),
            ],
        ]);
    }

    public function store(HospitalDoctorRequest $request): RedirectResponse
    {
        $hospital = $this->hospital($request);
        $doctor = $this->doctors->add($hospital, $request->validated());

        return back()->with('success', $doctor->wasRecentlyCreated
            ? "{$doctor->name} is added. An invitation email is on its way."
            : "{$doctor->name} is added.");
    }

    public function update(HospitalDoctorRequest $request, int $doctor): RedirectResponse
    {
        $hospital = $this->hospital($request);
        $this->doctors->update($hospital, $this->doctors->find($hospital, $doctor), $request->validated());

        return back()->with('success', 'Doctor details saved.');
    }

    public function destroy(Request $request, int $doctor): RedirectResponse
    {
        $hospital = $this->hospital($request);
        $this->doctors->remove($hospital, $this->doctors->find($hospital, $doctor));

        return back()->with('success', 'Doctor removed from your list. Past records are kept.');
    }

    public function invite(Request $request, int $doctor): RedirectResponse
    {
        $hospital = $this->hospital($request);
        $doctor = $this->doctors->find($hospital, $doctor);
        abort_unless($this->doctors->mayEditProfile($hospital, $doctor), 404);
        $this->doctors->invite($hospital, $doctor, withPassword: true);

        return back()->with('success', "A new invitation is on its way to {$doctor->email}.");
    }

    private function hospital(Request $request): Hospital
    {
        $hospital = $this->currentHospital->fromRequest($request);
        abort_if($hospital === null, 404);

        if ($request->filled('department_id')) {
            abort_unless($hospital->departments()->whereKey($request->integer('department_id'))->exists(), 404);
        }

        return $hospital;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Hospital $hospital, User $doctor, ?string $state): array
    {
        /** @var DoctorChamber|null $chamber */
        $chamber = $doctor->chambers->first();
        $mayEditProfile = $this->doctors->mayEditProfile($hospital, $doctor);

        return [
            'id'              => $doctor->id,
            'name'            => $doctor->name,
            'registration_no' => $doctor->doctor?->registration_no,
            'qualification'   => $doctor->doctor?->qualification,
            'specialization'  => $doctor->doctor?->specialization,
            'designation'     => $doctor->doctor?->designation,
            'gender'          => $doctor->doctor?->gender,
            // Contact details of doctors with their own account stay with them.
            'phone'       => $mayEditProfile ? $doctor->doctor?->phone : null,
            'email'       => $mayEditProfile ? $doctor->email : null,
            'invited'     => $mayEditProfile,
            'state'       => $state,
            'departments' => $doctor->departments->map(fn (Department $department): array => [
                'id'        => $department->id,
                'name'      => $department->name,
                'room'      => $department->pivot->room_number,
                'extension' => $department->pivot->extension_number,
            ])->values(),
            'fee'          => $chamber?->fee,
            'followup_fee' => $chamber?->followup_fee,
            'schedules'    => $chamber?->schedules ?? [],
        ];
    }
}
