<?php

namespace App\Services\Pharmacy;

use App\Exceptions\PharmacyOperationException;
use App\Models\Pharmacy;
use App\Models\PharmacyDispense;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyPrescriptionOrder;
use App\Models\Prescription;
use App\Models\PrescriptionScan;
use App\Models\User;
use App\Notifications\PharmacyNotice;
use App\Services\Patients\PrescriptionImportService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PharmacyOperationsService
{
    private const WRONG_DIGITS_ALLOWED = 5;

    public function __construct(private PharmacyStockService $stock, private PrescriptionImportService $scans) {}

    public function approvedPharmacies(): LengthAwarePaginator
    {
        return Pharmacy::query()
            ->approved()
            ->select(['id', 'name', 'phone', 'email'])
            ->with('address:id,pharmacy_id,address_line_1,address_line_2,division,district,upazila,postal_code,latitude,longitude')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(50);
    }

    /**
     * @return Collection<int, PharmacyInventoryItem>
     */
    public function inventory(User $owner): Collection
    {
        return $this->pharmacyFor($owner)
            ->inventoryItems()
            ->orderBy('medicine_name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param array{
     *     medicine_name: string,
     *     generic_name?: string|null,
     *     strength?: string|null,
     *     regular_price?: string|float|int,
     *     discount_percentage?: string|float|int,
     *     stock_quantity: int,
     *     reorder_level: int,
     *     expiry_date?: string|null
     * } $data
     */
    public function addInventoryItem(User $owner, array $data): PharmacyInventoryItem
    {
        return $this->stock->create($this->pharmacyFor($owner)->id, $data, $owner);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateInventoryItem(
        User $owner,
        int $inventoryItemId,
        array $data,
    ): PharmacyInventoryItem {
        $item = $this->pharmacyFor($owner)
            ->inventoryItems()
            ->findOrFail($inventoryItemId);

        return $this->stock->update($item, $data, $owner);
    }

    /**
     * @return Collection<int, PharmacyPrescriptionOrder>
     */
    public function prescriptionOrders(User $owner): Collection
    {
        return $this->approvedPharmacyFor($owner)
            ->prescriptionOrders()
            ->with([
                'prescription:id,uuid,prescription_number,patient_id,doctor_id,created_at',
                'prescription.patient:id,name,phone',
                'prescription.doctor:id,name',
                'prescription.medications:id,prescription_id,medicine_id,type,strength,dosage,meal_time,duration,advice',
                'prescription.medications.medicine:id,brand_name,generic_name,strength',
            ])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    public function sharePrescriptionWithPharmacy(
        User $patient,
        string $prescriptionUuid,
        int $pharmacyId,
    ): PharmacyPrescriptionOrder {
        $order = DB::transaction(function () use ($patient, $prescriptionUuid, $pharmacyId): PharmacyPrescriptionOrder {
            $prescription = Prescription::query()
                ->where('uuid', $prescriptionUuid)
                ->whereHas('patient', fn ($query) => $query->where('user_id', $patient->id))
                ->lockForUpdate()
                ->firstOrFail();

            if ($prescription->status !== 'issued') {
                throw new PharmacyOperationException(
                    'Only issued prescriptions can be shared with a pharmacy.',
                );
            }

            // The locked prescription keeps two requests from both passing this check.
            if ($this->activeOrder($prescription) !== null) {
                throw new PharmacyOperationException(
                    'This prescription has already been shared with a pharmacy.',
                );
            }

            $pharmacy = Pharmacy::query()
                ->whereKey($pharmacyId)
                ->where('status', 'approved')
                ->firstOrFail();

            return $this->newOrder($pharmacy, $prescription);
        });

        $this->tell($order->pharmacy->owner, new PharmacyNotice(
            'pharmacy_prescription_received',
            'New prescription received',
            "Prescription {$order->prescription->prescription_number} is waiting for your review.",
            route('pharmacy.prescriptions.show', $order->id, false),
        ));

        return $order;
    }

    /**
     * Opens a prescription for a patient at the counter, from its QR code. Holding the code is the permission.
     */
    public function receiveByScan(User $owner, string $scanned): PharmacyPrescriptionOrder
    {
        $pharmacy = $this->approvedPharmacyFor($owner);
        $prescription = $this->scans->findByScan($scanned);

        if ($prescription === null) {
            throw new PharmacyOperationException('This QR code is not a valid prescription, or it has expired.', 422);
        }

        PrescriptionScan::note($prescription->id, 'pharmacy', $owner);

        return $this->receiveAtCounter($pharmacy, $prescription);
    }

    /**
     * Finds a prescription by its ID. The IDs run in sequence, so one that was not sent to this
     * pharmacy also needs the last four digits of the patient's mobile number.
     */
    public function receiveByNumber(User $owner, string $number, ?string $lastDigits): PharmacyPrescriptionOrder
    {
        $pharmacy = $this->approvedPharmacyFor($owner);
        $prescription = Prescription::query()->with('patient')->where('prescription_number', trim($number))->first();
        $known = $prescription === null ? null : $pharmacy->prescriptionOrders()
            ->where('prescription_id', $prescription->id)->latest('id')->first();

        if ($known !== null && ($known->status !== 'cancelled' || blank($lastDigits))) {
            return $known;
        }

        if (blank($lastDigits)) {
            throw new PharmacyOperationException(
                'This prescription was not sent to your pharmacy. Enter the last 4 digits of the patient’s mobile number too, or scan the QR code.',
                422,
            );
        }

        $limit = "pharmacy-lookup:{$pharmacy->id}:".Str::lower(trim($number));

        if (RateLimiter::tooManyAttempts($limit, self::WRONG_DIGITS_ALLOWED)) {
            throw new PharmacyOperationException('Too many wrong tries for this prescription. Scan the QR code, or try again tomorrow.', 429);
        }

        $digits = preg_replace('/\D/', '', (string) $prescription?->patient?->phone);

        if (strlen($digits) < 4 || ! hash_equals(substr($digits, -4), $lastDigits)) {
            RateLimiter::hit($limit, 86400);

            throw new PharmacyOperationException('No prescription matches this ID and mobile number.', 422);
        }

        return $this->receiveAtCounter($pharmacy, $prescription);
    }

    public function cancelPrescription(User $owner, int $orderId, string $reason): PharmacyPrescriptionOrder
    {
        $order = $this->cancel($this->approvedPharmacyFor($owner)->prescriptionOrders()->getQuery(), $orderId, ['received', 'processing'], 'pharmacy', $reason);

        $this->tellPatient($order, 'Your prescription order was cancelled', "{$order->pharmacy->name} cancelled the order for prescription {$order->prescription->prescription_number}. Reason: {$reason}. You can send it to another pharmacy.", '#E53935');

        return $order;
    }

    /** A patient may change their mind until the pharmacy starts working on the order. */
    public function cancelByPatient(User $patient, string $prescriptionUuid): PharmacyPrescriptionOrder
    {
        $prescription = Prescription::query()->where('uuid', $prescriptionUuid)
            ->whereHas('patient', fn ($query) => $query->where('user_id', $patient->id))->firstOrFail();
        $order = $this->activeOrder($prescription) ?? abort(404);
        $order = $this->cancel(PharmacyPrescriptionOrder::query(), $order->id, ['received'], 'patient', 'Cancelled by the patient');

        $this->tell($order->pharmacy->owner, new PharmacyNotice(
            'pharmacy_prescription_cancelled',
            'A patient cancelled an order',
            "Prescription {$prescription->prescription_number} was cancelled by the patient.",
            route('pharmacy.prescriptions.show', $order->id, false),
            '#E53935',
        ));

        return $order;
    }

    private function receiveAtCounter(Pharmacy $pharmacy, Prescription $prescription): PharmacyPrescriptionOrder
    {
        return DB::transaction(function () use ($pharmacy, $prescription): PharmacyPrescriptionOrder {
            $prescription = Prescription::query()->lockForUpdate()->findOrFail($prescription->id);
            $active = $this->activeOrder($prescription);

            if ($active?->pharmacy_id === $pharmacy->id) {
                return $active;
            }

            if ($active !== null) {
                throw new PharmacyOperationException($active->status === 'dispensed'
                    ? 'This prescription has already been dispensed by another pharmacy.'
                    : 'This prescription is already with another pharmacy. The patient can cancel that order first.');
            }

            if ($prescription->status !== 'issued') {
                throw new PharmacyOperationException('This prescription is no longer active.');
            }

            return $this->newOrder($pharmacy, $prescription);
        });
    }

    private function activeOrder(Prescription $prescription): ?PharmacyPrescriptionOrder
    {
        return $prescription->pharmacyOrders()->where('status', '!=', 'cancelled')->latest('id')->first();
    }

    private function newOrder(Pharmacy $pharmacy, Prescription $prescription): PharmacyPrescriptionOrder
    {
        return $pharmacy->prescriptionOrders()->create([
            'prescription_id' => $prescription->id,
            'status'          => 'received',
            'received_at'     => now(),
        ]);
    }

    /**
     * @param  Builder<PharmacyPrescriptionOrder>  $orders
     * @param  list<string>  $from
     */
    private function cancel(Builder $orders, int $orderId, array $from, string $by, string $reason): PharmacyPrescriptionOrder
    {
        return DB::transaction(function () use ($orders, $orderId, $from, $by, $reason): PharmacyPrescriptionOrder {
            $order = $orders->lockForUpdate()->findOrFail($orderId);

            if (! in_array($order->status, $from, true)) {
                throw new PharmacyOperationException($by === 'patient' && $order->status === 'processing'
                    ? 'The pharmacy is already preparing this order. Please call the pharmacy to cancel it.'
                    : 'This order can no longer be cancelled.');
            }

            $order->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by, 'cancel_reason' => $reason]);

            return $order->refresh();
        });
    }

    private function tellPatient(PharmacyPrescriptionOrder $order, string $title, string $message, string $color = '#1E88E5'): void
    {
        $this->tell($order->prescription?->patient?->user, new PharmacyNotice('pharmacy_order_update', $title, $message, route('prescriptions.index', [], false), $color));
    }

    /** A notification problem must never undo or block pharmacy work. */
    private function tell(?User $user, PharmacyNotice $notice): void
    {
        defer(fn () => rescue(fn () => $user?->notify($notice)));
    }

    public function startPrescriptionProcessing(User $owner, int $orderId): PharmacyPrescriptionOrder
    {
        $pharmacy = $this->approvedPharmacyFor($owner);

        $order = DB::transaction(function () use ($pharmacy, $orderId): PharmacyPrescriptionOrder {
            $order = $pharmacy->prescriptionOrders()
                ->lockForUpdate()
                ->findOrFail($orderId);

            if ($order->status !== 'received') {
                throw new PharmacyOperationException(
                    'Only received prescriptions can be moved into processing.',
                );
            }

            $order->update(['status' => 'processing', 'processing_at' => now()]);

            return $order->refresh();
        });

        $this->tellPatient($order, 'Your medicines are being prepared', "{$pharmacy->name} is preparing prescription {$order->prescription->prescription_number}.");

        return $order;
    }

    /**
     * @param  list<array{inventory_item_id: int, quantity: int}>  $items
     */
    public function dispensePrescription(
        User $owner,
        int $orderId,
        array $items,
    ): PharmacyPrescriptionOrder {
        $pharmacy = $this->approvedPharmacyFor($owner);

        $order = DB::transaction(function () use ($owner, $pharmacy, $orderId, $items): PharmacyPrescriptionOrder {
            $order = $pharmacy->prescriptionOrders()
                ->lockForUpdate()
                ->findOrFail($orderId);

            if ($order->status !== 'processing') {
                throw new PharmacyOperationException($order->status === 'received'
                    ? 'Start preparing this prescription before you dispense it.'
                    : 'This prescription is already dispensed or cancelled.');
            }

            // Always lock in the same order, so two orders cannot wait for each other.
            foreach (collect($items)->sortBy('inventory_item_id') as $itemData) {
                $inventoryItem = $pharmacy->inventoryItems()
                    ->findOrFail($itemData['inventory_item_id']);
                $inventoryItem = $this->stock->remove($inventoryItem, $itemData['quantity'], 'dispensed', $owner, ['order_id' => $order->id]);

                PharmacyDispense::query()->create([
                    'pharmacy_id'                    => $pharmacy->id,
                    'pharmacy_prescription_order_id' => $order->id,
                    'pharmacy_inventory_item_id'     => $inventoryItem->id,
                    'dispensed_by'                   => $owner->id,
                    'quantity'                       => $itemData['quantity'],
                    'unit_regular_price'             => $inventoryItem->regular_price,
                    'discount_percentage'            => $inventoryItem->discountFor($itemData['quantity']),
                    'dispensed_at'                   => now(),
                ]);
            }

            $order->update([
                'status'       => 'dispensed',
                'dispensed_at' => now(),
            ]);

            return $order->refresh();
        });

        $this->tellPatient($order, 'Your medicines were dispensed', "{$pharmacy->name} dispensed prescription {$order->prescription->prescription_number}.", '#4CAF50');

        return $order;
    }

    public function prescriptionOrderForBill(User $owner, int $orderId): PharmacyPrescriptionOrder
    {
        $order = $this->approvedPharmacyFor($owner)
            ->prescriptionOrders()
            ->with([
                'pharmacy.address',
                'prescription.patient',
                'dispenses.inventoryItem',
            ])
            ->findOrFail($orderId);

        if ($order->status !== 'dispensed' || $order->dispenses->isEmpty()) {
            throw new PharmacyOperationException(
                'A bill is available only after the prescription has been dispensed.',
                409,
            );
        }

        if ($order->dispenses->contains(
            fn (PharmacyDispense $dispense): bool => $dispense->unit_regular_price === null
                || $dispense->discount_percentage === null
        )) {
            throw new PharmacyOperationException(
                'This older dispense has no saved price details and cannot produce an accurate bill.',
                409,
            );
        }

        return $order;
    }

    private function pharmacyFor(User $owner): Pharmacy
    {
        $pharmacy = $owner->pharmacy()->first();

        if ($pharmacy === null) {
            throw new PharmacyOperationException(
                'Register a pharmacy before using pharmacy operations.',
            );
        }

        return $pharmacy;
    }

    public function approvedPharmacyFor(User $owner): Pharmacy
    {
        $pharmacy = $this->pharmacyFor($owner);

        if (! $pharmacy->isApproved()) {
            throw new PharmacyOperationException(
                'Pharmacy prescription operations require an approved pharmacy.',
                403,
            );
        }

        return $pharmacy;
    }
}
