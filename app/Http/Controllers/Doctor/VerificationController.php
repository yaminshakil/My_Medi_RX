<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\DoctorVerificationDocument;
use App\Models\User;
use App\Notifications\PharmacyNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where a new doctor sends certificates and sees whether the account is approved.
 */
class VerificationController extends Controller
{
    private const MAX_DOCUMENTS = 10;

    public function show(Request $request): Response
    {
        $doctor = $this->doctor($request);

        return Inertia::render('Doctor/Verification', [
            'doctor' => [
                'registration_no'     => $doctor->registration_no,
                'verification_status' => $doctor->verification_status ?? 'pending',
                'verification_note'   => $doctor->verification_note,
                'documents'           => $doctor->verificationDocuments()->latest('id')->get(['id', 'document_type', 'original_name', 'created_at']),
            ],
            'types' => DoctorVerificationDocument::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'document_type' => ['required', Rule::in(DoctorVerificationDocument::TYPES)],
            'document'      => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);
        $doctor = $this->doctor($request);

        if ($doctor->verificationDocuments()->count() >= self::MAX_DOCUMENTS) {
            return back()->withErrors(['document' => 'You can send up to '.self::MAX_DOCUMENTS.' files. Delete one first.']);
        }

        $doctor->verificationDocuments()->create([
            'document_type' => $data['document_type'],
            'original_name' => mb_substr($data['document']->getClientOriginalName(), 0, 200),
            'path'          => $data['document']->store("doctor-verification/{$doctor->id}", DoctorVerificationDocument::DISK),
        ]);

        // A rejected doctor who answers with a new document is looked at again.
        if ($doctor->verification_status === 'rejected') {
            $doctor->forceFill(['verification_status' => 'pending'])->save();
        }

        if (! $doctor->isApproved()) {
            Notification::send(
                User::query()->whereHas('roles', fn ($query) => $query->where('name', 'Admin'))->get(),
                new PharmacyNotice('doctor_documents', 'A doctor is waiting for approval', "{$request->user()->name} sent a document to be checked.", route('admin.doctor-verifications.show', $doctor->id, false)),
            );
        }

        return back()->with('success', 'Document sent. An administrator will check it.');
    }

    public function file(Request $request, DoctorVerificationDocument $document): mixed
    {
        abort_unless($document->doctor_id === $request->user()->doctor?->id, 404);

        return Storage::disk(DoctorVerificationDocument::DISK)->response($document->path, $document->original_name);
    }

    public function destroy(Request $request, DoctorVerificationDocument $document): RedirectResponse
    {
        abort_unless($document->doctor_id === $request->user()->doctor?->id, 404);

        if ($document->doctor->isApproved()) {
            return back()->with('error', 'Documents of an approved account are kept.');
        }

        Storage::disk(DoctorVerificationDocument::DISK)->delete($document->path);
        $document->delete();

        return back()->with('success', 'Document deleted.');
    }

    private function doctor(Request $request): Doctor
    {
        return $request->user()->doctor()->firstOrCreate([])->refresh();
    }
}
