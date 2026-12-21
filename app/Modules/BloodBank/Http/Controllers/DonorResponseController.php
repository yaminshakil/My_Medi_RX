<?php

namespace App\Modules\BloodBank\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BloodBank\Models\BloodDonor;
use App\Modules\BloodBank\Models\EmergencyRequest;
use App\Modules\BloodBank\Services\EmergencyBroadcastService;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/** Landing page for the links in the donor email and phone alert. The `signed` middleware has already checked the URL. */
class DonorResponseController extends Controller
{
    public function __invoke(
        EmergencyBroadcastService $service,
        EmergencyRequest $emergencyRequest,
        BloodDonor $donor,
        string $response
    ): Response {
        $asking = $response === 'ask';
        $hospital = $emergencyRequest->hospital;

        return Inertia::render('BloodBank/Public/DonorResponse', [
            'recorded' => $asking
                ? $emergencyRequest->isOpen()
                : $service->recordDonorResponse($emergencyRequest, $donor, $response),
            'response'   => $response,
            'hospital'   => $hospital?->hospital_name,
            'phone'      => $hospital?->emergency_contact ?: $hospital?->mobile_number ?: $hospital?->phone_number,
            'bloodGroup' => $emergencyRequest->blood_group->value,
            'donor'      => $donor->name,
            'links'      => $asking ? [
                'accepted' => $this->link($emergencyRequest, $donor, 'accepted'),
                'declined' => $this->link($emergencyRequest, $donor, 'declined'),
            ] : null,
        ]);
    }

    private function link(EmergencyRequest $request, BloodDonor $donor, string $response): string
    {
        return URL::temporarySignedRoute(
            'blood-bank.donor-response',
            now()->addHours(config('blood-bank.emergency.response_link_ttl_hours')),
            ['emergencyRequest' => $request->id, 'donor' => $donor->id, 'response' => $response],
        );
    }
}
