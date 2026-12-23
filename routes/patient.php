<?php

use App\Http\Controllers\Admin\MenstrualCycle\MenstrualCycleLogController;
use App\Http\Controllers\Admin\MenstrualCycle\MenstrualCycleProfileController;
use App\Http\Controllers\Admin\Patients\PatientAdherenceController;
use App\Http\Controllers\Admin\Patients\PatientController;
use App\Http\Controllers\Admin\Patients\PatientProfileController;
use App\Http\Controllers\Admin\Patients\PatientReportController;
use App\Http\Controllers\Admin\Vaccination\VaccinationController;
use App\Http\Controllers\Admin\Vaccination\VaccinationScheduleController;
use App\Http\Controllers\Api\V1\AiAssistant\AiAssistantController;
use App\Http\Controllers\Api\V1\Medical\NearestMedicalFacilityController;
use App\Http\Controllers\Api\V1\Patient\ImmunizationController;
use App\Http\Controllers\Api\V1\Patient\MedicationAdherenceController;
use App\Http\Controllers\Api\V1\Patient\MedicationController;
use App\Http\Controllers\Api\V1\Patient\MedicationLogController;
use App\Http\Controllers\Api\V1\Patient\MedicationRefillController;
use App\Http\Controllers\Api\V1\Patient\MedicationReportController;
use App\Http\Controllers\Api\V1\Patient\MedicationScanController;
use App\Http\Controllers\Api\V1\Patient\MedicationScheduleController;
use App\Http\Controllers\Api\V1\Patient\PatientBackupController;
use App\Http\Controllers\Api\V1\Patient\PatientDashboardController;
use App\Http\Controllers\Doctor\ClinicalSummaryController;
use App\Http\Controllers\Patient\DoseResponseController;
use App\Http\Controllers\Patient\FamilyAccessController;
use App\Http\Controllers\Patient\PatientActivationController;
use App\Http\Controllers\Patient\PatientCareController;
use App\Http\Controllers\Patient\RecordsLockController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Modules\BloodBank\Http\Controllers\PatientBloodBankController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('/pateint', function () {
        return redirect()->intended('/dashboard');
    });
});
Route::prefix('admin')->middleware(['web', 'auth'])->group(function () {
    Route::get('/pateint/profile', [ProfileController::class, 'getPatientProfile'])->name('patients.profile.create');
    Route::post('/pateint/profile/create', [PatientProfileController::class, 'store'])->name('patients.profile.store');
    Route::get('/pateint/profile/{id}/edit', [PatientProfileController::class, 'edit'])->name('patients.profile.edit');
    Route::post('/pateint/profile/{id}/update', [PatientProfileController::class, 'update'])->name('patients.profile.update');
    Route::delete('/pateint/profile/{id}/delete', [PatientProfileController::class, 'destroy'])->name('patients.profile.destroy');
});

Route::prefix('admin')->middleware(['web', 'auth', 'profile.exists', 'role.redirect:Admin,Assistant'])->group(function () {
    Route::resource('patients', PatientController::class)->only(['create', 'store']);
});

Route::prefix('admin')->middleware(['web', 'auth', 'profile.exists', 'role.redirect:Admin,Doctor,Assistant'])->group(function () {
    Route::resource('patients', PatientController::class)->except(['create', 'store']);
    Route::controller(PatientAdherenceController::class)->prefix('patients/{patient}/adherence')->whereNumber('patient')->name('patients.adherence.')->group(function () {
        Route::get('/', 'summary')->name('summary');
        Route::get('/streaks', 'streaks')->name('streaks');
        Route::get('/month', 'month')->name('month');
        Route::get('/day', 'day')->name('day');
    });
    Route::get('patients/{patient:id}/clinical-summary', ClinicalSummaryController::class)->whereNumber('patient')->name('patients.clinical-summary');
    Route::get('patients/{patient}/reports', [PatientReportController::class, 'index'])->whereNumber('patient')->name('patients.reports.index');
    Route::post('patients/{patient}/reports', [PatientReportController::class, 'store'])->whereNumber('patient')->name('patients.reports.store');
    Route::get('patient-reports/{document}', [PatientReportController::class, 'show'])->whereNumber('document')->name('patients.reports.show');
});

Route::prefix('admin/menstrual-cycle')
    ->name('admin.menstrual-cycle.')
    ->middleware(['auth', 'role.redirect:Admin,Doctor'])
    ->group(function () {
        Route::get('/profiles', [
            MenstrualCycleProfileController::class,
            'index',
        ])->name('profiles.index');

        Route::get('/profiles/{profile}/edit', [
            MenstrualCycleProfileController::class,
            'edit',
        ])->name('profiles.edit');

        Route::put('/profiles/{profile}', [
            MenstrualCycleProfileController::class,
            'update',
        ])->name('profiles.update');

        Route::delete('/profiles/{profile}', [
            MenstrualCycleProfileController::class,
            'destroy',
        ])->name('profiles.destroy');

        Route::get('/logs', [
            MenstrualCycleLogController::class,
            'index',
        ])->name('logs.index');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/admin/pediatric-dose', function () {
        return Inertia::render('Admin/PediatricDose/Index');
    })->name('pediatric-dose.index');
});

