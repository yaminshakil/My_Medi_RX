<?php

namespace App\Http\Controllers\Api\Auth;

use App\Models\Passkey;
use App\Services\ApiResponseService;
use App\Services\Auth\LoginCodeService;
use App\Services\Security\PasskeyChallengeStore;
use App\Services\Security\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sign-in for the phone app with a one-time code, or with the phone's fingerprint or face check. */
class QuickSignInController extends AuthController
{
    public function __construct(
        private readonly LoginCodeService $codes,
        private readonly PasskeyService $passkeys,
        private readonly PasskeyChallengeStore $challenges,
    ) {}

    /** The answer is the same whether or not the account exists. */
    public function sendCode(Request $request): JsonResponse
    {
        $data = $request->validate(['identifier' => ['required', 'string', 'max:255']]);
        $this->codes->send($data['identifier']);

        return ApiResponseService::success(['expires_in_minutes' => LoginCodeService::MINUTES], 'If the account exists, a sign-in code is on its way.');
    }

    public function useCode(Request $request): JsonResponse
    {
        $data = $request->validate(['identifier' => ['required', 'string', 'max:255'], 'code' => ['required', 'digits:6']]);
        $user = $this->codes->verify($data['identifier'], $data['code']);

        return $user === null
            ? ApiResponseService::error('This code is wrong or has expired. Ask for a new one.', [], Response::HTTP_UNAUTHORIZED)
            : $this->generateLoginResponse($user);
    }

    public function challenge(): JsonResponse
    {
        return $this->newChallenge();
    }

    public function useDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['challenge_id' => ['required', 'string', 'max:100'], ...PasskeyService::ANSWER_RULES]);
        $user = $this->passkeys->owner($this->challenges->take($data['challenge_id']), $data);

        return $user->blockedMessage() !== null
            ? ApiResponseService::error($user->blockedMessage(), [], Response::HTTP_UNAUTHORIZED)
            : $this->generateLoginResponse($user);
    }

    public function devices(Request $request): JsonResponse
    {
        return ApiResponseService::success($request->user()->passkeys()->latest('id')->get()->map(fn (Passkey $device): array => [
            'id'           => $device->id,
            'name'         => $device->device_name,
            'last_used_at' => $device->last_used_at?->toIso8601String(),
            'added_at'     => $device->created_at?->toIso8601String(),
        ]));
    }

    /** For adding a device, and for proving it at attendance. */
    public function deviceChallenge(Request $request): JsonResponse
    {
        return $this->newChallenge($request);
    }

    /** The password is asked so that nobody else can add their own fingerprint. */
    public function storeDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:100'],
            'password'     => ['required', 'current_password:api'],
            ...PasskeyService::REGISTER_RULES,
        ]);
        $device = $this->passkeys->register($request->user(), $this->challenges->take($data['challenge_id']), $data);

        return ApiResponseService::success(['id' => $device->id], 'Device added.', Response::HTTP_CREATED);
    }

    public function destroyDevice(Request $request, int $device): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:api']]);
        $request->user()->passkeys()->findOrFail($device)->delete();

        return ApiResponseService::success([], 'Device removed.');
    }

    private function newChallenge(?Request $request = null): JsonResponse
    {
        $session = $this->challenges->start();
        $options = $this->passkeys->options($session, $request?->user());

        return ApiResponseService::success(['challenge_id' => $this->challenges->keep($session), ...$options]);
    }
}
