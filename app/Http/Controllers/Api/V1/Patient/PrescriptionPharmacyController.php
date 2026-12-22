<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Exceptions\PharmacyOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SharePrescriptionWithPharmacyRequest;
use App\Models\Prescription;
use App\Services\ApiResponseService;
use App\Services\Pharmacy\PharmacyOperationsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrescriptionPharmacyController extends Controller
{
    public function __construct(private PharmacyOperationsService $operations) {}

    public function store(
        SharePrescriptionWithPharmacyRequest $request,
        Prescription $prescription,
    ): JsonResponse {
        try {
            $order = $this->operations->sharePrescriptionWithPharmacy(
                $request->user(),
                $prescription->uuid,
                (int) $request->validated('pharmacy_id'),
            );
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success([
            'id'          => $order->id,
            'status'      => $order->status,
            'received_at' => $order->received_at?->toISOString(),
        ], 'Prescription shared with pharmacy.', 201);
    }

    /** Where the patient's prescription is now. */
    public function show(Request $request, Prescription $prescription): JsonResponse
    {
        abort_unless($prescription->patient?->user_id === $request->user()->id, 404);
        $order = $prescription->pharmacyOrders()->with('pharmacy:id,name,phone')->latest('id')->first();

        return ApiResponseService::success($order === null ? null : [
            'id'            => $order->id,
            'status'        => $order->status,
            'received_at'   => $order->received_at?->toISOString(),
            'processing_at' => $order->processing_at?->toISOString(),
            'dispensed_at'  => $order->dispensed_at?->toISOString(),
            'cancelled_at'  => $order->cancelled_at?->toISOString(),
            'cancel_reason' => $order->cancel_reason,
            'pharmacy'      => $order->pharmacy->only(['id', 'name', 'phone']),
        ]);
    }

    public function destroy(Request $request, Prescription $prescription): JsonResponse
    {
        try {
            $order = $this->operations->cancelByPatient($request->user(), $prescription->uuid);
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success(['id' => $order->id, 'status' => $order->status], 'Order cancelled.');
    }
}
