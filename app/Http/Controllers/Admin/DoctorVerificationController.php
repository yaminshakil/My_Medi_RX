<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\DoctorVerificationDocument;
use App\Models\Hospital;
use App\Models\Pharmacy;
use App\Notifications\DoctorReviewed;
use App\Services\Admin\AuditTrail;
use App\Services\Admin\Staff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * New doctors wait here until someone has checked their BMDC number and papers.
 */
class DoctorVerificationController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...Doctor::VERIFICATION_STATUSES, 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'pending';
        $search = $filters['search'] ?? null;

        return Inertia::render('Admin/DoctorVerifications/Index', [
            'doctors' => Doctor::query()
                ->whereHas('user')
                ->with(['user' => fn ($query) => $query->select('id', 'name', 'email', 'mobile')->without('profileImage')])
                ->withCount('verificationDocuments')
                ->when($status !== 'all', fn (Builder $query) => $query->where('verification_status', $status))
                ->when($search, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('registration_no', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
                ->orderBy('created_at')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Doctor $doctor): array => [
                    'id'              => $doctor->id,
                    'name'            => $doctor->user->name,
                    'email'           => $doctor->user->email,
                    'registration_no' => $doctor->registration_no,
                    'specialization'  => $doctor->specialization,
                    'status'          => $doctor->verification_status,
                    'documents'       => $doctor->verification_documents_count,
                    'created_at'      => $doctor->created_at?->toDateString(),
                ]),
            'filters' => ['status' => $status, 'search' => $search],
            'waiting' => [
                'doctors'    => Doctor::query()->whereHas('user')->where('verification_status', 'pending')->count(),
                'hospitals'  => Hospital::query()->where('verification_status', 'pending')->count(),
                'pharmacies' => Pharmacy::query()->where('status', 'pending')->count(),
            ],
            'canVerifyFacilities' => Staff::can($request->user(), 'staff.facilities.verify'),
        ]);
    }

    public function show(Doctor $doctor): Response
    {
        $doctor->load(['user.specialties:id,name', 'user.chambers', 'educations', 'experiences', 'verificationDocuments', 'verifier']);

        return Inertia::render('Admin/DoctorVerifications/Show', [
            'doctor' => [
                ...$doctor->only(['id', 'phone', 'registration_no', 'gender', 'specialization', 'designation', 'qualification', 'working_institute', 'experience_years', 'verification_status', 'verification_note']),
                'name'        => $doctor->user->name,
                'email'       => $doctor->user->email,
                'mobile'      => $doctor->user->mobile,
                'joined'      => $doctor->created_at?->toDateString(),
                'verified_at' => $doctor->verified_at?->toIso8601String(),
                'verified_by' => $doctor->verifier?->name,
                'specialties' => $doctor->user->specialties->pluck('name'),
                'chambers'    => $doctor->user->chambers->map->only(['id', 'name', 'city', 'address']),
                'educations'  => $doctor->educations->map->only(['id', 'degree', 'institute', 'year', 'country']),
                'experiences' => $doctor->experiences->map->only(['id', 'position', 'hospital_name', 'from_year', 'to_year']),
                'documents'   => $doctor->verificationDocuments->map->only(['id', 'document_type', 'original_name', 'created_at']),
            ],
            // Two accounts with one BMDC number means one of them is not that doctor.
            'sameNumber' => filled($doctor->registration_no)
                ? Doctor::query()->with('user')->whereHas('user')->where('registration_no', $doctor->registration_no)->whereKeyNot($doctor->id)->get()->map(fn (Doctor $other): string => $other->user->name.' ('.$other->user->email.')')
                : [],
        ]);
    }

    public function file(DoctorVerificationDocument $document): mixed
    {
        return Storage::disk(DoctorVerificationDocument::DISK)->response($document->path, $document->original_name);
    }

    public function update(Request $request, Doctor $doctor): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note'   => ['nullable', 'required_if:status,rejected', 'string', 'max:1000'],
        ], ['note.required_if' => 'Write the reason, so the doctor knows what to correct.']);

        if ($data['status'] === 'approved' && blank($doctor->registration_no)) {
            return back()->withErrors(['status' => 'This doctor has not given a BMDC number yet, so the account cannot be approved.']);
        }

        if ($data['status'] === 'approved' && $doctor->verificationDocuments()->doesntExist()) {
            return back()->withErrors(['status' => 'This doctor has not sent any document yet. Ask for the BMDC certificate before approving.']);
        }

        $doctor->forceFill([
            'verification_status' => $data['status'],
            'verification_note'   => $data['note'] ?? null,
            'verified_by'         => $request->user()->id,
            'verified_at'         => now(),
        ])->save();

        AuditTrail::describe("Doctor {$doctor->user->name} was {$data['status']}", $doctor);

        // A mail problem must not undo the decision.
        defer(fn () => rescue(fn () => $doctor->user->notify(new DoctorReviewed($data['status'] === 'approved', $data['note'] ?? null))));

        return to_route('admin.doctor-verifications.index')->with('success', $data['status'] === 'approved' ? 'Doctor approved.' : 'Doctor rejected.');
    }
}
