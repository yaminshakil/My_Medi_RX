<?php

namespace App\Http\Controllers\Api\V1\Pharmacy;

use App\Exceptions\PharmacyOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DispensePharmacyPrescriptionRequest;
use App\Services\ApiResponseService;
use App\Services\Pharmacy\PharmacyInvoiceService;
use App\Services\Pharmacy\PharmacyOperationsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PharmacyPrescriptionOrderController extends Controller
{
    public function __construct(
        private PharmacyOperationsService $operations,
        private PharmacyInvoiceService $invoices,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $orders = $this->operations->prescriptionOrders($request->user());
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success($orders->map(fn ($order): array => [
            'id'            => $order->id,
            'status'        => $order->status,
            'received_at'   => $order->received_at?->toISOString(),
            'dispensed_at'  => $order->dispensed_at?->toISOString(),
            'cancelled_at'  => $order->cancelled_at?->toISOString(),
            'cancel_reason' => $order->cancel_reason,
            'patient'       => $order->prescription->patient?->only(['name', 'phone']),
            'doctor'        => $order->prescription->doctor?->name,
            'bill_url'      => $order->status === 'dispensed'
                ? route('api.v1.pharmacies.prescriptions.bill', $order->id)
                : null,
            'prescription' => [
                'uuid'                => $order->prescription->uuid,
                'prescription_number' => $order->prescription->prescription_number,
                'issued_at'           => $order->prescription->created_at?->toISOString(),
                'medications'         => $order->prescription->medications->map(fn ($medication): array => [
                    'medicine' => $medication->medicine?->brand_name
                        ?? $medication->medicine?->generic_name,
                    'generic_name' => $medication->medicine?->generic_name,
                    'type'         => $medication->type,
                    'strength'     => $medication->strength,
                    'dosage'       => $medication->dosage,
                    'meal_time'    => $medication->meal_time,
                    'duration'     => $medication->duration,
                    'advice'       => $medication->advice,
                ])->all(),
            ],
        ]));
    }

    public function process(Request $request, int $order): JsonResponse
    {
        try {
            $prescriptionOrder = $this->operations->startPrescriptionProcessing(
                $request->user(),
                $order,
            );
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success([
            'id'     => $prescriptionOrder->id,
            'status' => $prescriptionOrder->status,
        ], 'Prescription moved into processing.');
    }

    /** Finds a prescription by its QR code, or by its ID with the last 4 digits of the patient's mobile. */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'qr_token'            => ['nullable', 'required_without:prescription_number', 'string', 'max:2000'],
            'prescription_number' => ['nullable', 'required_without:qr_token', 'string', 'max:100'],
            'mobile_digits'       => ['nullable', 'digits:4'],
        ]);

        try {
            $order = filled($data['qr_token'] ?? null)
                ? $this->operations->receiveByScan($request->user(), $data['qr_token'])
                : $this->operations->receiveByNumber($request->user(), $data['prescription_number'], $data['mobile_digits'] ?? null);
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success(['id' => $order->id, 'status' => $order->status], 'Prescription found.');
    }

    public function cancel(Request $request, int $order): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        try {
            $prescriptionOrder = $this->operations->cancelPrescription($request->user(), $order, $reason);
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success([
            'id'     => $prescriptionOrder->id,
            'status' => $prescriptionOrder->status,
        ], 'Prescription cancelled.');
    }

    public function dispense(
        DispensePharmacyPrescriptionRequest $request,
        int $order,
    ): JsonResponse {
        try {
            $prescriptionOrder = $this->operations->dispensePrescription(
                $request->user(),
                $order,
                $request->validated('items'),
            );
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success([
            'id'           => $prescriptionOrder->id,
            'status'       => $prescriptionOrder->status,
            'dispensed_at' => $prescriptionOrder->dispensed_at?->toISOString(),
            'bill_url'     => route('api.v1.pharmacies.prescriptions.bill', $prescriptionOrder->id),
        ], 'Prescription dispensed and inventory updated.');
    }

    public function bill(Request $request, int $order): Response|JsonResponse
    {
        try {
            $prescriptionOrder = $this->operations->prescriptionOrderForBill(
                $request->user(),
                $order,
            );
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        $bill = $this->invoices->present($prescriptionOrder);

        return Pdf::loadView('pharmacies.invoice', [
            'order' => $prescriptionOrder,
            'bill'  => $bill,
        ])->download('pharmacy-bill-'.$prescriptionOrder->id.'.pdf');
    }
}
