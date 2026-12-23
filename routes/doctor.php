<?php

use App\Http\Controllers\Admin\Doctors\DoctorEducationController;
use App\Http\Controllers\Admin\Doctors\DoctorExperienceController;
use App\Http\Controllers\Admin\Doctors\ManageDoctorController;
use App\Http\Controllers\Admin\MedicalSpecialty\MedicalSpecialtyController;
use App\Http\Controllers\Doctor\AttendanceController;
use App\Http\Controllers\Doctor\ClinicalNoteController;
use App\Http\Controllers\Doctor\DoctorReportController;
use App\Http\Controllers\Doctor\SignatureController;
use App\Http\Controllers\Doctor\VerificationController;
use App\Http\Controllers\Profile\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function () {
    Route::get('/doctor', function () {
        return redirect()->intended('/dashboard');
    });
});

Route::controller(VerificationController::class)->prefix('doctor/verification')->name('doctor.verification.')->middleware(['web', 'auth', 'verified', 'role.redirect:Doctor'])->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('documents', 'store')->middleware('throttle:20,1')->name('store');
    Route::get('documents/{document}', 'file')->whereNumber('document')->name('file');
    Route::delete('documents/{document}', 'destroy')->whereNumber('document')->name('destroy');
});

Route::prefix('admin/doctor')->middleware(['web', 'auth', 'role.redirect:Doctor'])->group(function () {
    Route::get('profile', [ProfileController::class, 'getDoctorProfile'])->name('doctor.profile');
    Route::post('profile/create', [ProfileController::class, 'createDoctorProfile'])->name('doctor.profile.create');
    Route::post('profile/update', [ProfileController::class, 'updateDoctorProfile'])->name('doctor.profile.update');
});

Route::prefix('admin/doctor')->middleware(['web', 'auth', 'profile.exists', 'role.redirect:Doctor'])->group(function () {
    Route::get('educations', [DoctorEducationController::class, 'index'])->name('doctor.educations.index');
    Route::post('educations', [DoctorEducationController::class, 'store'])->name('doctor.educations.store');
    Route::post('educations/{id}', [DoctorEducationController::class, 'update'])->name('doctor.educations.update');
    Route::delete('educations/{id}', [DoctorEducationController::class, 'destroy'])->name('doctor.educations.destroy');

    Route::get('experiences', [DoctorExperienceController::class, 'index'])->name('doctor.experiences.index');
    Route::post('experiences', [DoctorExperienceController::class, 'store'])->name('doctor.experiences.store');
    Route::post('experiences/{id}', [DoctorExperienceController::class, 'update'])->name('doctor.experiences.update');
    Route::delete('experiences/{id}', [DoctorExperienceController::class, 'destroy'])->name('doctor.experiences.destroy');
});

Route::prefix('admin')->middleware(['web', 'profile.exists', 'auth', 'role.redirect:Admin'])->group(function () {
    Route::post('/doctors/{doctor}/toggle-featured', [ManageDoctorController::class, 'toggleFeatured'])->name('doctors.toggleFeatured');
    Route::post('/doctors/{doctor}/toggle-active', [ManageDoctorController::class, 'toggleActive'])->name('doctors.toggleActive');

    Route::resource('doctors', ManageDoctorController::class)->only(['index', 'create', 'store', 'show', 'edit']);
    Route::post('doctors/update/{doctor}', [ManageDoctorController::class, 'update'])->name('doctors.update');
});

Route::prefix('admin')->middleware(['web', 'profile.exists', 'auth', 'role.redirect:Admin,Doctor'])->group(function () {
    Route::resource('doctors', ManageDoctorController::class)->only(['destroy']);

    Route::resource('medical-specialties', MedicalSpecialtyController::class)->except(['show']);
});

Route::prefix('doctor')->name('doctor.')->middleware(['web', 'auth', 'verified', 'role.redirect:Doctor'])->group(function () {
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('attendance', [AttendanceController::class, 'store'])->middleware('throttle:10,1')->name('attendance.store');
    Route::put('attendance', [AttendanceController::class, 'update'])->middleware('throttle:10,1')->name('attendance.update');

    Route::get('reports', [DoctorReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{format}', [DoctorReportController::class, 'export'])->whereIn('format', ['csv', 'pdf'])->name('reports.export');

    Route::post('signature', [SignatureController::class, 'store'])->name('signature.store');
    Route::delete('signature', [SignatureController::class, 'destroy'])->name('signature.destroy');

    Route::post('patients/{patient}/notes', [ClinicalNoteController::class, 'store'])->whereNumber('patient')->name('notes.store');
    Route::put('notes/{note}', [ClinicalNoteController::class, 'update'])->whereNumber('note')->name('notes.update');
    Route::delete('notes/{note}', [ClinicalNoteController::class, 'destroy'])->whereNumber('note')->name('notes.destroy');
});
