<?php

use App\Http\Controllers\Admin\Hospitals\DepartmentController;
use App\Http\Controllers\Admin\Hospitals\DischargeSummaryController;
use App\Http\Controllers\Admin\Hospitals\DoctorAttendanceController;
use App\Http\Controllers\Admin\Hospitals\DoctorRosterController;
use App\Http\Controllers\Admin\Hospitals\DoctorRosterLookupController;
use App\Http\Controllers\Admin\Hospitals\HospitalAppointmentController;
use App\Http\Controllers\Admin\Hospitals\HospitalController;
use App\Http\Controllers\Admin\Hospitals\HospitalDoctorController;
use App\Http\Controllers\Admin\Hospitals\HospitalExportController;
use App\Http\Controllers\Admin\Hospitals\HospitalPrescriptionController;
use App\Http\Controllers\Admin\Hospitals\HospitalReportController;
use App\Http\Controllers\Admin\Hospitals\HospitalStaffController;
use App\Http\Controllers\Admin\Hospitals\HospitalVerificationController;
use App\Http\Controllers\Admin\Hospitals\OpdQueueController;
use App\Http\Controllers\Admin\Hospitals\PatientDocumentController;
use App\Http\Controllers\Admin\Hospitals\PatientMedicalHistoryController;
use App\Http\Controllers\Admin\Hospitals\PatientRecordController;
use App\Http\Controllers\Frontend\Diagnostic\DiagnosticController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function () {
    Route::get('/diagnostics', [DiagnosticController::class, 'index'])->name('diagnostics.index');
});
Route::prefix('admin')->middleware(['auth', 'verified', 'role.redirect:Admin,Hospital'])->group(function () {
    /* Hospital CRUD */
    Route::get('/hospitals', [HospitalController::class, 'index'])->name('hospital.index');
    Route::get('/hospitals/create', [HospitalController::class, 'create'])->name('hospital.create');
    Route::post('/hospitals/create', [HospitalController::class, 'store']);
    Route::get('/hospitals/{id}/edit', [HospitalController::class, 'edit'])->name('hospital.edit');
    Route::post('/hospitals/{id}', [HospitalController::class, 'update'])->name('hospital.update');
    Route::delete('/hospitals/{id}/delete', [HospitalController::class, 'destroy'])->name('hospital.delete');
});

Route::middleware(['auth', 'verified', 'role_or_permission:Admin|Hospital|staff.facilities.verify'])->prefix('admin')->controller(HospitalVerificationController::class)->name('hospital.verification')->group(function () {
    Route::get('hospitals/{uuid}/verification', 'show');
    Route::post('hospitals/{uuid}/verification/documents', 'uploadDocument')->name('.documents.store');
    Route::get('hospital-verification-documents/{document}/file', 'file')->name('.documents.file');
    Route::delete('hospital-verification-documents/{document}', 'destroyDocument')->name('.documents.destroy');

    // Only an administrator, or staff given this task, decides.
    Route::middleware('role_or_permission:Admin|staff.facilities.verify')->group(function () {
        Route::post('hospital-verification-documents/{document}/approve', 'approveDocument')->name('.documents.approve');
        Route::post('hospital-verification-documents/{document}/reject', 'rejectDocument')->name('.documents.reject');
        Route::post('hospitals/{uuid}/verification/approve', 'approveHospital')->name('.approve');
        Route::post('hospitals/{uuid}/verification/reject', 'rejectHospital')->name('.reject');
        Route::post('hospitals/{uuid}/verification/suspend', 'suspendHospital')->name('.suspend');
    });
});

Route::middleware(['auth', 'role:Admin|Hospital', 'hospital.approved'])->prefix('admin')->group(function () {
    Route::resource('departments', DepartmentController::class)
        ->parameters(['departments' => 'department'])
        ->names('department');

    Route::post('departments/{department}/doctors', [DepartmentController::class, 'assignDoctor'])
        ->name('department.doctors.store');
    Route::put('departments/{department}/doctors/{user}', [DepartmentController::class, 'updateDoctor'])
        ->name('department.doctors.update');
    Route::delete('departments/{department}/doctors/{user}', [DepartmentController::class, 'removeDoctor'])
        ->name('department.doctors.destroy');
});

