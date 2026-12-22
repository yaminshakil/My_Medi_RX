<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\HospitalVerificationDocument;
use App\Notifications\HospitalReviewed;
use App\Services\Admin\Staff;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\HospitalRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A hospital uploads its licences here and sees the outcome. Only the routes
 * open to administrators can approve, reject or suspend.
 */
class HospitalVerificationController extends Controller
{
    public const DISK = 'local';

    public function __construct(
        private readonly CurrentHospital $currentHospital,
        private readonly HospitalRegistration $registration,
    ) {}

    public function show(Request $request, string $uuid): Response
    {
        $hospital = $this->hospital($request, $uuid)
            ->load(['hospitalType:id,name', 'verificationDocuments' => fn ($query) => $query->latest('id')]);

        return Inertia::render('Admin/Hospitals/Verification', [
            'hospital'      => $hospital,
            'documentTypes' => config('hospital.document_types'),
            'requiredTypes' => config('hospital.required_document_types'),
            'canReview'     => Staff::can($request->user(), 'staff.facilities.verify'),
        ]);
    }

    public function uploadDocument(Request $request, string $uuid): RedirectResponse
    {
        $hospital = $this->hospital($request, $uuid);

        $data = $request->validate([
            'document_type'   => ['required', 'string', Rule::in(array_keys(config('hospital.document_types')))],
            'document_title'  => ['nullable', 'string', 'max:255'],
            'document_number' => ['nullable', 'string', 'max:255'],
            'document'        => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'issued_at'       => ['nullable', 'date', 'before_or_equal:today'],
            'expires_at'      => ['nullable', 'date', 'after:today', Rule::when($request->filled('issued_at'), 'after_or_equal:issued_at')],
        ], [
            'document_type.required'    => 'Choose which document this is.',
            'document.required'         => 'Choose a file to upload.',
            'document.mimes'            => 'Upload a PDF, JPG or PNG file.',
            'document.max'              => 'The file is too large. Choose one smaller than 10 MB.',
            'issued_at.before_or_equal' => 'The issue date cannot be in the future.',
            'expires_at.after'          => 'This document has expired. Upload a current one.',
        ]);

        $hospital->verificationDocuments()->create([
            ...collect($data)->except('document')->all(),
            'document_path'       => $data['document']->store("hospital-verification/{$hospital->id}", self::DISK),
            'verification_status' => 'pending',
        ]);

        // An approved hospital can add a renewed licence without losing access.
        if (in_array($hospital->verification_status, ['pending', 'rejected'], true)) {
            $hospital->update(['verification_status' => 'under_review', 'verification_note' => null]);
            $this->registration->tellAdmins($hospital);
        }

        return back()->with('success', 'Document uploaded. An administrator will check it.');
    }

    public function file(Request $request, HospitalVerificationDocument $document): StreamedResponse
    {
        $this->currentHospital->authorizeFor($request->user(), $document->hospital_id);
        abort_unless(Storage::disk(self::DISK)->exists($document->document_path), 404);

        return Storage::disk(self::DISK)->response($document->document_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }

    public function destroyDocument(Request $request, HospitalVerificationDocument $document): RedirectResponse
    {
        $this->currentHospital->authorizeFor($request->user(), $document->hospital_id);

        if ($document->verification_status === 'approved' && ! $request->user()->hasRole('Admin')) {
            return back()->with('error', 'An approved document cannot be deleted. Upload the new one instead.');
        }

        Storage::disk(self::DISK)->delete($document->document_path);
        $document->delete();

        return back()->with('success', 'Document deleted.');
    }

    public function approveDocument(Request $request, HospitalVerificationDocument $document): RedirectResponse
    {
        $this->reviewDocument($request, $document, 'approved');

        return back()->with('success', 'Document approved.');
    }

    public function rejectDocument(Request $request, HospitalVerificationDocument $document): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']]);

        $this->reviewDocument($request, $document, 'rejected', $data['rejection_reason']);

        // A refused renewal does not close a hospital that is already approved; an administrator can suspend it.
        if (! in_array($document->hospital->verification_status, ['approved', 'suspended'], true)) {
            $this->decide($request, $document->hospital, 'rejected', $data['rejection_reason']);
        }

        return back()->with('success', 'Document rejected.');
    }

    public function approveHospital(Request $request, string $uuid): RedirectResponse
    {
        $hospital = $this->hospital($request, $uuid)->load('verificationDocuments');
        $documents = $hospital->verificationDocuments;

        $missing = collect(config('hospital.required_document_types'))
            ->reject(fn (string $type): bool => $documents
                ->where('document_type', $type)
                ->where('verification_status', 'approved')
                ->isNotEmpty())
            ->map(fn (string $type): string => config("hospital.document_types.{$type}"));

        $problem = match (true) {
            $missing->isNotEmpty()                                 => 'Approve these documents first: '.$missing->implode(', ').'.',
            $documents->contains('verification_status', 'pending') => 'Check every uploaded document first.',
            default                                                => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['verification' => $problem]);
        }

        $this->decide($request, $hospital, 'approved');

        return back()->with('success', 'Hospital approved and activated.');
    }

    public function rejectHospital(Request $request, string $uuid): RedirectResponse
    {
        $data = $request->validate(['verification_note' => ['required', 'string', 'max:2000']]);

        $this->decide($request, $this->hospital($request, $uuid), 'rejected', $data['verification_note']);

        return back()->with('success', 'Hospital registration rejected.');
    }

    public function suspendHospital(Request $request, string $uuid): RedirectResponse
    {
        $this->decide($request, $this->hospital($request, $uuid), 'suspended');

        return back()->with('success', 'Hospital suspended.');
    }

    private function reviewDocument(Request $request, HospitalVerificationDocument $document, string $status, ?string $reason = null): void
    {
        $document->update([
            'verification_status' => $status,
            'rejection_reason'    => $reason,
            'verified_by'         => $request->user()->id,
            'verified_at'         => now(),
        ]);
    }

    private function decide(Request $request, Hospital $hospital, string $status, ?string $note = null): void
    {
        $hospital->update([
            'verification_status' => $status,
            'status'              => $status === 'approved' ? 1 : 0,
            'verification_note'   => $note,
            'verified_by'         => $request->user()->id,
            'verified_at'         => now(),
        ]);

        // A mail problem must not undo the decision.
        defer(fn () => rescue(fn () => $hospital->owner?->notify(new HospitalReviewed($hospital, $note))));
    }

    private function hospital(Request $request, string $uuid): Hospital
    {
        $hospital = Hospital::query()->where('uuid', $uuid)->firstOrFail();

        if (! Staff::can($request->user(), 'staff.facilities.verify')) {
            $this->currentHospital->authorizeFor($request->user(), $hospital->id);
        }

        return $hospital;
    }
}
