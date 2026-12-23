<?php

namespace App\Http\Controllers\Api\Doctors;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\AttendanceProofRequest;
use App\Services\ApiResponseService;
use App\Services\Doctors\AttendanceService;
use App\Services\Security\PasskeyChallengeStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance, private readonly PasskeyChallengeStore $challenges) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponseService::success($this->attendance->overview($request->user()));
    }

    public function store(AttendanceProofRequest $request): JsonResponse
    {
        $visit = $this->attendance->checkIn(
            $request->user(), $request->integer('hospital_id'), $request->place(), $request->validated('device'), $this->challenges->take($request->validated('challenge_id')),
        );

        return ApiResponseService::success(['id' => $visit->id, 'checked_in_at' => $visit->checked_in_at->toIso8601String()], 'Checked in.', Response::HTTP_CREATED);
    }

    public function update(AttendanceProofRequest $request): JsonResponse
    {
        $visit = $this->attendance->checkOut(
            $request->user(), $request->place(), $request->validated('device'), $this->challenges->take($request->validated('challenge_id')),
        );

        return ApiResponseService::success(['id' => $visit->id, 'checked_out_at' => $visit->checked_out_at->toIso8601String()], 'Checked out.');
    }
}
