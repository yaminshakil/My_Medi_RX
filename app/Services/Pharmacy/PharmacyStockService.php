<?php

namespace App\Services\Pharmacy;

use App\Exceptions\PharmacyOperationException;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyStockBatch;
use App\Models\PharmacyStockMovement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes stock, so an item's total always equals its batches and
 * every change leaves a line in the stock history.
 *
 * @phpstan-type Details array{
 *     batch_id?: int|null, batch_number?: string|null, expiry_date?: string|null, supplier_id?: int|null,
 *     invoice_number?: string|null, unit_cost?: string|float|null, order_id?: int|null, note?: string|null
 * }
 */
class PharmacyStockService
{
    public const MAX_STOCK = 10_000_000;

    public function __construct(private PharmacyStockAlertService $alerts) {}

    /**
     * Creates a medicine and its first batch.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(int $pharmacyId, array $data, ?User $user, string $type = 'opening'): PharmacyInventoryItem
    {
        return DB::transaction(function () use ($pharmacyId, $data, $user, $type): PharmacyInventoryItem {
            $quantity = (int) ($data['stock_quantity'] ?? 0);
            $batchNumber = $data['batch_number'] ?? null;
            unset($data['batch_number']);

            $item = PharmacyInventoryItem::query()->create([...$data, 'pharmacy_id' => $pharmacyId, 'stock_quantity' => 0]);

            if ($quantity > 0) {
                return $this->receive($item, $quantity, $type, $user, [
                    'batch_number' => $batchNumber,
                    'expiry_date'  => $data['expiry_date'] ?? null,
                ]);
            }

            // The number is kept for when the first units arrive.
            if (filled($batchNumber)) {
                $item->batches()->create(['batch_number' => $batchNumber, 'expiry_date' => $data['expiry_date'] ?? null, 'quantity' => 0]);
            }

            return $item->refresh();
        });
    }

    /**
     * Adds a delivery. The same batch number and expiry date joins the batch already on the shelf.
     *
     * @param  Details  $details
     */
    public function receive(PharmacyInventoryItem $item, int $quantity, string $type, ?User $user, array $details = []): PharmacyInventoryItem
    {
        return $this->change($item, function (PharmacyInventoryItem $item) use ($quantity, $type, $user, $details): void {
            $batchNumber = $details['batch_number'] ?? null;
            $expiry = $this->date($details['expiry_date'] ?? null);

            $batch = $item->batches()->get()->first(fn (PharmacyStockBatch $batch): bool => $batch->batch_number === $batchNumber
                && $batch->expiry_date?->toDateString() === $expiry)
                ?? $item->batches()->create(['batch_number' => $batchNumber, 'expiry_date' => $expiry, 'quantity' => 0]);

            $this->put($item, $batch, $quantity, $type, $user, $details);
        });
    }

    /**
     * Puts units back on an existing batch: the chosen one, or the newest that is still in date.
     *
     * @param  Details  $details
     */
    public function add(PharmacyInventoryItem $item, int $quantity, string $type, ?User $user, array $details = []): PharmacyInventoryItem
    {
        return $this->change($item, function (PharmacyInventoryItem $item) use ($quantity, $type, $user, $details): void {
            $batches = $item->batches()->latest('id')->get();
            $batch = isset($details['batch_id'])
                ? $item->batches()->findOrFail($details['batch_id'])
                : ($batches->first(fn (PharmacyStockBatch $batch): bool => ! $batch->isExpired())
                    ?? $batches->first()
                    ?? $item->batches()->create(['expiry_date' => $item->expiry_date, 'quantity' => 0]));

            $this->put($item, $batch, $quantity, $type, $user, $details);
        });
    }

