<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecordsUnlocked;
use App\Models\User;
use App\Services\Auth\LoginCodeService;
use App\Services\Security\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Signing in without a password: a one-time code, or the device's fingerprint or face check.
 */
class QuickSignInController extends Controller
{
    public function __construct(private readonly LoginCodeService $codes, private readonly PasskeyService $passkeys) {}

    public function sendCode(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:255']]);
        $this->codes->send($data['email']);

        return response()->json(['minutes' => LoginCodeService::MINUTES]);
    }

    public function useCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'string', 'max:255'],
            'code'     => ['required', 'digits:6'],
            'remember' => ['nullable', 'boolean'],
        ]);
        $user = $this->codes->verify($data['email'], $data['code']);

        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'This code is wrong or has expired. Ask for a new one.']);
        }

        return $this->signIn($request, $user, (bool) ($data['remember'] ?? false));
    }

    public function challenge(Request $request): JsonResponse
    {
        return response()->json($this->passkeys->options($request->session()));
    }

    public function useDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'credential_id'      => ['required', 'string', 'max:512'],
            'client_data'        => ['required', 'string', 'max:4000'],
            'authenticator_data' => ['required', 'string', 'max:4000'],
            'signature'          => ['required', 'string', 'max:2000'],
        ]);
        $user = $this->passkeys->owner($request->session(), $data);

        if ($user->blockedMessage() !== null) {
            throw ValidationException::withMessages(['passkey' => $user->blockedMessage()]);
        }

        $response = $this->signIn($request, $user, false);
        EnsureRecordsUnlocked::unlock($request);

        return $response;
    }

    private function signIn(Request $request, User $user, bool $remember): JsonResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return response()->json([
            'redirect' => $request->session()->pull('url.intended', route('dashboard', absolute: false)),
        ]);
    }
}
