<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\StorePatientDocumentRequest;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\PatientRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientDocumentController extends Controller
{
    public function __construct(private CurrentHospital $currentHospital, private PatientRecordService $records) {}

    public function store(StorePatientDocumentRequest $request, Patient $patient): RedirectResponse
    {
        $hospital = $this->currentHospital->resolve(
            $request->user(),
            $request->filled('hospital_id') ? $request->integer('hospital_id') : null,
        );
        abort_if($hospital === null, 404);
        abort_unless($this->records->canOpen($hospital, $patient, $request->input('lookup')), 404);

        $document = $this->records->storeDocument(
            $hospital,
            $patient,
            $request->user(),
            $request->file('file'),
            $request->safe()->only(['category', 'title', 'document_date', 'notes']),
        );

        return back()->with('success', "\"{$document->title}\" uploaded.");
    }

    /**
     * Streams the file from private storage: shown in the browser for PDFs and
     * images, downloaded otherwise or when ?download=1 is given.
     */
    public function file(Request $request, PatientDocument $document): StreamedResponse
    {
        $this->currentHospital->authorizeFor($request->user(), $document->hospital_id);
        abort_unless(Storage::disk($document->disk)->exists($document->file_path), 404);

        $inline = $document->isViewableInline() && ! $request->boolean('download');
        $extension = pathinfo($document->file_path, PATHINFO_EXTENSION);
        $fileName = Str::slug($document->title) ?: 'document';

        return Storage::disk($document->disk)->response(
            $document->file_path,
            "{$fileName}.{$extension}",
            [
                'Content-Type'           => $document->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control'          => 'private, no-store',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }

    /**
     * Removes a document from the record. The row is soft-deleted and the file
     * kept, so medical records are never lost by a mistaken click.
     */
    public function destroy(Request $request, PatientDocument $document): RedirectResponse
    {
        $this->currentHospital->authorizeFor($request->user(), $document->hospital_id);

        $document->delete();

        return back()->with('success', "\"{$document->title}\" removed.");
    }
}
