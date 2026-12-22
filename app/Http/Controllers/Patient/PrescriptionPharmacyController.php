<?php

namespace App\Http\Controllers\Patient;

use App\Exceptions\PharmacyOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SharePrescriptionWithPharmacyRequest;
use App\Models\Pharmacy;
use App\Services\Pharmacy\PharmacyOperationsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Lets a patient send a prescription to a pharmacy, or take it back before it is prepared. */
class PrescriptionPharmacyController extends Controller
{
    private const SHOWN = 30;

    public function __construct(private PharmacyOperationsService $operations) {}

    public function pharmacies(Request $request): JsonResponse
    {
        $search = trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));

        return response()->json(Pharmacy::query()->approved()->with('address')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('address', fn ($query) => $query->whereAny(['address_line_1', 'upazila', 'district', 'division'], 'like', "%{$search}%"))))
            ->orderBy('name')->limit(self::SHOWN)->get()
            ->map(fn (Pharmacy $pharmacy): array => [
                'id'      => $pharmacy->id,
                'name'    => $pharmacy->name,
                'phone'   => $pharmacy->phone,
                'address' => collect([$pharmacy->address?->address_line_1, $pharmacy->address?->upazila, $pharmacy->address?->district])->filter()->implode(', '),
            ]));
    }

    public function store(SharePrescriptionWithPharmacyRequest $request, string $prescription): RedirectResponse
    {
        try {
            $this->operations->sharePrescriptionWithPharmacy($request->user(), $prescription, (int) $request->validated('pharmacy_id'));
        } catch (PharmacyOperationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Prescription sent. The pharmacy will prepare your medicines.');
    }

    public function destroy(Request $request, string $prescription): RedirectResponse
    {
        try {
            $this->operations->cancelByPatient($request->user(), $prescription);
        } catch (PharmacyOperationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Order cancelled. You can send the prescription to another pharmacy.');
    }
}
