<?php

namespace App\Http\Controllers\Api\V1\Pharmacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\SavePharmacySupplierRequest;
use App\Models\PharmacySupplier;
use App\Services\ApiResponseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PharmacySupplierController extends Controller
{
    private const FIELDS = ['id', 'company_name', 'agent_name', 'phone', 'email', 'address', 'notes', 'is_active'];

    public function index(Request $request): JsonResponse
    {
        $pharmacy = $request->user()->pharmacy ?? abort(404, 'Register your pharmacy first.');

        return ApiResponseService::success($pharmacy->suppliers()->orderByDesc('is_active')->orderBy('company_name')->get(self::FIELDS));
    }

    public function store(SavePharmacySupplierRequest $request): JsonResponse
    {
        $supplier = $request->user()->pharmacy->suppliers()->create($request->validated());

        return ApiResponseService::success($this->present($supplier), 'Supplier added.', 201);
    }

    public function update(SavePharmacySupplierRequest $request, int $supplier): JsonResponse
    {
        $supplier = $request->user()->pharmacy->suppliers()->findOrFail($supplier);
        $supplier->update($request->validated());

        return ApiResponseService::success($this->present($supplier), 'Supplier saved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PharmacySupplier $supplier): array
    {
        return $supplier->refresh()->only(self::FIELDS);
    }
}
