<?php

use App\Http\Controllers\Api\V1\MenstrualCycle\MenstrualCycleController;
use App\Http\Controllers\Api\V1\Patient\FamilyAccessController;
use App\Http\Controllers\Api\V1\Patient\ImmunizationController;
use App\Http\Controllers\Api\V1\Patient\MedicationAdherenceController;
use App\Http\Controllers\Api\V1\Patient\MedicationController;
use App\Http\Controllers\Api\V1\Patient\MedicationLogController;
use App\Http\Controllers\Api\V1\Patient\MedicationRefillController;
use App\Http\Controllers\Api\V1\Patient\MedicationReportController;
use App\Http\Controllers\Api\V1\Patient\MedicationScanController;
use App\Http\Controllers\Api\V1\Patient\MedicationScheduleController;
use App\Http\Controllers\Api\V1\Patient\PatientBackupController;
use App\Http\Controllers\Api\V1\Patient\PatientController;
use App\Http\Controllers\Api\V1\Patient\PatientDashboardController;
use App\Http\Controllers\Api\V1\Patient\PharmacyDirectoryController;
use App\Http\Controllers\Api\V1\Patient\PrescriptionPharmacyController;
use App\Http\Controllers\Api\V1\Patient\VaccinationController;
use App\Http\Controllers\Api\V1\Patient\VaccinationScheduleController;
use App\Http\Controllers\Api\V1\Patient\VitalTrendsController;
use App\Http\Controllers\Api\V1\PediatricDoseController;
use App\Http\Controllers\Api\V1\Pregnancy\PregnancyProfileController;
use App\Http\Controllers\Api\V1\Pregnancy\PregnancyStatusController;
use App\Http\Controllers\Api\V1\Pregnancy\PregnancySymptomLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:api', 'profile.exists'])->group(function () {
    // Listing or deleting patient records is for clinic staff only; show and update
    // also let a patient reach their own record (checked in the controller).
    Route::apiResource('/patients', PatientController::class)->except(['update'])
        ->middlewareFor(['index', 'destroy'], 'role:Admin|Doctor|Assistant,api');
    // 2. Add an explicit POST route for updating the patient
    Route::post('/patients/{patient}', [PatientController::class, 'update']);
    Route::get('/patient/dashboard/overview', [PatientDashboardController::class, 'index']);
});

