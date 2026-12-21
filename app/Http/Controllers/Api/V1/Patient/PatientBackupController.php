<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\Patients\PatientBackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PatientBackupController extends Controller
{
    public function __construct(private readonly PatientBackupService $backups) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->patient($request)->backups()->latest('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Backup saved.',
            'data'    => $this->backups->create($this->patient($request)),
        ], 201);
    }

    /**
     * The current state is saved first, so a restore can itself be undone.
     */
    public function restore(Request $request, int $backup): JsonResponse
    {
        $patient = $this->patient($request);
        $backup = $patient->backups()->findOrFail($backup);
        $this->backups->create($patient, automatic: true, keep: $backup);

        return response()->json([
            'message' => 'Backup restored.',
            'data'    => $this->backups->restore($backup),
        ]);
    }

    public function destroy(Request $request, int $backup): JsonResponse
    {
        $this->patient($request)->backups()->findOrFail($backup)->delete();

        return response()->json(['message' => 'Backup deleted.']);
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
