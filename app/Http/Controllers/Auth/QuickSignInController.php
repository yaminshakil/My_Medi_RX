<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\LoginCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Signing in without a password, with a one-time code.
 */
class QuickSignInController extends Controller
{
    public function __construct(private readonly LoginCodeService $codes) {}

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

    private function signIn(Request $request, User $user, bool $remember): JsonResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return response()->json([
            'redirect' => $request->session()->pull('url.intended', route('dashboard', absolute: false)),
        ]);
    }
}
