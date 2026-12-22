<?php

namespace App\Http\Controllers\Admin\Patients;

use App\Enums\PatientDocumentCategory;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Test reports as clinic staff see them: every report on file, plus adding one brought to the visit.
 */
class PatientReportController extends Controller
{
    private const DISK = 'local';

    public function index(int $patient): JsonResponse
    {
        return response()->json([
            'data' => Patient::query()->findOrFail($patient)->documents()->latest('id')->limit(50)->get()
                ->map(fn (PatientDocument $document): array => [
                    'id'       => $document->id,
                    'category' => $document->category->label(),
                    'title'    => $document->title,
                    'date'     => ($document->document_date ?? $document->created_at)->toDateString(),
                ]),
        ]);
    }

    public function store(Request $request, int $patient): RedirectResponse
    {
        $data = $request->validate([
            'category'      => ['required', Rule::enum(PatientDocumentCategory::class)],
            'title'         => ['required', 'string', 'max:150'],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'file'          => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ], [
            'file.mimes' => 'Upload a PDF or an image (JPG, PNG or WebP).',
            'file.max'   => 'The file must be 20 MB or smaller.',
        ]);
        $patient = Patient::query()->findOrFail($patient);
        $file = $request->file('file');
        $path = $file->storeAs("patient-documents/clinic/{$patient->id}", Str::uuid()->toString().'.'.$file->guessExtension(), self::DISK);
        abort_if($path === false, 500);

        PatientDocument::query()->create([
            'patient_id'    => $patient->id,
            'category'      => $data['category'],
            'title'         => $data['title'],
            'document_date' => $data['document_date'] ?? null,
            'disk'          => self::DISK,
            'file_path'     => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type'     => $file->getMimeType() ?? 'application/octet-stream',
            'file_size'     => $file->getSize(),
            'uploaded_by'   => $request->user()->id,
        ]);

        return back();
    }

    public function show(PatientDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk($document->disk)->exists($document->file_path), 404);

        return Storage::disk($document->disk)->response(
            $document->file_path,
            (Str::slug($document->title) ?: 'report').'.'.pathinfo($document->file_path, PATHINFO_EXTENSION),
            [
                'Content-Type'           => $document->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control'          => 'private, no-store',
            ],
            $document->isViewableInline() ? 'inline' : 'attachment',
        );
    }
}
