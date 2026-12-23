<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\PharmacyOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustPharmacyInventoryStockRequest;
use App\Http\Requests\Admin\SavePharmacyInventoryItemRequest;
use App\Http\Requests\Pharmacy\ReceivePharmacyStockRequest;
use App\Models\Pharmacy;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyStockBatch;
use App\Models\PharmacySupplier;
use App\Models\Setting;
use App\Services\Pharmacy\PharmacyStockHistory;
use App\Services\Pharmacy\PharmacyStockService;
use App\Services\PharmacyInventoryAdminService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PharmacyInventoryItemController extends Controller
{
    public function __construct(private PharmacyStockService $stock) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $isAdmin = $user->hasRole('Admin');
        $userPharmacy = $user->pharmacy;

        if (! $isAdmin && ! $userPharmacy) {
            return to_route('pharmacy.profile')->with('error', 'Register your pharmacy first.');
        }

        $expiryDays = $userPharmacy?->expiry_alert_days ?? 30;

        $filters = $request->validate([
            'search'      => ['nullable', 'string', 'max:100'],
            'pharmacy_id' => $isAdmin
                ? ['nullable', 'integer', 'exists:pharmacies,id,deleted_at,NULL']
                : ['prohibited'],
            'stock_status' => ['nullable', Rule::in(['all', 'low', 'out', 'expiring', 'expired'])],
            'per_page'     => ['nullable', 'integer', Rule::in([10, 15, 25, 50])],
        ]);

        $search = $filters['search'] ?? '';
        $pharmacyId = $filters['pharmacy_id'] ?? '';
        $stockStatus = $filters['stock_status'] ?? 'all';
        $perPage = (int) ($filters['per_page'] ?? 15);

        $inventoryQuery = PharmacyInventoryItem::query()
            ->when(
                ! $isAdmin,
                fn (Builder $query) => $query->where('pharmacy_id', $userPharmacy->id)
            );

        $items = (clone $inventoryQuery)
            ->with(['pharmacy:id,name', 'batches'])
            ->when(
                $isAdmin && $pharmacyId !== '',
                fn (Builder $query) => $query->where('pharmacy_id', $filters['pharmacy_id'])
            )
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('medicine_name', 'like', "%{$search}%")
                        ->orWhere('generic_name', 'like', "%{$search}%")
                        ->orWhere('strength', 'like', "%{$search}%")
                        ->orWhereHas('pharmacy', fn (Builder $pharmacyQuery) => $pharmacyQuery
                            ->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($stockStatus === 'low', fn (Builder $query) => $query->lowStock())
            ->when($stockStatus === 'out', fn (Builder $query) => $query->where('stock_quantity', 0))
            ->when($stockStatus === 'expiring', fn (Builder $query) => $query->expiringWithin($expiryDays))
            ->when($stockStatus === 'expired', fn (Builder $query) => $query->expired())
            ->orderBy('medicine_name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (PharmacyInventoryItem $item): array => [
                ...$item->only(['discount_min_quantity']),
                'discount_starts_on'  => $item->discount_starts_on?->toDateString(),
                'discount_ends_on'    => $item->discount_ends_on?->toDateString(),
                'discount_running'    => $item->isDiscountRunning(),
                'id'                  => $item->id,
                'pharmacy_id'         => $item->pharmacy_id,
                'medicine_name'       => $item->medicine_name,
                'generic_name'        => $item->generic_name,
                'strength'            => $item->strength,
                'dosage_form'         => $item->dosage_form,
                'manufacturer'        => $item->manufacturer,
                'batch_count'         => $item->batches->where('quantity', '>', 0)->count(),
                'batch_number'        => $this->batchNumber($item),
                'regular_price'       => $item->regular_price,
                'discount_percentage' => $item->discount_percentage,
                'stock_quantity'      => $item->stock_quantity,
                'reorder_level'       => $item->reorder_level,
                'expiry_date'         => $item->expiry_date?->toDateString(),
                'pharmacy'            => [
                    'id'   => $item->pharmacy->id,
                    'name' => $item->pharmacy->name,
                ],
            ]);

        return Inertia::render('Admin/Inventory/Index', [
            'inventory'      => $items,
            'isAdmin'        => $isAdmin,
            'expiryDays'     => $expiryDays,
            'currencySymbol' => Setting::getValue('currency_symbol', '$'),
            'currencyCode'   => Setting::getValue('currency', 'USD'),
            'pharmacies'     => Pharmacy::query()
                ->select(['id', 'name'])
                ->when(
                    ! $isAdmin,
                    fn (Builder $query) => $query->whereKey($userPharmacy->id)
                )
                ->orderBy('name')
                ->orderBy('id')
                ->get(),
            'filters' => [
                'search'       => $search,
                'pharmacy_id'  => (string) $pharmacyId,
                'stock_status' => $stockStatus,
                'per_page'     => $perPage,
            ],
            'stats' => [
                'totalItems'        => (clone $inventoryQuery)->count(),
                'totalUnits'        => (clone $inventoryQuery)->sum('stock_quantity'),
                'lowStockItems'     => (clone $inventoryQuery)->lowStock()->count(),
                'outOfStockItems'   => (clone $inventoryQuery)->where('stock_quantity', 0)->count(),
                'expiringSoonItems' => (clone $inventoryQuery)->expiringWithin($expiryDays)->count(),
                'expiredItems'      => (clone $inventoryQuery)->expired()->count(),
            ],
        ]);
    }

    /** One medicine with its batches and stock history. */
    public function show(Request $request, PharmacyInventoryItem $inventoryItem, PharmacyStockHistory $history): Response
    {
        $this->authorizeItem($request, $inventoryItem);
        $inventoryItem->load('pharmacy:id,name,expiry_alert_days');

        return Inertia::render('Admin/Inventory/Show', [
            'item' => [
                ...$inventoryItem->only(['id', 'medicine_name', 'generic_name', 'strength', 'dosage_form', 'manufacturer', 'regular_price', 'discount_percentage', 'discount_min_quantity', 'stock_quantity', 'reorder_level']),
                'discount_starts_on' => $inventoryItem->discount_starts_on?->toDateString(),
                'discount_ends_on'   => $inventoryItem->discount_ends_on?->toDateString(),
                'pharmacy'           => $inventoryItem->pharmacy->name,
            ],
            'batches' => $inventoryItem->batches()->where('quantity', '>', 0)
                ->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->get()
                ->map(fn (PharmacyStockBatch $batch): array => [
                    'id'           => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'expiry_date'  => $batch->expiry_date?->toDateString(),
                    'quantity'     => $batch->quantity,
                    'state'        => match (true) {
                        $batch->isExpired()                                                                                                     => 'expired',
                        $batch->expiry_date !== null && $batch->expiry_date->lte(today()->addDays($inventoryItem->pharmacy->expiry_alert_days)) => 'expiring',
                        default                                                                                                                 => 'good',
                    },
                ]),
            'movements' => $history->paginate($inventoryItem->movements()->getQuery()),
            'suppliers' => PharmacySupplier::query()->where('pharmacy_id', $inventoryItem->pharmacy_id)
                ->where('is_active', true)->orderBy('company_name')->get(['id', 'company_name']),
            'currencySymbol' => Setting::getValue('currency_symbol', '$'),
        ]);
    }

    public function receive(ReceivePharmacyStockRequest $request, PharmacyInventoryItem $inventoryItem): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->stock->receive($inventoryItem, $data['quantity'], 'purchase', $request->user(), $data);
        } catch (PharmacyOperationException $exception) {
            throw ValidationException::withMessages(['quantity' => $exception->getMessage()]);
        }

        return back()->with('success', 'Stock received.');
    }

    public function updateBatch(Request $request, PharmacyInventoryItem $inventoryItem, int $batch): RedirectResponse
    {
        $this->authorizeItem($request, $inventoryItem);
        $this->stock->updateBatch($inventoryItem, $batch, $request->validate([
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expiry_date'  => ['nullable', 'date'],
        ]), $request->user());

        return back()->with('success', 'Batch updated.');
    }

    public function store(SavePharmacyInventoryItemRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $pharmacy = $request->user()->hasRole('Admin')
            ? Pharmacy::query()->findOrFail($data['pharmacy_id'])
            : $request->user()->pharmacy;

        if (! $pharmacy) {
            abort(403, 'You are not associated with a pharmacy.');
        }

        $this->stock->create($pharmacy->id, [
            'regular_price'       => 0,
            'discount_percentage' => 0,
            ...Arr::except($data, 'pharmacy_id'),
        ], $request->user());

        return to_route('admin.inventory.index')->with('success', 'Inventory item added.');
    }

    public function update(
        SavePharmacyInventoryItemRequest $request,
        PharmacyInventoryItem $inventoryItem,
    ): RedirectResponse {
        try {
            $this->stock->update($inventoryItem, $request->validated(), $request->user());
        } catch (PharmacyOperationException $exception) {
            throw ValidationException::withMessages(['expiry_date' => $exception->getMessage()]);
        }

        return to_route('admin.inventory.index')->with('success', 'Inventory item updated.');
    }

    public function adjustStock(
        AdjustPharmacyInventoryStockRequest $request,
        PharmacyInventoryItem $inventoryItem,
        PharmacyInventoryAdminService $inventory,
    ): RedirectResponse {
        $data = $request->validated();
        $inventory->adjustStock(
            $inventoryItem,
            $data['direction'],
            $data['quantity'],
            $request->user(),
            $data,
        );

        return back()->with('success', 'Stock quantity adjusted.');
    }

    public function destroy(Request $request, PharmacyInventoryItem $inventoryItem): RedirectResponse
    {
        $this->authorizeItem($request, $inventoryItem);

        DB::transaction(function () use ($inventoryItem): void {
            $lockedItem = PharmacyInventoryItem::query()
                ->lockForUpdate()
                ->findOrFail($inventoryItem->id);

            if ($lockedItem->dispenses()->exists()) {
                throw ValidationException::withMessages([
                    'inventoryItem' => 'This item cannot be deleted because it has dispense history.',
                ]);
            }

            // Deleting would erase what was bought from suppliers, returned or written off.
            if ($lockedItem->movements()->whereNotIn('type', ['opening', 'import', 'correction', 'batch_edit'])->exists()) {
                throw ValidationException::withMessages([
                    'inventoryItem' => 'This item cannot be deleted because it has stock history. Set its reorder level to 0 if you no longer sell it.',
                ]);
            }

            $lockedItem->delete();
        });

        return to_route('admin.inventory.index')->with('success', 'Inventory item deleted.');
    }

    /** The one number that can be shown for the medicine: of its only batch, or of the one expected first. */
    private function batchNumber(PharmacyInventoryItem $item): ?string
    {
        $stocked = $item->batches->where('quantity', '>', 0);

        return match ($stocked->count()) {
            0       => $item->batches->sortBy('id')->last()?->batch_number,
            1       => $stocked->first()->batch_number,
            default => null,
        };
    }

    private function authorizeItem(Request $request, PharmacyInventoryItem $item): void
    {
        $user = $request->user();

        abort_unless(
            $user->hasRole('Admin') || ($user->hasRole('Pharmacy') && $item->pharmacy_id === $user->pharmacy?->id),
            403,
        );
    }
}