Route::middleware(['auth'])->prefix('admin/vaccinations')->name('admin.vaccinations.')->group(function () {
    // Patient vaccination records
    Route::get('/', [VaccinationController::class, 'index'])
        ->name('index');

    Route::get('/create', [VaccinationController::class, 'create'])
        ->name('create');

    Route::post('/', [VaccinationController::class, 'store'])
        ->name('store');

    Route::get('/{record}/edit', [VaccinationController::class, 'edit'])
        ->name('edit');

    Route::put('/{record}', [VaccinationController::class, 'update'])
        ->name('update');

    Route::delete('/{record}', [VaccinationController::class, 'destroy'])
        ->name('destroy');
});

// The timetable every patient's plan is made from: staff only.
Route::middleware(['auth', 'role.redirect:Admin'])
    ->prefix('vaccination-schedules')
    ->name('vaccination-schedules.')
    ->group(function () {
        Route::get('/', [VaccinationScheduleController::class, 'index'])
            ->name('index');

        Route::get('/create', [VaccinationScheduleController::class, 'create'])
            ->name('create');

        Route::post('/', [VaccinationScheduleController::class, 'store'])
            ->name('store');

        Route::get('/{schedule}/edit', [VaccinationScheduleController::class, 'edit'])
            ->name('edit');

        Route::put('/{schedule}', [VaccinationScheduleController::class, 'update'])
            ->name('update');

        Route::delete('/{schedule}', [VaccinationScheduleController::class, 'destroy'])
            ->name('destroy');
    });

