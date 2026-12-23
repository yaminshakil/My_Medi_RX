<?php

namespace App\Http\Controllers\Api\V1\Prescriptions;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionQrCode;
use App\Models\PrescriptionScan;
use App\Services\Doctors\SignatureService;
use App\Services\Eprescriptions\PrescriptionQrService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PrescriptionVerificationController extends Controller
{
    public function verify(string $token)
    {
        $qr = PrescriptionQrCode::where('token', $token)
            ->first();

        if (! $qr || ! $qr->isValid()) {
            abort(404, 'Invalid, expired or revoked prescription QR code.');
        }

        // Patients who scan the code with their phone's camera can add the medicines at once.
        if (request()->user()?->hasRole('Patient')) {
            return redirect()->route('patient.care.medicines', ['scan' => $token]);
        }

        // A pharmacy continues with the order, where it can be prepared and dispensed.
        if (request()->user()?->hasRole('Pharmacy') && request()->user()->pharmacy?->isApproved()) {
            return redirect()->route('pharmacy.prescriptions.index', ['scan' => $token]);
        }

        PrescriptionScan::note($qr->prescription_id, 'link', request()->user());

        return redirect()->route('prescriptions.qr.pdf', [
            'token' => $token,
        ]);
    }

    public function generateQr(
        Prescription $prescription,
        PrescriptionQrService $qrService
    ) {
        Gate::authorize('access', [Patient::class, $prescription->patient]);

        if ($prescription->status !== 'issued') {
            return response()->json([
                'success' => false,
                'message' => 'Only finalized prescriptions can generate QR codes.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data'    => $qrService->generate($prescription),
        ]);
    }

    public function getQr(Prescription $prescription): JsonResponse
    {
        Gate::authorize('access', [Patient::class, $prescription->patient]);

        $qr = PrescriptionQrCode::where(
            'prescription_id',
            $prescription->id
        )->latest()->first();

        if (! $qr || ($qr->expires_at && $qr->expires_at->isPast())) {
            return response()->json([
                'message' => 'QR code not found or expired.',
                'data'    => null,
            ], 404);
        }

        return response()->json([
            'message' => 'Prescription QR retrieved successfully.',
            'data'    => [
                'token'            => $qr->token,
                'verification_url' => $qr->verification_url,
                'qr_code'          => $qr->qr_code,
                'expires_at'       => $qr->expires_at,
            ],
        ]);
    }

    /**
     * Generate and display prescription PDF.
     */
    public function pdf(string $token, SignatureService $signatures): Response
    {
        $qr = PrescriptionQrCode::where('token', $token)
            ->first();

        if (! $qr || ! $qr->isValid()) {
            abort(404, 'Prescription QR code is invalid or expired.');
        }

        $prescription = $qr->prescription;

        $prescription->load([
            'patient',
            'doctor',
            'vitals', 'medications', 'medications.medicines',
        ]);
        $signature = $signatures->image($prescription->signature_path);

        if ($prescription->hasBangla()) {
            return response()->view('eprescriptions.pdf', ['prescription' => $prescription, 'signature' => $signature, 'qrCode' => $qr->qr_code]);
        }

        $pdf = Pdf::loadView(
            'eprescriptions.prescription-dompdf-a4',
            ['prescription' => $prescription, 'signature' => $signature, 'qrCodeImage' => $qr->qr_code]
        )->setPaper('a4', 'portrait');

        return $pdf->stream(
            'prescription-'.$prescription->id.'.pdf'
        );
    }
}
