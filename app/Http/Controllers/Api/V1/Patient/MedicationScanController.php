<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Services\Patients\PrescriptionImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function ocr(Request $request)
    {
        $data = $request->validate([
            'prescription_image' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
        ]);

        // Integrate an OCR provider here. Do not treat extracted
        // text as a verified prescription or dosage instruction.
        //
        // Example next step:
        // $result = app(PrescriptionOcrService::class)
        //     ->extract($data['prescription_image']);

        return response()->json([
            'message'        => 'Image validated. Configure an OCR provider to extract prescription text.',
            'ocr_configured' => false,
        ], 501);
    }
}
