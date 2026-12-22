<?php

namespace App\Services\Pharmacy;

use App\Models\PharmacyStockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class PharmacyStockHistory
{
    /**
     * @param  Builder<PharmacyStockMovement>  $movements
     */
    public function paginate(Builder $movements): LengthAwarePaginator
    {
        return $movements
            ->with([
                'inventoryItem:id,medicine_name,strength',
                'batch:id,batch_number',
                'supplier:id,company_name',
                'user:id,name',
                'order:id,prescription_id',
                'order.prescription:id,prescription_number',
            ])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PharmacyStockMovement $movement): array => [
                'id'             => $movement->id,
                'at'             => $movement->created_at->toIso8601String(),
                'type'           => $movement->type,
                'quantity'       => $movement->quantity,
                'balance_after'  => $movement->balance_after,
                'item_id'        => $movement->pharmacy_inventory_item_id,
                'medicine'       => trim("{$movement->inventoryItem?->medicine_name} {$movement->inventoryItem?->strength}"),
                'batch_number'   => $movement->batch?->batch_number,
                'supplier'       => $movement->supplier?->company_name,
                'invoice_number' => $movement->invoice_number,
                'unit_cost'      => $movement->unit_cost,
                'order_id'       => $movement->pharmacy_prescription_order_id,
                'prescription'   => $movement->order?->prescription?->prescription_number,
                'note'           => $movement->note,
                'user'           => $movement->user?->name,
            ]);
    }
}