    /**
     * Takes units from the chosen batch, or from the batches that expire first. Expired units are never dispensed.
     *
     * @param  Details  $details
     */
    public function remove(PharmacyInventoryItem $item, int $quantity, string $type, ?User $user, array $details = []): PharmacyInventoryItem
    {
        return $this->change($item, function (PharmacyInventoryItem $item) use ($quantity, $type, $user, $details): void {
            $batches = $item->batches()
                ->where('quantity', '>', 0)
                ->when(isset($details['batch_id']), fn ($query) => $query->whereKey($details['batch_id']))
                ->orderByRaw('expiry_date IS NULL')
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->get();

            $usable = $type === 'dispensed'
                ? $batches->reject(fn (PharmacyStockBatch $batch): bool => $batch->isExpired())
                : $batches;

            if ($usable->sum('quantity') < $quantity) {
                throw new PharmacyOperationException($batches->sum('quantity') >= $quantity
                    ? "Only {$usable->sum('quantity')} units of {$item->medicine_name} are still in date. Expired stock cannot be dispensed."
                    : "Insufficient stock for {$item->medicine_name}.");
            }

            foreach ($usable as $batch) {
                $taken = min($quantity, $batch->quantity);

                if ($taken === 0) {
                    break;
                }

                $this->put($item, $batch, -$taken, $type, $user, $details);
                $quantity -= $taken;
            }
        });
    }

    /**
     * Saves the medicine's details and, where given, its counted stock, expiry date and batch number.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(PharmacyInventoryItem $item, array $data, ?User $user, string $type = 'correction'): PharmacyInventoryItem
    {
        return DB::transaction(function () use ($item, $data, $user, $type): PharmacyInventoryItem {
            $target = array_key_exists('stock_quantity', $data) ? (int) $data['stock_quantity'] : null;
            $batchData = array_intersect_key($data, array_flip(['expiry_date', 'batch_number']));
            unset($data['stock_quantity'], $data['expiry_date'], $data['batch_number']);

            $this->change($item, function (PharmacyInventoryItem $item) use ($data, $batchData, $user): void {
                $item->update($data);
                $this->changeOnlyBatch($item, $batchData, $user);
            });

            $current = $item->refresh()->stock_quantity;

            return match (true) {
                $target === null || $target === $current => $item,
                $target > $current                       => $this->add($item, $target - $current, $type, $user),
                default                                  => $this->remove($item, $current - $target, $type, $user),
            };
        });
    }

    /**
     * Corrects the number or expiry date printed on one batch.
     *
     * @param  array{batch_number?: string|null, expiry_date?: string|null}  $data
     */
    public function updateBatch(PharmacyInventoryItem $item, int $batchId, array $data, ?User $user = null): PharmacyInventoryItem
    {
        return $this->change($item, fn (PharmacyInventoryItem $item) => $this->saveBatch($item, $item->batches()->findOrFail($batchId), $data, $user));
    }

    /**
     * An expiry date typed for the medicine as a whole can only mean one batch.
     *
     * @param  array{batch_number?: string|null, expiry_date?: string|null}  $data
     */
    private function changeOnlyBatch(PharmacyInventoryItem $item, array $data, ?User $user): void
    {
        if ($data === []) {
            return;
        }

        $batches = $item->batches()->where('quantity', '>', 0)->get();

        if ($batches->count() === 1) {
            $this->saveBatch($item, $batches->first(), $data, $user);

            return;
        }

        if ($batches->isEmpty()) {
            $this->saveEmptyBatch($item, $data, $user);

            if (array_key_exists('expiry_date', $data)) {
                $item->update(['expiry_date' => $data['expiry_date']]);
            }

            return;
        }

        $sameExpiry = ! array_key_exists('expiry_date', $data)
            || $this->date($data['expiry_date']) === $item->expiry_date?->toDateString();

        if (! $sameExpiry || filled($data['batch_number'] ?? null)) {
            throw new PharmacyOperationException(
                "{$item->medicine_name} has several batches. Change the batch number or expiry date on the batch itself.",
            );
        }
    }

    /**
     * Without stock the number belongs to the batch that is expected; used-up batches keep theirs.
     *
     * @param  array{batch_number?: string|null, expiry_date?: string|null}  $data
     */
    private function saveEmptyBatch(PharmacyInventoryItem $item, array $data, ?User $user): void
    {
        $expected = $item->batches()->latest('id')->get()
            ->first(fn (PharmacyStockBatch $batch): bool => $item->movements()->where('pharmacy_stock_batch_id', $batch->id)->where('quantity', '!=', 0)->doesntExist());

        if ($expected !== null) {
            $this->saveBatch($item, $expected, $data, $user);
        } elseif (filled($data['batch_number'] ?? null) && $item->batches()->where('batch_number', $data['batch_number'])->doesntExist()) {
            $item->batches()->create([...$data, 'quantity' => 0]);
        }
    }

