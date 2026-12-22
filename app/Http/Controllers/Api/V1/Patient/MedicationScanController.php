<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\PrescriptionScan;
use App\Services\Patients\PrescriptionImportService;
use App\Services\Patients\PrescriptionOcrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MedicationScanController extends Controller
{
    public function qr(Request $request, PrescriptionImportService $imports): JsonResponse
    {
        $data = $request->validate([
            'qr_token' => ['required', 'string', 'max:5000'],
        ]);

        $prescription = $imports->findByScan($data['qr_token']);

        if (! $prescription) {
            return response()->json([
                'message' => 'Invalid or expired prescription QR code.',
            ], 422);
        }

        $patient = Patient::query()->where('user_id', $request->user()->id)->first();

        if (! $patient) {
            return response()->json([
                'message' => 'Complete your patient profile before adding a prescription.',
            ], 422);
        }

        $result = $imports->import($prescription, $patient);
        PrescriptionScan::note($prescription->id, 'patient', $request->user());

        return response()->json([
            'message' => $result['added'] > 0
                ? 'Prescription added to your medicines.'
                : 'This prescription is already in your medicines.',
            'data' => [
                'prescription_number' => $prescription->prescription_number,
                'added'               => $result['added'],
                'medications'         => $result['medications'],
                // Medicines whose dosage could not be read: the patient sets these times.
                'needs_schedule' => $result['medications']
                    ->where('status', 'active')
                    ->filter(fn (PatientMedication $medication): bool => $medication->schedules->isEmpty())
                    ->pluck('id')
                    ->values(),
            ],
        ], $result['added'] > 0 ? 201 : 200);
    }

    /**
     * Only suggests medicines: the patient checks them before anything is saved.
     */
    public function ocr(Request $request, PrescriptionOcrService $reader): JsonResponse
    {
        $data = $request->validate([
            'prescription_image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        if (! $reader->isConfigured()) {
            return response()->json([
                'message'        => 'Reading paper prescriptions is not available yet. Add the medicines by hand for now.',
                'ocr_configured' => false,
            ], 503);
        }

        try {
            $result = $reader->read($data['prescription_image']);
        } catch (Throwable $exception) {
            Log::error('Reading a prescription photo failed.', [
                'exception' => $exception::class,
                'error'     => $exception->getMessage(),
            ]);

            return response()->json([
                'message'        => 'The photo could not be read right now. Try again, or add the medicines by hand.',
                'ocr_configured' => true,
            ], 503);
        }

        if (! $result['readable']) {
            return response()->json([
                'message'        => 'No medicine could be read. Take a sharp photo in good light with the whole page in view.',
                'ocr_configured' => true,
            ], 422);
        }

        return response()->json([
            'message'        => 'Check every medicine against the paper before saving.',
            'ocr_configured' => true,
            'data'           => ['medicines' => $result['medicines']],
        ]);
    }
}
