<?php

namespace App\Services\Pharmacy;

use App\Models\Pharmacy;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyStockBatch;
use App\Notifications\PharmacyNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Tells a pharmacy once when a medicine runs low or a batch nears its expiry date. */
class PharmacyStockAlertService
{
    private const NAMED = 5;

    public function check(int $pharmacyId): void
    {
        $pharmacy = Pharmacy::query()->with('owner')->find($pharmacyId);

        if ($pharmacy?->owner === null) {
            return;
        }

        $this->lowStock($pharmacy);
        $this->expiring($pharmacy);
    }

    private function lowStock(Pharmacy $pharmacy): void
    {
        // Refilled medicines may warn again the next time they run low.
        $pharmacy->inventoryItems()->whereNotNull('low_stock_alerted_at')
            ->whereColumn('stock_quantity', '>', 'reorder_level')
            ->update(['low_stock_alerted_at' => null]);

        $items = $pharmacy->inventoryItems()->whereNull('low_stock_alerted_at')
            ->whereColumn('stock_quantity', '<=', 'reorder_level')
            ->orderBy('stock_quantity')->get();

        if ($items->isEmpty()) {
            return;
        }

        $pharmacy->inventoryItems()->whereKey($items->modelKeys())->update(['low_stock_alerted_at' => now()]);
        $names = $items->map(fn (PharmacyInventoryItem $item): string => "{$item->medicine_name} ({$item->stock_quantity} left)");

        $pharmacy->owner->notify(new PharmacyNotice(
            'pharmacy_low_stock',
            'Medicines are running low',
            $this->list($names).'. Order more to avoid running out.',
            route('admin.inventory.index', ['stock_status' => 'low'], false),
            '#FB8C00',
        ));
    }

    private function expiring(Pharmacy $pharmacy): void
    {
        $batches = PharmacyStockBatch::query()->with('inventoryItem:id,medicine_name')
            ->whereHas('inventoryItem', fn (Builder $query) => $query->where('pharmacy_id', $pharmacy->id))
            ->where('quantity', '>', 0)
            ->whereNull('expiry_alerted_at')
            ->whereDate('expiry_date', '<=', today()->addDays($pharmacy->expiry_alert_days))
            ->orderBy('expiry_date')->get();

        if ($batches->isEmpty()) {
            return;
        }

        PharmacyStockBatch::query()->whereKey($batches->modelKeys())->update(['expiry_alerted_at' => now()]);
        $names = $batches->map(fn (PharmacyStockBatch $batch): string => $batch->inventoryItem->medicine_name
            .($batch->batch_number ? " batch {$batch->batch_number}" : '')
            .($batch->isExpired() ? ' expired on ' : ' expires on ').$batch->expiry_date->format('j M Y'));

        $pharmacy->owner->notify(new PharmacyNotice(
            'pharmacy_expiry',
            'Check medicine expiry dates',
            $this->list($names).'.',
            route('admin.inventory.index', ['stock_status' => $batches->contains(fn (PharmacyStockBatch $batch): bool => ! $batch->isExpired()) ? 'expiring' : 'expired'], false),
            '#E53935',
        ));
    }

    /**
     * @param  Collection<int, string>  $names
     */
    private function list(Collection $names): string
    {
        $more = $names->count() - self::NAMED;

        return $names->take(self::NAMED)->implode(', ').($more > 0 ? " and {$more} more" : '');
    }
}
