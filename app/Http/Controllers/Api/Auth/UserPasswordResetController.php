<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use App\Services\ApiResponseService;
use Carbon\Carbon;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class UserPasswordResetController extends Controller
{
    /** Codes that may be tried in ten minutes, checking and resetting together. Asking for a new code does not add more. */
    private const TRIES = 10;

    private function triesKey(string $email): string
    {
        return 'password-otp-try:'.strtolower($email);
    }

    /**
     * Send a password reset link to the given user.
     *
     * @return JsonResponse
     */
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $status = Password::sendResetLink(
            $request->only('email')
        );

        Log::info('Password reset email result', [
            'status' => $status,
        ]);

        if ($status === Password::RESET_LINK_SENT) {
            return ApiResponseService::success(
                [],
                'We have emailed your password reset link!'
            );
        }

        Log::warning('Password reset email was not sent', [
            'status' => $status,
        ]);

        return ApiResponseService::error(
            $this->getErrorMessage($status)
        );
    }

    /**
     * Verify if a password reset token is valid.
     *
     * @return JsonResponse
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'otp_code' => 'required|string',
        ]);

        $email = $request->input('email');
        $token = $request->input('otp_code');

        if (RateLimiter::tooManyAttempts($this->triesKey($email), self::TRIES)) {
            return ApiResponseService::error('Too many tries. Please wait 10 minutes and try again.');
        }

        RateLimiter::hit($this->triesKey($email), 600);

        // Get the user by email
        $user = User::where('email', $email)->first();

        if (! $user) {
            return ApiResponseService::error('This password reset token is invalid or has expired.');
        }

        // Check if token is an OTP code (6 digits)
        if (preg_match('/^\d{6}$/', $token)) {
            // It's an OTP code - validate against stored OTP
            $storedOtp = DB::table('password_reset_otps')
                ->where('email', $email)
                ->where('otp', $token)
                ->where('expires_at', '>', Carbon::now('UTC'))
                ->first();

            if ($storedOtp) {
                return ApiResponseService::success([], 'Token is valid');
            } else {
                return ApiResponseService::error('This password reset token is invalid or has expired.');
            }
        } else {
            // It's a regular token - use existing validation logic
            // Check if token exists in password_resets table
            $passwordReset = DB::table('password_reset_tokens')
                ->where('email', $email)
                ->where('created_at', '>=', now()->subMinutes(config('auth.passwords.users.expire')))
                ->first();

            if (! $passwordReset) {
                return ApiResponseService::error('This password reset token is invalid or has expired.');
            }

            // Verify the token using Laravel's hash check (tokens are hashed in database)
            if (! Hash::check($token, $passwordReset->token)) {
                return ApiResponseService::error('This password reset token is invalid.');
            }

            return ApiResponseService::success([], 'Token is valid');
        }
    }

    /**
     * Reset the given user's password.
     *
     * @return JsonResponse
     */
    public function reset(Request $request)
    {
        $request->validate([
            'otp_code' => 'required',
            'email'    => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $email = $request->input('email');
        $otp_code = $request->input('otp_code');
        $password = $request->input('password');
        $passwordConfirmation = $request->input('password_confirmation');

        if (RateLimiter::tooManyAttempts($this->triesKey($email), self::TRIES)) {
            return ApiResponseService::error('Too many tries. Please wait 10 minutes and try again.');
        }

        RateLimiter::hit($this->triesKey($email), 600);

        // Get the user
        $user = User::where('email', $email)->first();

        if (! $user) {
            return ApiResponseService::error("We can't find a user with that email address.");
        }

        // Check if token is an OTP code (6 digits)
        if (preg_match('/^\d{6}$/', $otp_code)) {
            // It's an OTP code - validate against stored OTP
            $storedOtp = DB::table('password_reset_otps')
                ->where('email', $email)
                ->where('otp', $otp_code)
                ->where('expires_at', '>', now())
                ->first();

            if (! $storedOtp) {
                return ApiResponseService::error('This password reset token is invalid or has expired.');
            }

            // OTP is valid - proceed with password reset
            $attributes = [
                'password' => $password,
            ];

            // Reset remember token if column exists
            if (Schema::hasColumn($user->getTable(), 'remember_token')) {
                $attributes['remember_token'] = Str::random(60);
            }

            $user->forceFill($attributes)->save();

            RateLimiter::clear($this->triesKey($email));

            // Delete the OTP after successful reset
            DB::table('password_reset_otps')
                ->where('email', $email)
                ->where('otp', $otp_code)
                ->delete();

            event(new PasswordReset($user));

            \Log::info('Password reset successful using OTP', [
                'email' => $email,
            ]);

            return ApiResponseService::success([], 'Your password has been reset successfully. You can now login with your new password.');
        } else {
            // It's a regular token - use existing Laravel password reset logic
            $status = Password::broker('users')->reset(
                $request->only('email', 'password', 'password_confirmation', 'otp_code'),
                function ($user, $password) {
                    $attributes = [
                        'password' => $password,
                    ];

                    // Reset remember token if column exists
                    if (Schema::hasColumn($user->getTable(), 'remember_token')) {
                        $attributes['remember_token'] = Str::random(60);
                    }

                    $user->forceFill($attributes)->save();

                    event(new PasswordReset($user));
                }
            );

            if ($status === Password::PASSWORD_RESET) {
                return ApiResponseService::success([], 'Your password has been reset successfully. You can now login with your new password.');
            }

            // Map Laravel password status to user-friendly messages
            $errorMessage = $this->getErrorMessage($status);

            return ApiResponseService::error($errorMessage);
        }
    }

    /**
     * Change the signed-in user's password, once they have proved they know the current one.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password'      => ['required', 'current_password:api'],
            'password'              => ['required', PasswordRule::defaults()],
            'password_confirmation' => ['required', 'same:password'],
        ], [
            ...RegisteredUserController::MESSAGES,
            'current_password.required'         => 'Please enter your current password.',
            'current_password.current_password' => 'Your current password is not correct.',
        ]);

        // A new remember token signs out browsers that were kept signed in with the old password.
        $request->user()->forceFill([
            'password'       => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        return ApiResponseService::success([], 'Your password has been changed.');
    }

    /**
     * Send OTP code to user's email for password reset.
     *
     * @return JsonResponse
     */
    public function sendOtp(Request $request)
    {
        // Validate request parameters
        $request->validate([
            'email' => 'required|email',
            'type'  => 'nullable|string|max:50',
        ]);

        $email = $request->input('email');
        // Made here, never taken from the request: a caller who chose the code could reset anyone's password.
        $otp = (string) random_int(100000, 999999);
        $type = $request->input('type', 'password_reset');

        // Check if user exists
        $user = User::where('email', $email)->first();

        if (! $user) {
            return ApiResponseService::error('No account found with this email address');
        }

        // CRITICAL: Store OTP temporarily (expires in 10 minutes)
        // This allows backend to validate OTP later when used as token
        try {
            DB::table('password_reset_otps')->updateOrInsert(
                ['email' => $email, 'type' => $type],
                [
                    'otp'        => $otp,
                    'expires_at' => now()->addMinutes(10), // Expires in 10 minutes
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        } catch (\Exception $e) {
            \Log::error('Failed to store password reset OTP', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return ApiResponseService::error('Failed to process OTP request. Please try again later.');
        }

        // Send email with OTP
        try {
            $user->notify(new PasswordResetOtpNotification($otp));

            \Log::info('Password reset OTP sent successfully', [
                'email' => $email,
                'type'  => $type,
            ]);

            return ApiResponseService::success([], 'OTP code sent to your email. Please check your inbox.');
        } catch (\Exception $e) {
            \Log::error('Failed to send password reset OTP', [
                'email' => $email,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return ApiResponseService::error('Failed to send email. Please try again later.');
        }
    }

    /**
     * Get user-friendly error message from Laravel password status.
     *
     * @param  string  $status
     * @return string
     */
    private function getErrorMessage($status)
    {
        $messages = [
            Password::INVALID_USER    => "We can't find a user with that email address.",
            Password::INVALID_TOKEN   => 'This password reset token is invalid.',
            Password::RESET_THROTTLED => 'Please wait before retrying.',
        ];

        return $messages[$status] ?? 'Unable to process password reset. Please try again.';
    }
}
