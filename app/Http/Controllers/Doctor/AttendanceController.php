<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorAttendance;
use App\Models\Hospital;
use App\Services\Doctors\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(Request $request): Response
    {
        $doctor = $request->user();

        return Inertia::render('Doctor/Attendance', [
            'hasDevice' => $doctor->passkeys()->exists(),
            'openId'    => $this->attendance->open($doctor)?->id,
            'hospitals' => $this->attendance->hospitals($doctor)->map(fn (Hospital $hospital): array => [
                'id'          => $hospital->id,
                'name'        => $hospital->hospital_name,
                'address'     => $hospital->address,
                'radius'      => $hospital->attendance_radius,
                'hasLocation' => $hospital->latitude !== null && $hospital->longitude !== null,
            ])->values(),
            'visits' => DoctorAttendance::query()
                ->with('hospital:id,hospital_name')
                ->where('doctor_id', $doctor->id)
                ->latest('checked_in_at')
                ->limit(30)
                ->get()
                ->map(fn (DoctorAttendance $visit): array => [
                    'id'             => $visit->id,
                    'hospital'       => $visit->hospital?->hospital_name,
                    'checked_in_at'  => $visit->checked_in_at->toIso8601String(),
                    'checked_out_at' => $visit->checked_out_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['hospital_id' => ['required', 'integer'], ...$this->proofRules()]);
        $this->attendance->checkIn($request->user(), (int) $data['hospital_id'], $this->place($data), $data['device'], $request->session());

        return response()->json(['message' => 'Checked in.'], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate($this->proofRules());
        $this->attendance->checkOut($request->user(), $this->place($data), $data['device'], $request->session());

        return response()->json(['message' => 'Checked out.']);
    }

    /**
     * @return array<string, list<string>>
     */
    private function proofRules(): array
    {
        return [
            'latitude'                  => ['required', 'numeric', 'between:-90,90'],
            'longitude'                 => ['required', 'numeric', 'between:-180,180'],
            'accuracy'                  => ['required', 'numeric', 'min:0'],
            'device'                    => ['required', 'array'],
            'device.credential_id'      => ['required', 'string', 'max:512'],
            'device.client_data'        => ['required', 'string', 'max:4000'],
            'device.authenticator_data' => ['required', 'string', 'max:4000'],
            'device.signature'          => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{latitude: float, longitude: float, accuracy: float}
     */
    private function place(array $data): array
    {
        return [
            'latitude'  => (float) $data['latitude'],
            'longitude' => (float) $data['longitude'],
            'accuracy'  => (float) $data['accuracy'],
        ];
    }
}
