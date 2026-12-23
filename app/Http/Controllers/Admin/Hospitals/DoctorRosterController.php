<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\DoctorAvailabilityRequest;
use App\Http\Requests\Hospital\DoctorLeaveRequest;
use App\Http\Requests\Hospital\DoctorRosterRequest;
use App\Http\Requests\Hospital\DoctorShiftRequest;
use App\Models\Appointment;
use App\Models\Department;
use App\Models\DoctorAvailability;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\DoctorShift;
use App\Models\Hospital;
use App\Models\User;
use App\Services\Hospitals\ShiftTimes;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DoctorRosterController extends Controller
{
    /**
     * Platform admins may manage any hospital; everyone else needs one of the
     * roster permissions and may only manage the hospital their account owns.
     */
    private function assertHospitalAccess(Request $request, int $hospitalId): void
    {
        $user = $request->user();
        abort_unless($user, 401);

        if ($user->can('manage all hospitals')) {
            return;
        }

        abort_unless(
            $user->can('manage doctor shifts')
                || $user->can('manage doctor availability')
                || $user->can('manage doctor rosters')
                || $user->can('approve doctor leaves')
                || $user->can('request doctor leave'),
            403,
        );

        abort_unless($user->hospital?->id === $hospitalId, 403, 'You can only manage your own hospital.');
    }

    /**
     * The hospital a non-admin is limited to, or null for platform admins.
     * A user without a hospital is limited to none (id 0 matches nothing).
     */
    private function ownHospitalId(Request $request): ?int
    {
        $user = $request->user();

        return $user->can('manage all hospitals') ? null : ($user->hospital?->id ?? 0);
    }

    private function assertDoctorDepartment(int $hospitalId, int $departmentId, int $doctorId): void
    {
        $department = Department::query()->whereKey($departmentId)
            ->where('hospital_id', $hospitalId)->first();
        $this->require($department !== null, 'Department does not belong to this hospital.');

        // The current staff-mapping feature uses a department-doctor pivot.
        // Confirm the relationship name in your Department model; change doctors() if needed.
        $assigned = method_exists($department, 'doctors')
            ? $department->doctors()->where('users.id', $doctorId)->exists()
            : User::query()->whereKey($doctorId)->exists();

        $this->require($assigned, 'Doctor is not assigned to the selected department.');
    }

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->can('view doctor availability')
            || $request->user()?->can('manage doctor availability')
            || $request->user()?->can('manage doctor rosters')
            || $request->user()?->can('manage doctor shifts')
            || $request->user()?->can('approve doctor leaves'), 403);

        // Non-admins always see their own hospital, whatever the filter says.
        $hospitalId = $this->ownHospitalId($request)
            ?? ($request->filled('hospital_id') ? $request->integer('hospital_id') : null);

        return Inertia::render('Admin/Hospitals/DoctorRoster/Index', [
            'shifts' => DoctorShift::query()->when($hospitalId !== null, fn ($q) => $q->where('hospital_id', $hospitalId))
                ->orderBy('name')->get(),
            'availabilities' => DoctorAvailability::query()->with(['doctor:id,name', 'department:id,name', 'shift:id,name'])
                ->when($hospitalId !== null, fn ($q) => $q->where('hospital_id', $hospitalId))
                ->orderBy('day_of_week')->paginate(15)->withQueryString(),
            'rosters' => DoctorRoster::query()->with(['doctor:id,name', 'department:id,name', 'shift:id,name'])
                ->when($hospitalId !== null, fn ($q) => $q->where('hospital_id', $hospitalId))
                ->orderByDesc('roster_date')->paginate(15, ['*'], 'roster_page')->withQueryString(),
            'leaves' => DoctorLeave::query()->with(['doctor:id,name', 'approver:id,name'])
                ->when($hospitalId !== null, fn ($q) => $q->where('hospital_id', $hospitalId))
                ->orderByDesc('start_date')->paginate(15, ['*'], 'leave_page')->withQueryString()
                ->through(fn (DoctorLeave $leave): DoctorLeave => $leave->setAttribute('booked', $leave->status === 'pending' ? $this->bookedDuring($leave) : 0)),
            'filters'   => ['hospital_id' => $hospitalId ?: null],
            'days'      => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'hospitals' => Hospital::query()
                ->select('id', 'hospital_name')
                ->when($this->ownHospitalId($request) !== null, fn ($q) => $q->whereKey($this->ownHospitalId($request)))
                ->orderBy('hospital_name')
                ->get(),
        ]);
    }

    public function storeShift(DoctorShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->assertHospitalAccess($request, (int) $data['hospital_id']);
        DoctorShift::create($data);

        return back()->with('success', 'Shift created successfully.');
    }

    public function updateShift(DoctorShiftRequest $request, DoctorShift $shift): RedirectResponse
    {
        $this->assertHospitalAccess($request, (int) $shift->hospital_id);
        $this->require((int) $request->validated()['hospital_id'] === (int) $shift->hospital_id, 'Hospital cannot be changed.');
        $shift->update($request->validated());

        return back()->with('success', 'Shift updated successfully.');
    }

    public function deleteShift(Request $request, DoctorShift $shift): RedirectResponse
    {
        abort_unless($request->user()?->can('manage doctor shifts'), 403);
        $this->assertHospitalAccess($request, (int) $shift->hospital_id);
        $this->require(! ($shift->availabilities()->exists() || $shift->rosters()->exists()), 'Remove shift assignments before deleting this shift.');
        $shift->delete();

        return back()->with('success', 'Shift deleted.');
    }

    public function storeAvailability(DoctorAvailabilityRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->assertHospitalAccess($request, (int) $data['hospital_id']);
        $this->assertDoctorDepartment((int) $data['hospital_id'], (int) $data['department_id'], (int) $data['doctor_id']);
        $this->assertShiftHospital($data['shift_id'] ?? null, (int) $data['hospital_id']);
        $this->assertAvailabilityNoOverlap($data);
        DoctorAvailability::create($data);

        return back()->with('success', 'Weekly availability saved.');
    }

    public function updateAvailability(DoctorAvailabilityRequest $request, DoctorAvailability $availability): RedirectResponse
    {
        $data = $request->validated();
        $this->assertHospitalAccess($request, (int) $availability->hospital_id);
        $this->require((int) $data['hospital_id'] === (int) $availability->hospital_id, 'Hospital cannot be changed.');
        $this->assertDoctorDepartment((int) $data['hospital_id'], (int) $data['department_id'], (int) $data['doctor_id']);
        $this->assertShiftHospital($data['shift_id'] ?? null, (int) $data['hospital_id']);
        $this->assertAvailabilityNoOverlap($data, $availability->id);
        $availability->update($data);

        return back()->with('success', 'Weekly availability updated.');
    }

    public function deleteAvailability(Request $request, DoctorAvailability $availability): RedirectResponse
    {
        abort_unless($request->user()?->can('manage doctor availability'), 403);
        $this->assertHospitalAccess($request, (int) $availability->hospital_id);
        $availability->delete();

        return back()->with('success', 'Availability deleted.');
    }

    public function storeRoster(DoctorRosterRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->assertHospitalAccess($request, (int) $data['hospital_id']);
        $this->assertDoctorDepartment((int) $data['hospital_id'], (int) $data['department_id'], (int) $data['doctor_id']);
        $this->assertShiftHospital($data['shift_id'] ?? null, (int) $data['hospital_id']);
        $this->assertRosterAvailable($data);
        DoctorRoster::create($data + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Roster duty assigned.');
    }

    public function updateRoster(DoctorRosterRequest $request, DoctorRoster $roster): RedirectResponse
    {
        $data = $request->validated();
        $this->assertHospitalAccess($request, (int) $roster->hospital_id);
        $this->require((int) $data['hospital_id'] === (int) $roster->hospital_id, 'Hospital cannot be changed.');
        $this->assertDoctorDepartment((int) $data['hospital_id'], (int) $data['department_id'], (int) $data['doctor_id']);
        $this->assertShiftHospital($data['shift_id'] ?? null, (int) $data['hospital_id']);
        $this->assertRosterAvailable($data, $roster->id);
        $roster->update($data);

        return back()->with('success', 'Roster updated.');
    }

    public function deleteRoster(Request $request, DoctorRoster $roster): RedirectResponse
    {
        abort_unless($request->user()?->can('manage doctor rosters'), 403);
        $this->assertHospitalAccess($request, (int) $roster->hospital_id);
        $roster->delete();

        return back()->with('success', 'Roster deleted.');
    }

    public function storeLeave(DoctorLeaveRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->assertHospitalAccess($request, (int) $data['hospital_id']);
        $this->require(
            Department::query()
                ->where('hospital_id', $data['hospital_id'])
                ->whereHas('doctors', fn ($q) => $q->where('users.id', $data['doctor_id']))
                ->exists(),
            'Doctor is not assigned to a department of this hospital.',
        );
        $data['status'] = 'pending';
        DoctorLeave::create($data);

        return back()->with('success', 'Leave request submitted for approval.');
    }

    public function approveLeave(Request $request, DoctorLeave $leave): RedirectResponse
    {
        abort_unless($request->user()?->can('approve doctor leaves'), 403);
        $this->assertHospitalAccess($request, (int) $leave->hospital_id);
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Only pending leave requests can be approved.']);
        }

        // Refuse approval if it conflicts with booked duties. Review appointments before extending this rule.
        $conflict = DoctorRoster::where('doctor_id', $leave->doctor_id)
            ->where('hospital_id', $leave->hospital_id)
            ->where('status', 'scheduled')
            ->whereBetween('roster_date', [$leave->start_date, $leave->end_date])
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages(['leave' => 'This leave overlaps a scheduled duty. Reassign or cancel that duty first.']);
        }

        $booked = $this->bookedDuring($leave);

        if ($booked > 0 && ! $request->boolean('confirmed')) {
            throw ValidationException::withMessages(['leave' => "{$booked} booked ".Str::plural('appointment', $booked).' fall in this leave. Move or cancel them, or confirm that you approve anyway.']);
        }

        $leave->update([
            'status'      => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Leave approved.');
    }

    public function rejectLeave(Request $request, DoctorLeave $leave): RedirectResponse
    {
        abort_unless($request->user()?->can('approve doctor leaves'), 403);
        $this->assertHospitalAccess($request, (int) $leave->hospital_id);
        $this->require($leave->status === 'pending', 'Only pending leave requests can be rejected.');
        $leave->update([
            'status'      => 'rejected',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'review_note' => $request->string('review_note')->toString(),
        ]);

        return back()->with('success', 'Leave rejected.');
    }

    /** A refused action is explained on the page itself. */
    private function require(bool $isFine, string $message): void
    {
        if (! $isFine) {
            throw ValidationException::withMessages(['roster' => $message]);
        }
    }

    /** Patients already booked with the doctor at this hospital while they would be away. */
    private function bookedDuring(DoctorLeave $leave): int
    {
        return Appointment::query()
            ->whereIn('chamber_id', DoctorChamber::query()->where('hospital_id', $leave->hospital_id)->where('doctor_id', $leave->doctor_id)->select('id'))
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereDate('appointment_date', '>=', max($leave->start_date->toDateString(), today()->toDateString()))
            ->whereDate('appointment_date', '<=', $leave->end_date->toDateString())
            ->when($leave->start_time, fn ($query) => $query->whereTime('appointment_time', '>=', $leave->start_time)->whereTime('appointment_time', '<', $leave->end_time))
            ->count();
    }

    private function assertShiftHospital(?int $shiftId, int $hospitalId): void
    {
        if (! $shiftId) {
            return;
        }
        $this->require(DoctorShift::whereKey($shiftId)->where('hospital_id', $hospitalId)->exists(), 'Shift does not belong to this hospital.');
    }

    private function assertAvailabilityNoOverlap(array $data, ?int $ignoreId = null): void
    {
        $new = ['day' => (int) $data['day_of_week'], 'start' => $data['start_time'], 'end' => $data['end_time']];
        $overlap = DoctorAvailability::where('hospital_id', $data['hospital_id'])
            ->where('doctor_id', $data['doctor_id'])
            ->where('is_available', true)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get()
            // Saturday night runs into Sunday, so the week is compared with the one before and after it.
            ->contains(fn (DoctorAvailability $hours): bool => collect([-7, 0, 7])->contains(fn (int $week): bool => ShiftTimes::overlap($new, [
                'day' => $hours->day_of_week + $week, 'start' => $hours->start_time, 'end' => $hours->end_time,
            ])));

        if ($data['is_available'] && $overlap) {
            throw ValidationException::withMessages(['start_time' => 'This time overlaps another weekly availability entry.']);
        }
    }

    private function assertRosterAvailable(array $data, ?int $ignoreId = null): void
    {
        if ($data['status'] === 'cancelled') {
            return;
        }

        $day = CarbonImmutable::parse($data['roster_date'])->startOfDay();
        $new = ['day' => 0, 'start' => $data['start_time'], 'end' => $data['end_time']];
        $roster = DoctorRoster::where('hospital_id', $data['hospital_id'])
            ->where('doctor_id', $data['doctor_id'])
            ->whereDate('roster_date', '>=', $day->subDay()->toDateString())
            ->whereDate('roster_date', '<=', $day->addDay()->toDateString())
            ->where('status', 'scheduled')
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get()
            ->contains(fn (DoctorRoster $duty): bool => ShiftTimes::overlap($new, [
                'day' => (int) $day->diffInDays($duty->roster_date->startOfDay(), false), 'start' => $duty->start_time, 'end' => $duty->end_time,
            ]));

        $leave = DoctorLeave::where('hospital_id', $data['hospital_id'])
            ->where('doctor_id', $data['doctor_id'])
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $data['roster_date'])
            ->whereDate('end_date', '>=', $data['roster_date'])
            ->exists();

        if ($roster) {
            throw ValidationException::withMessages(['start_time' => 'Doctor already has an overlapping roster duty.']);
        }
        if ($leave) {
            throw ValidationException::withMessages(['roster_date' => 'Doctor is on approved leave for this date.']);
        }
    }
}
