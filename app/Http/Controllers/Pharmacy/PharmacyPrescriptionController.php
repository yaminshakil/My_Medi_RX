<?php

namespace App\Http\Controllers\Pharmacy;

use App\Exceptions\PharmacyOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DispensePharmacyPrescriptionRequest;
use App\Models\Pharmacy;
use App\Models\PharmacyDispense;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyPrescriptionOrder;
use App\Models\PrescriptionMedicine;
use App\Models\Setting;
use App\Services\Pharmacy\PharmacyInvoiceService;
use App\Services\Pharmacy\PharmacyOperationsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PharmacyPrescriptionController extends Controller
{
    private const MATCHES = 8;

    public function __construct(private PharmacyOperationsService $operations) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['received', 'processing', 'dispensed', 'cancelled', 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'open';
        $search = trim($filters['search'] ?? '');
        $orders = $this->pharmacy($request)->prescriptionOrders();

        return Inertia::render('Pharmacy/Prescriptions/Index', [
            'orders' => (clone $orders)
                ->with(['prescription.patient', 'prescription.doctor:id,name'])
                ->withCount('dispenses')
                ->when($status === 'open', fn ($query) => $query->whereIn('status', ['received', 'processing']))
                ->when(! in_array($status, ['open', 'all'], true), fn ($query) => $query->where('status', $status))
                ->when($search !== '', fn ($query) => $query->whereHas('prescription', fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query
                        ->where('prescription_number', 'like', "%{$search}%")
                        ->orWhereHas('patient', fn (Builder $query) => $query->whereAny(['name', 'phone'], 'like', "%{$search}%")))))
                // The longest-waiting patient first; finished work newest first.
                ->orderBy('received_at', $status === 'open' ? 'asc' : 'desc')->orderBy('id', $status === 'open' ? 'asc' : 'desc')
                ->paginate(15)->withQueryString()
                ->through(fn (PharmacyPrescriptionOrder $order): array => $this->summary($order)),
            'counts'  => (clone $orders)->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'filters' => ['status' => $status, 'search' => $search],
            // From a QR code opened with the phone's own camera.
            'scan' => $request->string('scan')->limit(200, '')->toString() ?: null,
        ]);
    }

    /** Finds a prescription by QR code or by ID, and opens it. */
    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code'          => ['nullable', 'required_without:number', 'string', 'max:2000'],
            'number'        => ['nullable', 'required_without:code', 'string', 'max:100'],
            'mobile_digits' => ['nullable', 'digits:4'],
        ], [
            'number.required_without' => 'Enter the prescription ID, for example PRS-20261222-0001.',
            'mobile_digits.digits'    => 'Enter exactly the last 4 digits.',
        ]);

        try {
            $order = filled($data['code'] ?? null)
                ? $this->operations->receiveByScan($request->user(), $data['code'])
                : $this->operations->receiveByNumber($request->user(), $data['number'], $data['mobile_digits'] ?? null);
        } catch (PharmacyOperationException $exception) {
            throw ValidationException::withMessages([filled($data['code'] ?? null) ? 'code' : 'number' => $exception->getMessage()]);
        }

        return to_route('pharmacy.prescriptions.show', $order->id);
    }

    public function show(Request $request, int $order): Response
    {
        $pharmacy = $this->pharmacy($request);
        $order = $pharmacy->prescriptionOrders()
            ->with(['prescription.patient', 'prescription.doctor:id,name', 'prescription.medications.medicine', 'dispenses.inventoryItem'])
            ->findOrFail($order);
        $prescription = $order->prescription;
        $canDispense = $order->status === 'processing';

        return Inertia::render('Pharmacy/Prescriptions/Show', [
            'order' => [
                ...$this->summary($order),
                'processing_at' => $order->processing_at?->toIso8601String(),
                'dispensed_at'  => $order->dispensed_at?->toIso8601String(),
                'cancelled_at'  => $order->cancelled_at?->toIso8601String(),
                'cancelled_by'  => $order->cancelled_by,
                'cancel_reason' => $order->cancel_reason,
                'withdrawn'     => $prescription->trashed(),
                'issued_at'     => $prescription->created_at?->toIso8601String(),
                'gender'        => $prescription->patient?->gender,
                'age'           => $prescription->patient?->age?->y,
                'medicines'     => $prescription->medications->map(fn (PrescriptionMedicine $medicine): array => [
                    'id'      => $medicine->id,
                    'name'    => $medicine->medicine?->brand_name ?? $medicine->medicine?->generic_name,
                    'generic' => $medicine->medicine?->generic_name,
                    ...$medicine->only(['type', 'strength', 'dosage', 'meal_time', 'duration', 'advice']),
                    'stock' => $canDispense ? $this->matches($pharmacy, $medicine) : [],
                ]),
                'dispensed' => $order->dispenses->map(fn (PharmacyDispense $dispense): array => [
                    'id'       => $dispense->id,
                    'name'     => trim("{$dispense->inventoryItem?->medicine_name} {$dispense->inventoryItem?->strength}"),
                    'quantity' => $dispense->quantity,
                ]),
            ],
            'currencySymbol' => Setting::getValue('currency_symbol', '$'),
        ]);
    }

    /** Medicines on this pharmacy's shelf, for choosing something the suggestions missed. */
    public function stock(Request $request): JsonResponse
    {
        $search = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']])['search'];

        return response()->json($this->options($this->pharmacy($request)->inventoryItems()->getQuery()
            ->whereAny(['medicine_name', 'generic_name'], 'like', "%{$search}%")));
    }

    public function process(Request $request, int $order): RedirectResponse
    {
        return $this->act(fn () => $this->operations->startPrescriptionProcessing($request->user(), $order), 'You are now preparing this prescription.');
    }

    public function dispense(DispensePharmacyPrescriptionRequest $request, int $order): RedirectResponse
    {
        return $this->act(fn () => $this->operations->dispensePrescription($request->user(), $order, $request->validated('items')), 'Medicines dispensed and stock updated.');
    }

    public function cancel(Request $request, int $order): RedirectResponse
    {
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Write why the order is cancelled. The patient will see this.'],
        )['reason'];

        return $this->act(fn () => $this->operations->cancelPrescription($request->user(), $order, $reason), 'Order cancelled. The patient has been told.');
    }

    public function bill(Request $request, int $order, PharmacyInvoiceService $invoices): HttpResponse|RedirectResponse
    {
        try {
            $order = $this->operations->prescriptionOrderForBill($request->user(), $order);
        } catch (PharmacyOperationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return Pdf::loadView('pharmacies.invoice', ['order' => $order, 'bill' => $invoices->present($order)])
            ->stream("pharmacy-bill-{$order->id}.pdf");
    }

    private function act(callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (PharmacyOperationException $exception) {
            throw ValidationException::withMessages(['order' => $exception->getMessage()]);
        }

        return back()->with('success', $done);
    }

    private function pharmacy(Request $request): Pharmacy
    {
        return $request->user()->pharmacy;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(PharmacyPrescriptionOrder $order): array
    {
        return [
            'id'          => $order->id,
            'number'      => $order->prescription?->prescription_number,
            'status'      => $order->status,
            'received_at' => $order->received_at->toIso8601String(),
            'patient'     => $order->prescription?->patient?->name,
            'phone'       => $order->prescription?->patient?->phone,
            'doctor'      => $order->prescription?->doctor?->name,
        ];
    }

    /**
     * The same brand or generic on this pharmacy's shelf, the prescribed strength first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function matches(Pharmacy $pharmacy, PrescriptionMedicine $medicine): Collection
    {
        $brand = trim((string) $medicine->medicine?->brand_name);
        $generic = trim((string) $medicine->medicine?->generic_name);

        if ($brand === '' && $generic === '') {
            return collect();
        }

        $strength = $this->plain($medicine->strength);

        return $this->options($pharmacy->inventoryItems()->getQuery()->where(fn (Builder $query) => $query
            ->when($brand !== '', fn (Builder $query) => $query->orWhere('medicine_name', 'like', "{$brand}%"))
            ->when($generic !== '', fn (Builder $query) => $query->orWhere('generic_name', $generic)->orWhere('medicine_name', $generic))))
            ->map(fn (array $option): array => [...$option, 'same_strength' => $strength !== '' && $this->plain($option['strength']) === $strength])
            ->sortBy([['same_strength', 'desc'], ['available', 'desc']])
            ->values();
    }

    /**
     * @param  Builder<PharmacyInventoryItem>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function options(Builder $items): Collection
    {
        return $items->where('stock_quantity', '>', 0)
            ->with(['batches' => fn ($query) => $query->where('quantity', '>', 0)])
            ->orderBy('medicine_name')->limit(self::MATCHES)->get()
            ->map(fn (PharmacyInventoryItem $item): array => [
                ...$item->only(['id', 'medicine_name', 'generic_name', 'strength', 'dosage_form', 'regular_price', 'discount_percentage', 'discount_min_quantity']),
                'discount_running' => $item->isDiscountRunning(),
                // Expired units are on the shelf but may not be handed out.
                'available' => $item->batches->isEmpty() ? $item->stock_quantity : $item->batches->reject->isExpired()->sum('quantity'),
            ]);
    }

    private function plain(?string $strength): string
    {
        return strtolower((string) preg_replace('/\s+/', '', (string) $strength));
    }
}
