<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\MedicationLog;
use App\Services\Patients\MedicationDoseService;
use Illuminate\Http\JsonResponse;

/**
 * Answers the Taken and Snooze buttons on a lock-screen alert. The signed link
 * is the proof that the alert came from us, so no sign-in is needed.
 */
class DoseResponseController extends Controller
{
    public const SNOOZE_MINUTES = 15;

    public function __invoke(MedicationDoseService $doses, MedicationLog $log, string $action): JsonResponse
    {
        if ($action === 'taken') {
            $doses->take($log);
        } else {
            abort_unless($doses->isOpen($log), 422, 'This dose can no longer be snoozed.');
            $doses->snooze($log, self::SNOOZE_MINUTES);
        }

        return response()->json(['message' => __("reminders.{$action}_done", locale: $log->patient?->user?->locale)]);
    }
}
