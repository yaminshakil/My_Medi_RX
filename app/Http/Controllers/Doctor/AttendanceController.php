<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\AttendanceProofRequest;
use App\Services\Doctors\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Doctor/Attendance', $this->attendance->overview($request->user()));
    }

    public function store(AttendanceProofRequest $request): JsonResponse
    {
        $this->attendance->checkIn($request->user(), $request->integer('hospital_id'), $request->place(), $request->validated('device'), $request->session());

        return response()->json(['message' => 'Checked in.'], 201);
    }

    public function update(AttendanceProofRequest $request): JsonResponse
    {
        $this->attendance->checkOut($request->user(), $request->place(), $request->validated('device'), $request->session());

        return response()->json(['message' => 'Checked out.']);
    }
}