Route::middleware(['auth', 'role.redirect:Patient'])
    ->prefix('patient/blood-bank')
    ->name('patient.blood-bank.')
    ->group(function () {
        Route::get('/', [PatientBloodBankController::class, 'index'])->name('index');
        Route::post('/emergency', [PatientBloodBankController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('emergency.store');
        Route::post('/donor-profile', [PatientBloodBankController::class, 'registerDonor'])->name('donor-profile.store');
        Route::patch('/donor-profile', [PatientBloodBankController::class, 'updateDonorProfile'])->name('donor-profile.update');
        Route::patch('/donor-profile/availability', [PatientBloodBankController::class, 'updateDonorAvailability'])
            ->name('donor-profile.availability');
        Route::patch('/emergency/{emergencyRequest}/cancel', [PatientBloodBankController::class, 'cancel'])
            ->name('emergency.cancel');
    });

// The patient's own health pages. The data routes answer the same way as the phone app's API.
Route::middleware(['auth', 'verified', 'role.redirect:Patient'])
    ->prefix('patient')
    ->name('patient.care.')
    ->group(function () {
        Route::controller(PatientCareController::class)->group(function () {
            Route::get('/medicines', 'medicines')->name('medicines');
            Route::get('/vaccinations', 'vaccinations')->name('vaccinations');
            Route::get('/assistant', 'assistant')->name('assistant');
            Route::get('/nearby', 'nearby')->name('nearby');
            Route::get('/records', 'records')->name('records');
        });

        Route::controller(FamilyAccessController::class)->prefix('family')->group(function () {
            Route::get('/', 'index')->name('family');
            Route::post('/', 'store')->middleware('throttle:5,1')->name('family.store');
            Route::get('/{caregiver}', 'show')->whereNumber('caregiver')->name('family.show');
            Route::post('/{caregiver}/accept', 'accept')->whereNumber('caregiver')->name('family.accept');
            Route::delete('/{caregiver}', 'destroy')->whereNumber('caregiver')->name('family.destroy');
        });

        Route::prefix('data')->name('data.')->group(function () {
            Route::get('/medicines', [MedicationController::class, 'dashboard'])->name('medicines.dashboard');
            Route::get('/medicines/all', [MedicationController::class, 'index'])->name('medicines.index');
            Route::post('/medicines', [MedicationController::class, 'store'])->name('medicines.store');
            Route::put('/medicines/{medication}', [MedicationController::class, 'update'])->name('medicines.update');
            Route::delete('/medicines/{medication}', [MedicationController::class, 'destroy'])->name('medicines.destroy');
            Route::post('/medicines/{medication}/refill', [MedicationRefillController::class, 'store'])->name('medicines.refill');
            Route::post('/medicines/{medication}/times', [MedicationScheduleController::class, 'store'])->name('times.store');
            Route::delete('/times/{schedule}', [MedicationScheduleController::class, 'destroy'])->name('times.destroy');
            Route::post('/doses/{log}/taken', [MedicationLogController::class, 'taken'])->name('doses.taken');
            Route::post('/doses/{log}/skip', [MedicationLogController::class, 'skip'])->name('doses.skip');
            Route::post('/doses/{log}/snooze', [MedicationLogController::class, 'snooze'])->name('doses.snooze');
            Route::post('/scan/qr', [MedicationScanController::class, 'qr'])->name('scan.qr');
            Route::post('/scan/photo', [MedicationScanController::class, 'ocr'])->middleware('throttle:10,1')->name('scan.photo');

            Route::get('/adherence', [MedicationAdherenceController::class, 'summary'])->name('adherence.summary');
            Route::get('/adherence/streaks', [MedicationAdherenceController::class, 'streaks'])->name('adherence.streaks');
            Route::get('/adherence/month', [PatientDashboardController::class, 'heatmap'])->name('adherence.month');
            Route::get('/adherence/day', [PatientDashboardController::class, 'dayDetails'])->name('adherence.day');

            Route::controller(ImmunizationController::class)->prefix('immunizations')->name('immunizations.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/plan', 'plan')->name('plan');
                Route::post('/optional', 'planOptional')->name('optional');
                Route::post('/children', 'storeChild')->name('children.store');
                Route::delete('/children/{child}', 'destroyChild')->whereNumber('child')->name('children.destroy');
                Route::post('/{record}/complete', 'complete')->whereNumber('record')->name('complete');
                Route::post('/{record}/reopen', 'reopen')->whereNumber('record')->name('reopen');
                Route::post('/{record}/dismiss', 'dismiss')->whereNumber('record')->name('dismiss');
            });

            Route::controller(AiAssistantController::class)->prefix('assistant')->name('assistant.')->group(function () {
                Route::get('/', 'sessions')->name('index');
                Route::post('/', 'chat')->middleware('throttle:15,1')->name('chat');
                Route::get('/{sessionId}', 'history')->whereUuid('sessionId')->name('history');
                Route::delete('/{sessionId}', 'destroy')->whereUuid('sessionId')->name('destroy');
            });

            Route::get('/nearby', [NearestMedicalFacilityController::class, 'index'])->name('nearby');
            Route::get('/report', [MedicationReportController::class, 'pdf'])->name('report');

            Route::controller(PatientBackupController::class)->prefix('backups')->name('backups.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
                Route::post('/{backup}/restore', 'restore')->whereNumber('backup')->name('restore');
                Route::get('/{backup}/download', 'download')->whereNumber('backup')->name('download');
                Route::delete('/{backup}', 'destroy')->whereNumber('backup')->name('destroy');
            });
        });
    });

// The private link a doctor gives to a patient registered during a visit.
Route::middleware(['signed', 'throttle:20,1'])->controller(PatientActivationController::class)->group(function () {
    Route::get('/patient-account/{patient:uuid}', 'show')->name('patient-account.show');
    Route::post('/patient-account/{patient:uuid}', 'store')->name('patient-account.store');
});

// Fingerprint, face or password lock on health records.
Route::middleware(['auth', 'verified', 'role.redirect:Patient'])
    ->prefix('patient/security')
    ->name('patient.security.')
    ->controller(RecordsLockController::class)
    ->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('throttle:6,1')->name('update');
        Route::get('/unlock', 'unlockPage')->name('unlock');
        Route::post('/unlock', 'unlockWithPassword')->middleware('throttle:6,1')->name('unlock.password');
        Route::post('/unlock/device', 'unlockWithDevice')->middleware('throttle:10,1')->name('unlock.device');
        Route::post('/lock', 'lockNow')->name('lock');
        Route::post('/challenge', 'challenge')->middleware('throttle:20,1')->name('challenge');
        Route::post('/devices', 'storeDevice')->middleware('throttle:6,1')->name('devices.store');
        Route::delete('/devices/{passkey}', 'destroyDevice')->whereNumber('passkey')->middleware('throttle:6,1')->name('devices.destroy');
    });

Route::middleware('auth')->controller(PushSubscriptionController::class)->group(function () {
    Route::post('/push-subscriptions', 'store')->middleware('throttle:20,1')->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', 'destroy')->name('push-subscriptions.destroy');
});

// Taken and Snooze buttons on lock-screen alerts.
Route::post('/medication-doses/{log}/{action}', DoseResponseController::class)
    ->whereNumber('log')
    ->whereIn('action', ['taken', 'snooze'])
    ->middleware(['signed:relative', 'throttle:30,1'])
    ->name('medication-doses.respond');
