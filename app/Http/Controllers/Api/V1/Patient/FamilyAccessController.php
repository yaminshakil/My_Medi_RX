<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use App\Services\Patients\FamilyAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The phone app's view of sharing medicines with family or a caregiver. */
class FamilyAccessController extends Controller
{
    public function __construct(private readonly FamilyAccessService $family) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponseService::success($this->family->overview($request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $caregiver = $this->family->invite($request->user(), $request->only(['email', 'relationship']));

        return ApiResponseService::success(['id' => $caregiver->id], 'Invitation sent.', Response::HTTP_CREATED);
    }

    public function show(Request $request, int $caregiver): JsonResponse
    {
        return ApiResponseService::success($this->family->shared($request->user(), $caregiver));
    }

    public function accept(Request $request, int $caregiver): JsonResponse
    {
        $this->family->accept($request->user(), $caregiver);

        return ApiResponseService::success([], 'You can now see their medicines.');
    }

    public function destroy(Request $request, int $caregiver): JsonResponse
    {
        $this->family->end($request->user(), $caregiver);

        return ApiResponseService::success([], 'Sharing has ended.');
    }
}
