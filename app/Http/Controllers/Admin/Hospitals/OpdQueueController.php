<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Enums\QueueTokenStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\QueueCheckInRequest;
use App\Http\Requests\Hospital\QueueWalkInRequest;
use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\QueueToken;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\OpdQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OpdQueueController extends Controller
{
    /**
     * The actions a token row offers, and the status each one moves it to.
     */
    private const ACTIONS = [
        'call'     => QueueTokenStatus::Called,
        'start'    => QueueTokenStatus::InConsultation,
        'complete' => QueueTokenStatus::Completed,
        'skip'     => QueueTokenStatus::Skipped,
        'requeue'  => QueueTokenStatus::Waiting,
        'cancel'   => QueueTokenStatus::Cancelled,
    ];

    public function __construct(private OpdQueueService $queue, private CurrentHospital $currentHospital) {}

    public function index(Request $request): Response
    {
        $hospital = $this->hospital($request);

        return Inertia::render('Admin/Hospitals/Queue/Index', [
            'hospital'  => $hospital?->only(['id', 'hospital_name']),
            'hospitals' => $request->user()->hasRole('Admin')
                ? Hospital::query()->orderBy('hospital_name')->get(['id', 'hospital_name'])
                : [],
            'canExport' => $request->user()->hasAnyRole(['Admin', 'Hospital']),
            'today'     => today()->toDateString(),
            'board'     => $hospital ? $this->queue->board($hospital, CarbonImmutable::today()) : null,
        ]);
    }

    public function display(Request $request): Response
    {
        $hospital = $this->hospital($request);
        abort_if($hospital === null, 404);

        return Inertia::render('Admin/Hospitals/Queue/Display', [
            'hospital' => $hospital->only(['id', 'hospital_name']),
            'doctors'  => $this->queue->display($hospital, CarbonImmutable::today()),
        ]);
    }

    public function patients(Request $request): JsonResponse
    {
        $request->validate(['search' => ['required', 'string', 'min:3', 'max:100']], [
            'search.min' => 'Type at least 3 characters.',
        ]);

        $hospital = $this->hospital($request);
        abort_if($hospital === null, 404);

        return response()->json(['data' => $this->queue->searchPatients($hospital, $request->string('search')->toString())]);
    }

    public function checkIn(QueueCheckInRequest $request): RedirectResponse
    {
        $hospital = $this->hospital($request);
        abort_if($hospital === null, 404);

        $token = $this->queue->checkIn(
            $hospital,
            Appointment::query()->findOrFail($request->integer('appointment_id')),
            $request->user(),
            $request->input('priority', QueueToken::PRIORITY_NORMAL),
        );

        return back()->with('success', "Checked in. Token {$token->token_number}.");
    }

    public function walkIn(QueueWalkInRequest $request): RedirectResponse
    {
        $hospital = $this->hospital($request);
        abort_if($hospital === null, 404);

        $token = $this->queue->walkIn(
            $hospital,
            DoctorChamber::query()->findOrFail($request->integer('chamber_id')),
            Patient::query()->where('uuid', $request->string('patient_id'))->firstOrFail(),
            $request->user(),
            $request->input('priority', QueueToken::PRIORITY_NORMAL),
            $request->input('notes'),
        );

        return back()->with('success', "Walk-in added. Token {$token->token_number}.");
    }

    public function callNext(Request $request, int $doctor): RedirectResponse
    {
        $request->validate(['room' => ['nullable', 'string', 'max:100']]);

        $hospital = $this->hospital($request);
        abort_if($hospital === null, 404);
        abort_unless($hospital->chambers()->where('doctor_id', $doctor)->exists(), 404);

        $token = $this->queue->callNext($hospital, $doctor, $request->input('room'));

        return back()->with('success', "Token {$token->token_number} called.");
    }

    public function update(Request $request, QueueToken $token, string $action): RedirectResponse
    {
        $request->validate(['room' => ['nullable', 'string', 'max:100']]);
        $this->currentHospital->authorizeFor($request->user(), $token->hospital_id);

        $token = $this->queue->moveTo($token, self::ACTIONS[$action], $request->input('room'));

        return back()->with('success', "Token {$token->token_number}: {$token->status->label()}.");
    }

    private function hospital(Request $request): ?Hospital
    {
        return $this->currentHospital->resolve(
            $request->user(),
            $request->filled('hospital_id') ? $request->integer('hospital_id') : null,
        );
    }
}
