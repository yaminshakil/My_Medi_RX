<?php

use App\Http\Controllers\Api\V1\Appointment\AppointmentController;
use App\Http\Controllers\Eprescriptions\AppointmentSlotController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:api', 'profile.exists'])->group(function () {
    Route::get('appointments/avalabletimeline/{doctor_id}/{chamber_id?}', [AppointmentController::class, 'avalableTimeline'])->name('appointments.avalabletimeline');
    Route::get('appointments/slots', AppointmentSlotController::class)->name('appointments.slots');
    Route::apiResource('/appointments', AppointmentController::class);
});
