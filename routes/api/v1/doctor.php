<?php

use App\Http\Controllers\Admin\Patients\PatientAdherenceController;
use App\Http\Controllers\Api\Doctors\AttendanceController;
use App\Http\Controllers\Api\Doctors\ClinicalNoteController;
use App\Http\Controllers\Api\Doctors\DoctorController;
use App\Http\Controllers\Api\Doctors\DoctorEducationController;
use App\Http\Controllers\Api\Doctors\DoctorExperienceController;
use App\Http\Controllers\Api\Doctors\DoctorReportController;
use App\Http\Controllers\Api\Doctors\MedicalSpecialtyController;
use App\Http\Controllers\Api\Doctors\SignatureController;
use App\Http\Controllers\Api\V1\Review\ReviewController;
use App\Http\Controllers\Doctor\DoctorReportController as DoctorReportDownloadController;
use App\Http\Controllers\Doctor\NewPatientController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:api', 'profile.exists', 'role.redirect:Doctor'])->group(function () {
    Route::apiResource('/doctors/experience', DoctorExperienceController::class);
    Route::apiResource('/doctors/education', DoctorEducationController::class);
    Route::apiResource('/doctors', DoctorController::class)->except(['index', 'show']);
});

// Anyone signed in can look for a doctor; what they see depends on who they are
Route::middleware('auth:api')->group(function () {
    Route::get('/medical-specialties', [MedicalSpecialtyController::class, 'index']);
    Route::get('/doctors', [DoctorController::class, 'index'])->name('doctors.index');
});

Route::prefix('doctor')->name('doctor.')->middleware(['auth:api', 'role:Doctor,api'])->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [AttendanceController::class, 'store'])->middleware('throttle:10,1')->name('attendance.store');
    Route::put('/attendance', [AttendanceController::class, 'update'])->middleware('throttle:10,1')->name('attendance.update');

    Route::get('/signature', [SignatureController::class, 'show'])->name('signature.show');
    Route::post('/signature', [SignatureController::class, 'store'])->name('signature.store');
    Route::delete('/signature', [SignatureController::class, 'destroy'])->name('signature.destroy');

    Route::get('/patients/{patient}/notes', [ClinicalNoteController::class, 'index'])->whereNumber('patient')->name('notes.index');
    Route::post('/patients/{patient}/notes', [ClinicalNoteController::class, 'store'])->whereNumber('patient')->name('notes.store');
    Route::put('/notes/{note}', [ClinicalNoteController::class, 'update'])->whereNumber('note')->name('notes.update');
    Route::delete('/notes/{note}', [ClinicalNoteController::class, 'destroy'])->whereNumber('note')->name('notes.destroy');

    Route::get('/reports', DoctorReportController::class)->name('reports.index');
    Route::get('/reports/{format}', [DoctorReportDownloadController::class, 'export'])->whereIn('format', ['csv', 'pdf'])->name('reports.export');

    Route::controller(PatientAdherenceController::class)->prefix('patients/{patient}/adherence')->whereNumber('patient')->name('adherence.')->group(function () {
        Route::get('/', 'summary')->name('summary');
        Route::get('/streaks', 'streaks')->name('streaks');
        Route::get('/month', 'month')->name('month');
        Route::get('/day', 'day')->name('day');
    });

    // Someone new at the desk, added while writing their first prescription
    Route::post('/new-patient', NewPatientController::class)->middleware('throttle:30,1')->name('new-patient');
});

Route::get('/doctors/{id}', [DoctorController::class, 'show'])->name('doctors.show');
Route::post('/doctor-ratings', [ReviewController::class, 'store'])->name('doctor.ratings.store');
