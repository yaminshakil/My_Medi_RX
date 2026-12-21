<?php

namespace App\Modules\BloodBank\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Modules\BloodBank\Enums\EmergencyStatus;
use App\Modules\BloodBank\Exceptions\BloodBankException;
use App\Modules\BloodBank\Http\Requests\StorePatientDonorProfileRequest;
use App\Modules\BloodBank\Http\Requests\StorePatientEmergencyRequestRequest;
use App\Modules\BloodBank\Http\Requests\UpdatePatientDonorProfileRequest;
use App\Modules\BloodBank\Models\BloodDonor;
use App\Modules\BloodBank\Models\EmergencyRequest;
use App\Modules\BloodBank\Services\EmergencyBroadcastService;
use App\Modules\BloodBank\Services\PatientBloodBankOverview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientBloodBankController extends Controller
{
    public function __construct(private readonly EmergencyBroadcastService $broadcastService) {}

    public function index(Request $request, PatientBloodBankOverview $overview): Response|JsonResponse
    {
        if ($request->is('api/*')) {
            return response()->json(['success' => true, 'data' => $overview->forUser($request->user())]);
        }

        return Inertia::render('Patient/BloodBank/Index', $overview->forUser($request->user()));
    }

    public function store(StorePatientEmergencyRequestRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $hospital = Hospital::query()
            ->where('verification_status', 'approved')
            ->findOrFail($data['hospital_id']);

        try {
            $emergencyRequest = $this->broadcastService->broadcastForHospital(
                $request->user(),
                $hospital,
                $data,
            );
        } catch (BloodBankException $exception) {
            return $this->answer($request, false, $exception->getMessage());
        }

        if ($emergencyRequest->donors_notified_count === 0) {
            return $this->answer($request, false, 'Your request was saved, but no eligible nearby donors could be alerted. Contact the selected blood bank directly.', saved: true);
        }

        return $this->answer($request, true, "Emergency request sent to {$emergencyRequest->donors_notified_count} nearby donor(s).");
    }

    public function registerDonor(StorePatientDonorProfileRequest $request): RedirectResponse|JsonResponse
    {
        if (BloodDonor::query()->where('user_id', $request->user()->id)->exists()) {
            return $this->answer($request, false, 'You already have a donor profile. Contact the blood bank to update your registered details.');
        }

        BloodDonor::query()->create([
            ...$request->safe()->except(['consent']),
            'user_id'      => $request->user()->id,
            'email'        => $request->user()->email,
            'is_verified'  => false,
            'is_available' => true,
            'consented_at' => now(),
        ]);

        return $this->answer($request, true, 'Donor profile submitted. You can receive emergency alerts after staff verify your details.');
    }

    public function updateDonorProfile(UpdatePatientDonorProfileRequest $request): RedirectResponse|JsonResponse
    {
        $donor = BloodDonor::query()->where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->validated();
        $bloodGroupChanged = $donor->blood_group->value !== $data['blood_group'];

        $donor->update([
            ...$data,
            'is_verified' => $bloodGroupChanged ? false : $donor->is_verified,
            'verified_at' => $bloodGroupChanged ? null : $donor->verified_at,
        ]);

        return $this->answer($request, true, $bloodGroupChanged
            ? 'Donor profile updated. Your changed blood group needs verification before you can receive alerts.'
            : 'Donor profile updated.');
    }

    public function updateDonorAvailability(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'is_available' => ['required', 'boolean'],
        ]);
        $donor = BloodDonor::query()->where('user_id', $request->user()->id)->firstOrFail();
        $donor->update(['is_available' => $data['is_available']]);

        return $this->answer($request, true, $data['is_available']
            ? 'You are available for donor alerts.'
            : 'Donor alerts are paused.');
    }

    public function cancel(Request $request, EmergencyRequest $emergencyRequest): RedirectResponse|JsonResponse
    {
        abort_unless($emergencyRequest->requested_by === $request->user()->id, 404);

        try {
            $this->broadcastService->close($emergencyRequest, EmergencyStatus::Cancelled);
        } catch (BloodBankException $exception) {
            return $this->answer($request, false, $exception->getMessage());
        }

        return $this->answer($request, true, 'Emergency request cancelled.');
    }

    /** The website shows the message on the page; the phone app gets it as JSON. */
    private function answer(Request $request, bool $success, string $message, bool $saved = false): RedirectResponse|JsonResponse
    {
        if ($request->is('api/*')) {
            return response()->json(['success' => $success, 'message' => $message], $success || $saved ? 200 : 422);
        }

        return back()->withInput($success ? [] : null)->with($success ? 'success' : 'error', $message);
    }
}