Route::middleware(['auth', 'role:Admin|Hospital', 'hospital.approved'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/doctor-roster', [DoctorRosterController::class, 'index'])
        ->name('doctor-roster.index');

    Route::get('/doctor-attendance', [DoctorAttendanceController::class, 'index'])->name('doctor-attendance.index');
    Route::put('/doctor-attendance', [DoctorAttendanceController::class, 'update'])->name('doctor-attendance.update');

    Route::post('/doctor-shifts', [DoctorRosterController::class, 'storeShift'])->name('doctor-shifts.store');
    Route::put('/doctor-shifts/{shift}', [DoctorRosterController::class, 'updateShift'])->name('doctor-shifts.update');
    Route::delete('/doctor-shifts/{shift}', [DoctorRosterController::class, 'deleteShift'])->name('doctor-shifts.destroy');

    Route::post('/doctor-availabilities', [DoctorRosterController::class, 'storeAvailability'])->name('doctor-availabilities.store');
    Route::put('/doctor-availabilities/{availability}', [DoctorRosterController::class, 'updateAvailability'])->name('doctor-availabilities.update');
    Route::delete('/doctor-availabilities/{availability}', [DoctorRosterController::class, 'deleteAvailability'])->name('doctor-availabilities.destroy');

    Route::post('/doctor-rosters', [DoctorRosterController::class, 'storeRoster'])->name('doctor-rosters.store');
    Route::put('/doctor-rosters/{roster}', [DoctorRosterController::class, 'updateRoster'])->name('doctor-rosters.update');
    Route::delete('/doctor-rosters/{roster}', [DoctorRosterController::class, 'deleteRoster'])->name('doctor-rosters.destroy');

    Route::post('/doctor-leaves', [DoctorRosterController::class, 'storeLeave'])->name('doctor-leaves.store');
    Route::patch('/doctor-leaves/{leave}/approve', [DoctorRosterController::class, 'approveLeave'])->name('doctor-leaves.approve');
    Route::patch('/doctor-leaves/{leave}/reject', [DoctorRosterController::class, 'rejectLeave'])->name('doctor-leaves.reject');
});

Route::middleware(['auth', 'verified', 'role:Admin|Hospital', 'hospital.approved'])->prefix('admin')->name('hospital.reports.')->group(function () {
    Route::get('/hospital-reports', [HospitalReportController::class, 'index'])->name('index');
    Route::get('/hospital-reports/export/{format}', [HospitalReportController::class, 'export'])
        ->whereIn('format', ['csv', 'pdf'])
        ->name('export');
});

Route::middleware(['auth', 'verified', 'role:Admin|Hospital|Receptionist|Nurse', 'hospital.approved'])->prefix('admin/opd-queue')->name('hospital.queue.')->group(function () {
    Route::get('/', [OpdQueueController::class, 'index'])->name('index');
    Route::get('/display', [OpdQueueController::class, 'display'])->name('display');
    Route::get('/patients', [OpdQueueController::class, 'patients'])->name('patients');
    Route::post('/check-in', [OpdQueueController::class, 'checkIn'])->name('check-in');
    Route::post('/walk-in', [OpdQueueController::class, 'walkIn'])->name('walk-in');
    Route::post('/doctors/{doctor}/call-next', [OpdQueueController::class, 'callNext'])
        ->whereNumber('doctor')
        ->name('call-next');
    Route::patch('/tokens/{token}/{action}', [OpdQueueController::class, 'update'])
        ->whereIn('action', ['call', 'start', 'complete', 'skip', 'requeue', 'cancel'])
        ->name('tokens.update');
});

