<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\SavePharmacySupplierRequest;
use App\Models\PharmacyStockMovement;
use App\Models\PharmacySupplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PharmacySupplierController extends Controller
{
    private const RECENT_INVOICES = 5;

    public function index(Request $request): Response|RedirectResponse
    {
        $pharmacy = $request->user()->pharmacy;

        if ($pharmacy === null) {
            return to_route('pharmacy.profile')->with('error', 'Register your pharmacy first.');
        }

        $search = trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));
        $suppliers = $pharmacy->suppliers()
            ->when($search !== '', fn ($query) => $query->whereAny(['company_name', 'agent_name', 'phone'], 'like', "%{$search}%"))
            ->orderByDesc('is_active')->orderBy('company_name')
            ->paginate(15)->withQueryString();

        return Inertia::render('Pharmacy/Suppliers', [
            'suppliers' => $suppliers->through(fn (PharmacySupplier $supplier): array => [
                ...$supplier->only(['id', 'company_name', 'agent_name', 'phone', 'email', 'address', 'notes', 'is_active']),
                'deliveries' => $supplier->movements()->where('type', 'purchase')->count(),
                'invoices'   => $supplier->movements()->where('type', 'purchase')->whereNotNull('invoice_number')
                    ->selectRaw('invoice_number, MAX(created_at) as received_at')
                    ->groupBy('invoice_number')->orderByDesc('received_at')->limit(self::RECENT_INVOICES)->get()
                    ->map(fn (PharmacyStockMovement $movement): array => [
                        'number' => $movement->invoice_number,
                        'date'   => substr((string) $movement->received_at, 0, 10),
                    ]),
            ]),
            'search' => $search,
        ]);
    }

    public function store(SavePharmacySupplierRequest $request): RedirectResponse
    {
        $request->user()->pharmacy->suppliers()->create($request->validated());

        return back()->with('success', 'Supplier added.');
    }

    public function update(SavePharmacySupplierRequest $request, int $supplier): RedirectResponse
    {
        $request->user()->pharmacy->suppliers()->findOrFail($supplier)->update($request->validated());

        return back()->with('success', 'Supplier saved.');
    }

    public function destroy(Request $request, int $supplier): RedirectResponse
    {
        $supplier = ($request->user()->pharmacy ?? abort(404))->suppliers()->findOrFail($supplier);

        if ($supplier->movements()->exists()) {
            $supplier->update(['is_active' => false]);

            return back()->with('success', 'This supplier has stock history, so it was made inactive instead of deleted.');
        }

        $supplier->delete();

        return back()->with('success', 'Supplier deleted.');
    }
}
