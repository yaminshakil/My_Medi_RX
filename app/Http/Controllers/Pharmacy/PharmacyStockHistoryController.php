<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Models\PharmacyStockMovement;
use App\Services\Pharmacy\PharmacyStockHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PharmacyStockHistoryController extends Controller
{
    public function __invoke(Request $request, PharmacyStockHistory $history): Response|RedirectResponse
    {
        $pharmacy = $request->user()->pharmacy;

        if ($pharmacy === null) {
            return to_route('pharmacy.profile')->with('error', 'Register your pharmacy first.');
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type'   => ['nullable', Rule::in(PharmacyStockMovement::TYPES)],
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $search = $filters['search'] ?? null;

        $movements = PharmacyStockMovement::query()->where('pharmacy_id', $pharmacy->id)
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->whereDate('created_at', '<=', $to))
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('invoice_number', 'like', "%{$search}%")
                ->orWhereHas('inventoryItem', fn ($query) => $query->whereAny(['medicine_name', 'generic_name'], 'like', "%{$search}%"))
                ->orWhereHas('batch', fn ($query) => $query->where('batch_number', 'like', "%{$search}%"))
                ->orWhereHas('supplier', fn ($query) => $query->where('company_name', 'like', "%{$search}%"))));

        return Inertia::render('Pharmacy/StockHistory', [
            'movements' => $history->paginate($movements),
            'filters'   => (object) $filters,
        ]);
    }
}
