<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Models\DoctorAttendance;
use App\Services\Hospitals\CurrentHospital;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets a hospital see who came and when, and set where attendance counts.
 */
class DoctorAttendanceController extends Controller
{
    public function __construct(private readonly CurrentHospital $currentHospital) {}

    public function index(Request $request): Response
    {
        $data = $request->validate([
            'date'        => ['nullable', 'date_format:Y-m-d'],
            'hospital_id' => ['nullable', 'integer'],
        ]);
        $hospital = $this->currentHospital->resolve($request->user(), isset($data['hospital_id']) ? (int) $data['hospital_id'] : null);
        $date = $data['date'] ?? today()->toDateString();

        return Inertia::render('Admin/Hospitals/Attendance', [
            'date'     => $date,
            'hospital' => $hospital ? [
                'id'        => $hospital->id,
                'name'      => $hospital->hospital_name,
                'latitude'  => $hospital->latitude,
                'longitude' => $hospital->longitude,
                'radius'    => $hospital->attendance_radius,
            ] : null,
            'visits' => $hospital ? DoctorAttendance::query()
                ->with('doctor:id,name')
                ->where('hospital_id', $hospital->id)
                ->whereDate('checked_in_at', $date)
                ->orderBy('checked_in_at')
                ->get()
                ->map(fn (DoctorAttendance $visit): array => [
                    'id'                 => $visit->id,
                    'doctor'             => $visit->doctor?->name,
                    'checked_in_at'      => $visit->checked_in_at->toIso8601String(),
                    'check_in_distance'  => $visit->check_in_distance,
                    'checked_out_at'     => $visit->checked_out_at?->toIso8601String(),
                    'check_out_distance' => $visit->check_out_distance,
                ]) : [],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hospital_id' => ['required', 'integer'],
            'latitude'    => ['required', 'numeric', 'between:-90,90'],
            'longitude'   => ['required', 'numeric', 'between:-180,180'],
            'radius'      => ['required', 'integer', 'between:50,1000'],
        ]);
        $hospital = $this->currentHospital->resolve($request->user(), (int) $data['hospital_id']);
        abort_if($hospital === null, 404);
        $hospital->forceFill([
            'latitude'          => $data['latitude'],
            'longitude'         => $data['longitude'],
            'attendance_radius' => $data['radius'],
        ])->save();

        return back()->with('success', 'Attendance area saved.');
    }
}
