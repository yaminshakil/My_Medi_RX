<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Security\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Phones and computers whose fingerprint or face check may sign this account in.
 */
class SignInDeviceController extends Controller
{
    public function __construct(private readonly PasskeyService $passkeys) {}

    public function index(Request $request): Response
    {
        return Inertia::render('settings/devices', [
            'devices' => $request->user()->passkeys()->latest('id')->get(['id', 'device_name', 'last_used_at', 'created_at']),
        ]);
    }

    public function challenge(Request $request): JsonResponse
    {
        return response()->json($this->passkeys->options($request->session(), $request->user()));
    }

    /**
     * The password is asked so that nobody else can add their own fingerprint.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password'           => ['required', 'current_password:web'],
            'credential_id'      => ['required', 'string', 'max:512'],
            'public_key'         => ['required', 'string', 'max:2000'],
            'client_data'        => ['required', 'string', 'max:4000'],
            'authenticator_data' => ['required', 'string', 'max:4000'],
            'device_name'        => ['nullable', 'string', 'max:100'],
        ]);
        $this->passkeys->register($request->user(), $request->session(), $data);

        return response()->json(['message' => 'Device added.'], 201);
    }

    public function destroy(Request $request, int $passkey): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        $request->user()->passkeys()->findOrFail($passkey)->delete();

        return back();
    }
}
