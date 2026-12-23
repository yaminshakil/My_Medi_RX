<?php

namespace App\Http\Controllers\Eprescriptions;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Services\Eprescriptions\AppointmentBookingRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The bookable slots of a chamber on one day, worked out with the same rules
 * that check a booking, for the web booking form and the mobile app.
 */
class AppointmentSlotController extends Controller
{
    public function __invoke(Request $request, AppointmentBookingRules $rules): JsonResponse
    {
        $validated = $request->validate([
            'chamber_id' => ['required', 'integer', 'exists:doctor_chambers,id,deleted_at,NULL'],
            'date'       => ['required', 'date_format:Y-m-d'],
            'ignore'     => ['nullable', 'integer'],
        ]);

        $chamber = DoctorChamber::query()->findOrFail($validated['chamber_id']);

        // When editing, the appointment's own slot counts as free. This only
        // shapes the list; saving checks the booking again on its own terms.
        $ignore = isset($validated['ignore']) ? Appointment::query()->find($validated['ignore']) : null;

        return response()->json(
            $rules->slotsFor($chamber, CarbonImmutable::parse($validated['date']), $ignore),
        );
    }
}
