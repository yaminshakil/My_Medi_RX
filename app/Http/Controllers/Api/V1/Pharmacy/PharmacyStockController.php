<?php

namespace App\Http\Controllers\Api\V1\Pharmacy;

use App\Exceptions\PharmacyOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustPharmacyInventoryStockRequest;
use App\Http\Requests\Pharmacy\ReceivePharmacyStockRequest;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyStockBatch;
use App\Models\PharmacyStockMovement;
use App\Services\ApiResponseService;
use App\Services\Pharmacy\PharmacyStockHistory;
use App\Services\Pharmacy\PharmacyStockService;
use App\Services\PharmacyInventoryAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PharmacyStockController extends Controller
{
    public function receive(ReceivePharmacyStockRequest $request, PharmacyInventoryItem $inventoryItem, PharmacyStockService $stock): JsonResponse
    {
        $data = $request->validated();

        try {
            $item = $stock->receive($inventoryItem, (int) $data['quantity'], 'purchase', $request->user(), $data);
        } catch (PharmacyOperationException $exception) {
            return ApiResponseService::error($exception->getMessage(), [], $exception->statusCode);
        }

        return ApiResponseService::success($this->present($item), 'Stock received.');
    }

    public function adjust(AdjustPharmacyInventoryStockRequest $request, PharmacyInventoryItem $inventoryItem, PharmacyInventoryAdminService $inventory): JsonResponse
    {
        $data = $request->validated();
        $item = $inventory->adjustStock($inventoryItem, $data['direction'], (int) $data['quantity'], $request->user(), $data);

        return ApiResponseService::success($this->present($item), 'Stock updated.');
    }

    public function history(Request $request, PharmacyStockHistory $history): JsonResponse
    {
        $pharmacy = $request->user()->pharmacy ?? abort(404, 'Register your pharmacy first.');
        $itemId = $request->validate(['inventory_item_id' => ['nullable', 'integer']])['inventory_item_id'] ?? null;

        return ApiResponseService::success($history->paginate(PharmacyStockMovement::query()
            ->where('pharmacy_id', $pharmacy->id)
            ->when($itemId, fn ($query) => $query->where('pharmacy_inventory_item_id', $itemId))));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PharmacyInventoryItem $item): array
    {
        return [
            ...$item->only(['id', 'medicine_name', 'stock_quantity', 'reorder_level']),
            'expiry_date' => $item->expiry_date?->toDateString(),
            'batches'     => $item->batches()->where('quantity', '>', 0)->orderBy('expiry_date')->get()
                ->map(fn (PharmacyStockBatch $batch): array => [
                    ...$batch->only(['id', 'batch_number', 'quantity']),
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                ])->all(),
        ];
    }
}