Route::prefix('/patient')
    ->middleware(['auth:api', 'profile.exists'])
    ->group(function () {
        Route::get('/pharmacies', [PharmacyDirectoryController::class, 'index'])
            ->name('pharmacies.index');
        Route::get('/dashboard', [
            PatientDashboardController::class, 'index',
        ]);
        Route::post('/prescriptions/{prescription}/pharmacy', [
            PrescriptionPharmacyController::class,
            'store',
        ])->name('prescriptions.pharmacy.store');
        Route::delete('/prescriptions/{prescription}/pharmacy', [PrescriptionPharmacyController::class, 'destroy'])
            ->name('prescriptions.pharmacy.destroy');
        Route::get('/prescriptions/{prescription}/pharmacy', [PrescriptionPharmacyController::class, 'show'])
            ->name('prescriptions.pharmacy.show');

        Route::get(
            '/dashboard/heatmap',
            [PatientDashboardController::class, 'heatmap']
        );

        Route::get('/dashboard/day-details', [
            PatientDashboardController::class,
            'dayDetails',
        ]);

        // Dashboard and medication CRUD
        Route::get('/medications/dashboard', [
            MedicationController::class, 'dashboard',
        ]);

        // Medication schedules
        Route::get('/medications/{medication}/schedules', [
            MedicationScheduleController::class, 'index',
        ]);
        Route::post('/medications/{medication}/schedules', [
            MedicationScheduleController::class, 'store',
        ]);
        Route::put('/medication-schedules/{schedule}', [
            MedicationScheduleController::class, 'update',
        ]);
        Route::delete('/medication-schedules/{schedule}', [
            MedicationScheduleController::class, 'destroy',
        ]);

        // Dose tracking
        Route::get('/medication-logs', [
            MedicationLogController::class, 'index',
        ]);
        Route::post('/medication-logs/{log}/taken', [
            MedicationLogController::class, 'taken',
        ]);
        Route::post('/medication-logs/{log}/skip', [
            MedicationLogController::class, 'skip',
        ]);
        Route::post('/medication-logs/{log}/snooze', [
            MedicationLogController::class, 'snooze',
        ]);

        // Adherence analytics
        Route::get('/medications/adherence', [
            MedicationAdherenceController::class, 'summary',
        ]);
        Route::get('/medications/adherence/calendar', [
            MedicationAdherenceController::class, 'calendar',
        ]);
        Route::get('/medications/adherence/streaks', [
            MedicationAdherenceController::class, 'streaks',
        ]);

        // Prescription scanning
        Route::post('/medications/scan/qr', [
            MedicationScanController::class, 'qr',
        ]);
        Route::post('/medications/scan/ocr', [
            MedicationScanController::class, 'ocr',
        ])->middleware('throttle:10,1');

        // Inventory
        Route::get('/medications/refills', [
            MedicationRefillController::class, 'index',
        ]);
        Route::post('/medications/{medication}/refill', [
            MedicationRefillController::class, 'store',
        ]);

        // Vaccinations
        Route::get('/vaccines', [
            VaccinationController::class, 'vaccines',
        ]);

        Route::get('/vaccinations', [
            VaccinationController::class, 'index',
        ]);
        Route::post('/vaccinations', [
            VaccinationController::class, 'store',
        ]);
        Route::get('/vaccinations/{record}', [
            VaccinationController::class, 'show',
        ]);
        Route::put('/vaccinations/{record}', [
            VaccinationController::class, 'update',
        ]);
        Route::delete('/vaccinations/{record}', [
            VaccinationController::class, 'destroy',
        ]);

        // Everyone may read the timetable; only staff may change it.
        Route::apiResource('vaccination-schedules', VaccinationScheduleController::class)
            ->middlewareFor(['store', 'update', 'destroy'], 'admin.api');

        // Vaccination plans for the patient and their children
        Route::controller(ImmunizationController::class)->prefix('immunizations')->group(function () {
            Route::get('/', 'index');
            Route::post('/plan', 'plan');
            Route::post('/optional', 'planOptional');
            Route::post('/children', 'storeChild');
            Route::delete('/children/{child}', 'destroyChild')->whereNumber('child');
            Route::post('/{record}/complete', 'complete')->whereNumber('record');
            Route::post('/{record}/reopen', 'reopen')->whereNumber('record');
            Route::post('/{record}/dismiss', 'dismiss')->whereNumber('record');
        });

        // Encrypted backups, restored on any device the patient signs in on
        Route::controller(PatientBackupController::class)->prefix('backups')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->middleware('throttle:10,1');
            Route::post('/{backup}/restore', 'restore')->whereNumber('backup');
            Route::get('/{backup}/download', 'download')->whereNumber('backup');
            Route::delete('/{backup}', 'destroy')->whereNumber('backup');
        });

        // A read-only view of the medicines, shared with family or a caregiver
        Route::controller(FamilyAccessController::class)->prefix('family')->name('patient.family.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:5,1')->name('store');
            Route::get('/{caregiver}', 'show')->whereNumber('caregiver')->name('show');
            Route::post('/{caregiver}/accept', 'accept')->whereNumber('caregiver')->name('accept');
            Route::delete('/{caregiver}', 'destroy')->whereNumber('caregiver')->name('destroy');
        });

        // Reports
        Route::get('/medications/reports', [
            MedicationReportController::class, 'index',
        ]);
        Route::get('/medications/reports/pdf', [
            MedicationReportController::class, 'pdf',
        ]);

        // Vital Trands
        Route::get('dashboard/{id}/vitals-trends', [VitalTrendsController::class, 'getVitalsTrends']);

        Route::apiResource('medications', MedicationController::class);
    });

Route::prefix('pediatric-dose')
    ->middleware('auth:api')
    ->group(function () {
        Route::get(
            '/medicines',
            [PediatricDoseController::class, 'medicines']
        );

        Route::post(
            '/calculate',
            [PediatricDoseController::class, 'calculate']
        );

        Route::get('/recent', [PediatricDoseController::class, 'recent']);
    });

Route::middleware('auth:api')
    ->prefix('pregnancy')
    ->group(function () {
        Route::get('/profile', [PregnancyProfileController::class, 'show']);
        Route::post('/profile', [PregnancyProfileController::class, 'store']);
        Route::post('/profile/deactivate', [PregnancyProfileController::class, 'deactivate']);

        Route::get('/status', PregnancyStatusController::class);
        Route::get('/symptoms', [PregnancySymptomLogController::class, 'index']);
        Route::post('/symptoms', [PregnancySymptomLogController::class, 'store']);
        Route::delete('/symptoms/{uuid}', [PregnancySymptomLogController::class, 'destroy']);
    });

Route::middleware('auth:api')
    ->group(function () {
        Route::prefix('menstrual-cycle')
            ->name('api.v1.menstrual-cycle.')
            ->controller(MenstrualCycleController::class)
            ->group(function () {
                Route::get('/status', 'status')->name('status');
                Route::post('/log', [MenstrualCycleController::class, 'log'])->name('log');
            });
    });