    /**
     * @param  array{batch_number?: string|null, expiry_date?: string|null}  $data
     */
    private function saveBatch(PharmacyInventoryItem $item, PharmacyStockBatch $batch, array $data, ?User $user): void
    {
        $before = [$batch->batch_number, $batch->expiry_date?->toDateString()];
        $batch->fill($data);
        $after = [$batch->batch_number, $batch->expiry_date?->toDateString()];

        if ($batch->isDirty('expiry_date')) {
            $batch->expiry_alerted_at = null;
        }

        $batch->save();

        $changes = collect(['Batch', 'Expiry'])
            ->filter(fn (string $label, int $index): bool => $before[$index] !== $after[$index])
            ->map(fn (string $label, int $index): string => "{$label}: ".($before[$index] ?? '—').' → '.($after[$index] ?? '—'));

        if ($changes->isNotEmpty()) {
            $this->record($item, $batch, 0, (int) $item->batches()->sum('quantity'), 'batch_edit', $user, ['note' => $changes->implode('; ')]);
        }
    }

    /**
     * Runs a change on the locked item, then brings its total and nearest expiry date in line with its batches.
     *
     * @param  callable(PharmacyInventoryItem): mixed  $callback
     */
    private function change(PharmacyInventoryItem $item, callable $callback): PharmacyInventoryItem
    {
        $changed = DB::transaction(function () use ($item, $callback): PharmacyInventoryItem {
            $locked = PharmacyInventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $this->coverWithBatches($locked);
            $callback($locked);

            $stocked = $locked->batches()->where('quantity', '>', 0);
            $total = (int) (clone $stocked)->sum('quantity');

            if ($total > self::MAX_STOCK) {
                throw new PharmacyOperationException('The adjusted stock cannot exceed 10,000,000 units.');
            }

            $locked->update([
                'stock_quantity' => $total,
                ...($total > 0 ? ['expiry_date' => (clone $stocked)->min('expiry_date')] : []),
            ]);

            return $locked->refresh();
        });

        $pharmacyId = $changed->pharmacy_id;
        defer(fn () => $this->alerts->check($pharmacyId), "pharmacy-stock-alerts-{$pharmacyId}");

        return $changed;
    }

    /** Stock that was saved without a batch gets one, so nothing is lost when the total is recounted. */
    private function coverWithBatches(PharmacyInventoryItem $item): void
    {
        $missing = $item->stock_quantity - (int) $item->batches()->sum('quantity');

        if ($missing > 0) {
            $batch = $item->batches()->create(['expiry_date' => $item->expiry_date, 'quantity' => $missing]);
            $this->record($item, $batch, $missing, $item->stock_quantity, 'opening', null, []);
        }
    }

    /**
     * @param  Details  $details
     */
    private function put(PharmacyInventoryItem $item, PharmacyStockBatch $batch, int $quantity, string $type, ?User $user, array $details): void
    {
        $batch->update(['quantity' => $batch->quantity + $quantity]);
        $this->record($item, $batch, $quantity, (int) $item->batches()->sum('quantity'), $type, $user, $details);
    }

    /**
     * @param  Details  $details
     */
    private function record(PharmacyInventoryItem $item, PharmacyStockBatch $batch, int $quantity, int $balance, string $type, ?User $user, array $details): void
    {
        PharmacyStockMovement::query()->create([
            'pharmacy_id'                    => $item->pharmacy_id,
            'pharmacy_inventory_item_id'     => $item->id,
            'pharmacy_stock_batch_id'        => $batch->id,
            'pharmacy_supplier_id'           => $details['supplier_id'] ?? null,
            'pharmacy_prescription_order_id' => $details['order_id'] ?? null,
            'user_id'                        => $user?->id,
            'type'                           => $type,
            'quantity'                       => $quantity,
            'balance_after'                  => $balance,
            'invoice_number'                 => $details['invoice_number'] ?? null,
            'unit_cost'                      => $details['unit_cost'] ?? null,
            'note'                           => $details['note'] ?? null,
        ]);
    }

    private function date(CarbonInterface|string|null $date): ?string
    {
        return blank($date) ? null : Carbon::parse($date)->toDateString();
    }
}