Route::middleware(['auth', 'verified', 'role:Admin|Hospital|Nurse', 'hospital.approved'])->prefix('admin/patient-records')->name('hospital.records.')->group(function () {
    Route::get('/', [PatientRecordController::class, 'index'])->name('index');

    Route::get('/documents/{document}/file', [PatientDocumentController::class, 'file'])->name('documents.file');
    Route::delete('/documents/{document}', [PatientDocumentController::class, 'destroy'])->middleware('role:Admin|Hospital')->name('documents.destroy');

    Route::put('/medical-history/{entry}', [PatientMedicalHistoryController::class, 'update'])->name('history.update');
    Route::delete('/medical-history/{entry}', [PatientMedicalHistoryController::class, 'destroy'])->middleware('role:Admin|Hospital')->name('history.destroy');

    Route::get('/discharge-summaries/{summary}/edit', [DischargeSummaryController::class, 'edit'])->middleware('role:Admin|Hospital')->name('summaries.edit');
    Route::put('/discharge-summaries/{summary}', [DischargeSummaryController::class, 'update'])->middleware('role:Admin|Hospital')->name('summaries.update');
    Route::delete('/discharge-summaries/{summary}', [DischargeSummaryController::class, 'destroy'])->middleware('role:Admin|Hospital')->name('summaries.destroy');
    Route::get('/discharge-summaries/{summary}/pdf', [DischargeSummaryController::class, 'pdf'])->name('summaries.pdf');

    Route::get('/{patient}', [PatientRecordController::class, 'show'])->whereUuid('patient')->name('show');
    Route::post('/{patient}/documents', [PatientDocumentController::class, 'store'])->whereUuid('patient')->name('documents.store');
    Route::post('/{patient}/medical-history', [PatientMedicalHistoryController::class, 'store'])->whereUuid('patient')->name('history.store');
    Route::get('/{patient}/discharge-summaries/create', [DischargeSummaryController::class, 'create'])->whereUuid('patient')->middleware('role:Admin|Hospital')->name('summaries.create');
    Route::post('/{patient}/discharge-summaries', [DischargeSummaryController::class, 'store'])->whereUuid('patient')->middleware('role:Admin|Hospital')->name('summaries.store');
    Route::get('/{patient}/prescriptions/{prescription:uuid}', [PatientRecordController::class, 'prescription'])->whereUuid('patient')->name('prescriptions.show');
});

Route::prefix('admin/api')->middleware(['auth', 'role:Admin|Hospital', 'hospital.approved'])->group(function () {
    Route::get(
        '/hospitals/{hospital:id}/departments',
        [DoctorRosterLookupController::class, 'departments']
    );

    Route::get(
        '/departments/{department}/doctors',
        [DoctorRosterLookupController::class, 'doctors']
    );
});

Route::middleware(['auth', 'verified', 'role:Admin|Hospital', 'hospital.approved'])->prefix('admin')->name('hospital.')->group(function () {
    Route::controller(HospitalDoctorController::class)->prefix('hospital-doctors')->name('doctors.')->whereNumber('doctor')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/lookup', 'lookup')->middleware('throttle:30,1')->name('lookup');
        Route::post('/', 'store')->name('store');
        Route::put('/{doctor}', 'update')->name('update');
        Route::delete('/{doctor}', 'destroy')->name('destroy');
        Route::post('/{doctor}/invite', 'invite')->middleware('throttle:5,1')->name('invite');
    });

    Route::controller(HospitalStaffController::class)->prefix('hospital-team')->name('staff.')->whereNumber('member')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::put('/{member}', 'update')->name('update');
        Route::delete('/{member}', 'destroy')->name('destroy');
        Route::post('/{member}/invite', 'invite')->middleware('throttle:5,1')->name('invite');
    });

    Route::get('/hospital-prescriptions', HospitalPrescriptionController::class)->name('prescriptions.index');
});

Route::middleware(['auth', 'verified', 'role:Admin|Hospital|Receptionist', 'hospital.approved'])->prefix('admin')->name('hospital.')->group(function () {
    Route::controller(HospitalAppointmentController::class)->prefix('hospital-appointments')->name('appointments.')->whereNumber('appointment')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/slots', 'slots')->name('slots');
        Route::get('/patients', 'patients')->name('patients');
        Route::post('/patients', 'register')->middleware('throttle:30,1')->name('patients.store');
        Route::post('/', 'store')->name('store');
        Route::put('/{appointment}', 'update')->name('update');
        Route::patch('/{appointment}/status', 'status')->name('status');
    });
});

Route::middleware(['auth', 'verified', 'role:Admin|Hospital', 'hospital.approved'])
    ->get('admin/hospital-exports/{list}/{format}', HospitalExportController::class)
    ->whereIn('list', ['appointments', 'queue', 'roster', 'blood-stock', 'blood-issues'])
    ->whereIn('format', ['csv', 'pdf'])
    ->name('hospital.export');
