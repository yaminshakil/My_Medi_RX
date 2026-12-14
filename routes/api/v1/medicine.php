<?php

use App\Http\Controllers\Api\Medicines\ManufacturerController;
use App\Http\Controllers\Api\Medicines\MedicineController;
use App\Http\Controllers\Api\Medicines\MedicineDoseController;
use App\Http\Controllers\Api\Medicines\MedicineDurationController;
use Illuminate\Support\Facades\Route;

/*
 * The medicine catalog is shared data: any signed-in user may read it, but only
 * the roles that manage it on the web (Admin, Doctor, Assistant) may change it.
 */
$catalogManagers = 'role:Admin|Doctor|Assistant,api';

Route::middleware(['auth:api', 'profile.exists'])->group(function () use ($catalogManagers) {
    Route::apiResource('/manufacturers', ManufacturerController::class)
        ->middlewareFor(['store', 'update', 'destroy'], $catalogManagers);
    Route::apiResource('/medicines', MedicineController::class)
        ->middlewareFor(['store', 'update', 'destroy'], $catalogManagers);
    Route::apiResource('/medicines-doses', MedicineDoseController::class)
        ->middlewareFor(['store', 'update', 'destroy'], $catalogManagers);
    Route::apiResource('/medicine-durations', MedicineDurationController::class)
        ->middlewareFor(['store', 'update', 'destroy'], $catalogManagers);
});
