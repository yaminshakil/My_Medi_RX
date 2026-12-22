<?php

use App\Http\Controllers\Patient\PrescriptionPharmacyController;
use App\Http\Controllers\Pharmacy\PharmacyCredentialController;
use App\Http\Controllers\Pharmacy\PharmacyPrescriptionController;
use App\Http\Controllers\Pharmacy\PharmacyProfileController;
use App\Http\Controllers\Pharmacy\PharmacyStockHistoryController;
use App\Http\Controllers\Pharmacy\PharmacySupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role.redirect:Pharmacy'])->prefix('pharmacy')->name('pharmacy.')->group(function () {
    Route::get('/profile', [PharmacyProfileController::class, 'show'])->name('profile');
    Route::post('/profile', [PharmacyProfileController::class, 'save'])->name('profile.save');

    Route::controller(PharmacyCredentialController::class)->group(function () {
        Route::post('/licenses', 'storeLicense')->name('licenses.store');
        Route::get('/licenses/{license}/document', 'licenseDocument')->whereNumber('license')->name('licenses.document');
        Route::delete('/licenses/{license}', 'destroyLicense')->whereNumber('license')->name('licenses.destroy');
        Route::post('/pharmacists', 'storePharmacist')->name('pharmacists.store');
        Route::get('/pharmacists/{pharmacist}/document', 'pharmacistDocument')->whereNumber('pharmacist')->name('pharmacists.document');
        Route::delete('/pharmacists/{pharmacist}', 'destroyPharmacist')->whereNumber('pharmacist')->name('pharmacists.destroy');
    });

    Route::resource('suppliers', PharmacySupplierController::class)->only(['index', 'store', 'update', 'destroy'])->whereNumber('supplier');
    Route::get('/stock-history', PharmacyStockHistoryController::class)->name('stock-history');

    Route::middleware('pharmacy.approved')->prefix('prescriptions')->name('prescriptions.')->controller(PharmacyPrescriptionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/lookup', 'lookup')->middleware('throttle:30,1')->name('lookup');
        Route::get('/stock', 'stock')->name('stock');
        Route::get('/{order}', 'show')->whereNumber('order')->name('show');
        Route::patch('/{order}/process', 'process')->whereNumber('order')->name('process');
        Route::patch('/{order}/dispense', 'dispense')->whereNumber('order')->name('dispense');
        Route::patch('/{order}/cancel', 'cancel')->whereNumber('order')->name('cancel');
        Route::get('/{order}/bill', 'bill')->whereNumber('order')->name('bill');
    });
});

Route::middleware(['auth', 'verified', 'role.redirect:Patient'])->prefix('patient/prescriptions')->name('patient.prescriptions.pharmacy.')->controller(PrescriptionPharmacyController::class)->group(function () {
    Route::get('/pharmacies', 'pharmacies')->name('list');
    Route::post('/{prescription}/pharmacy', 'store')->whereUuid('prescription')->name('store');
    Route::delete('/{prescription}/pharmacy', 'destroy')->whereUuid('prescription')->name('destroy');
});
