<?php

namespace App\Http\Controllers\Api\Auth;

use App\Services\ApiResponseService;
use App\Services\Auth\LoginCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sign-in for the phone app with a one-time code. */
class QuickSignInController extends AuthController
{
    public function __construct(private readonly LoginCodeService $codes) {}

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
}
