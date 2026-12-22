<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Services\Sms\SmsInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * One-time sign-in codes, sent to the account's email address and, once an SMS
 * provider is set up, to its mobile number.
 */
class LoginCodeService
{
    public const MINUTES = 10;

    private const TRIES = 5;

    private const CODES_PER_DAY = 10;

    /**
     * Says nothing about whether the account exists; the message goes out after the reply.
     */
    public function send(string $typed): void
    {
        $user = LoginIdentity::find($typed);

        if ($user === null || $user->blockedMessage() !== null) {
            return;
        }

        if (! RateLimiter::attempt("login-code-send:{$user->id}", self::CODES_PER_DAY, fn (): bool => true, 86400)) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($user), Hash::make($code), now()->addMinutes(self::MINUTES));
        RateLimiter::clear($this->triesKey($user));

        defer(function () use ($user, $code): void {
            try {
                $user->notify(new LoginCodeNotification($code, self::MINUTES));
            } catch (Throwable $error) {
                report($error);
            }

            // The sandbox driver only writes to the log, where a code must never appear.
            if ($user->mobile && config('sms.default') !== 'sandbox') {
                try {
                    app(SmsInterface::class)->send($user->mobile, "Your sign-in code is {$code}. Never share it.");
                } catch (Throwable $error) {
                    report($error);
                }
            }
        });
    }

    /**
     * The account the code belongs to, or null. A code works once.
     */
    public function verify(string $typed, string $code): ?User
    {
        $user = LoginIdentity::find($typed);

        if ($user === null || RateLimiter::tooManyAttempts($this->triesKey($user), self::TRIES)) {
            return null;
        }

        RateLimiter::hit($this->triesKey($user), self::MINUTES * 60);
        $saved = Cache::get($this->key($user));

        if (! is_string($saved) || ! Hash::check($code, $saved) || ! Cache::forget($this->key($user))) {
            return null;
        }

        return $user->blockedMessage() === null ? $user : null;
    }

    private function key(User $user): string
    {
        return "login-code:{$user->id}";
    }

    private function triesKey(User $user): string
    {
        return "login-code-try:{$user->id}";
    }
}
