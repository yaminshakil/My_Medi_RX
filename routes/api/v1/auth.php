<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\QuickSignInController;
use App\Http\Controllers\Api\Auth\UserPasswordResetController;
use App\Http\Controllers\Api\FirebaseDeviceTokenController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('register');
Route::post('/auth/login', [AuthController::class, 'login'])->name('login');

// Sign-in with a one-time code, or with a fingerprint or face check on a phone that was added before
Route::controller(QuickSignInController::class)->prefix('auth')->name('auth.')->group(function () {
    Route::post('/otp/send', 'sendCode')->middleware('throttle:5,1')->name('otp.send');
    Route::post('/otp/verify', 'useCode')->middleware('throttle:10,1')->name('otp.verify');
    Route::post('/device/challenge', 'challenge')->middleware('throttle:20,1')->name('device.challenge');
    Route::post('/device/login', 'useDevice')->middleware('throttle:10,1')->name('device.login');

    Route::middleware('auth:api')->prefix('devices')->name('devices.')->group(function () {
        Route::get('/', 'devices')->name('index');
        Route::post('/challenge', 'deviceChallenge')->middleware('throttle:20,1')->name('challenge');
        Route::post('/', 'storeDevice')->middleware('throttle:6,1')->name('store');
        Route::delete('/{device}', 'destroyDevice')->whereNumber('device')->middleware('throttle:6,1')->name('destroy');
    });
});

// Password Reset Endpoints (no authentication required)
Route::post('/auth/password/email', [UserPasswordResetController::class, 'sendResetLinkEmail']);
Route::post('/auth/password/reset', [UserPasswordResetController::class, 'reset']);
Route::post('/auth/password/send-otp', [UserPasswordResetController::class, 'sendOtp'])->middleware('throttle:5,1');
Route::post('/auth/password/verify-otp', [UserPasswordResetController::class, 'verifyOtp']);

// Protected API routes using Access Token

Route::middleware(['auth:api'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/password/change', [UserPasswordResetController::class, 'changePassword'])->middleware('throttle:6,1');
    Route::post('/auth/device-token', [FirebaseDeviceTokenController::class, 'store'])
        ->name('device-token.store');
    Route::get('/user', [AuthController::class, 'user']);
});

// Refresh Token route
Route::post('/refresh-token', [AuthController::class, 'refresh'])->middleware('throttle:20,1');
