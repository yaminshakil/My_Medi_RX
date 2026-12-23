<?php

namespace App\Http\Controllers\Api\Doctors;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\SignatureRequest;
use App\Models\Doctor;
use App\Services\ApiResponseService;
use App\Services\Doctors\SignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SignatureController extends Controller
{
    public function __construct(private readonly SignatureService $signatures) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponseService::success(['image' => $this->signatures->image($this->profile($request)->signature_path)]);
    }

    public function store(SignatureRequest $request): JsonResponse
    {
        $profile = $this->profile($request);
        $this->signatures->save($profile, $request->file('signature'));

        return ApiResponseService::success(['image' => $this->signatures->image($profile->signature_path)], 'Signature saved.');
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->signatures->remove($this->profile($request));

        return ApiResponseService::success([], 'Signature removed.');
    }

    private function profile(Request $request): Doctor
    {
        return $request->user()->doctor ?? abort(404, 'Complete your doctor profile first.');
    }
}
