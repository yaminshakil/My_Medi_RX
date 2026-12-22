<?php

use App\Http\Controllers\Api\V1\Pharmacy\PharmacyInventoryController;
use App\Http\Controllers\Api\V1\Pharmacy\PharmacyLicenseController;
use App\Http\Controllers\Api\V1\Pharmacy\PharmacyPrescriptionOrderController;
use App\Http\Controllers\Api\V1\Pharmacy\PharmacyProfileController;
use App\Http\Controllers\Api\V1\Pharmacy\PharmacyRegistrationController;
use App\Http\Controllers\Api\V1\Pharmacy\PharmacyStockController;
use App\Http\Controllers\Api\V1\Pharmacy\PharmacySupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:api', 'role:Pharmacy,api'])
    ->group(function () {
        Route::post('/pharmacies', [PharmacyRegistrationController::class, 'store'])
            ->name('pharmacies.store');
        Route::post('/pharmacies/licenses', [PharmacyLicenseController::class, 'store'])
            ->name('pharmacies.licenses.store');
        Route::get('/pharmacies/me', [PharmacyProfileController::class, 'show'])->name('pharmacies.me');
        Route::post('/pharmacies/me', [PharmacyProfileController::class, 'update'])->name('pharmacies.me.update');
        Route::post('/pharmacies/pharmacists', [PharmacyProfileController::class, 'storePharmacist'])
            ->name('pharmacies.pharmacists.store');
        Route::get('/pharmacies/suppliers', [PharmacySupplierController::class, 'index'])->name('pharmacies.suppliers.index');
        Route::post('/pharmacies/suppliers', [PharmacySupplierController::class, 'store'])->name('pharmacies.suppliers.store');
        Route::put('/pharmacies/suppliers/{supplier}', [PharmacySupplierController::class, 'update'])
            ->whereNumber('supplier')->name('pharmacies.suppliers.update');
        Route::get('/pharmacies/stock-history', [PharmacyStockController::class, 'history'])->name('pharmacies.stock-history');
        Route::post('/pharmacies/inventory/{inventoryItem}/receive', [PharmacyStockController::class, 'receive'])
            ->name('pharmacies.inventory.receive');
        Route::patch('/pharmacies/inventory/{inventoryItem}/stock', [PharmacyStockController::class, 'adjust'])
            ->name('pharmacies.inventory.stock');
        Route::get('/pharmacies/inventory', [PharmacyInventoryController::class, 'index'])
            ->name('pharmacies.inventory.index');
        Route::post('/pharmacies/inventory', [PharmacyInventoryController::class, 'store'])
            ->name('pharmacies.inventory.store');
        Route::patch('/pharmacies/inventory/{inventoryItem}', [PharmacyInventoryController::class, 'update'])
            ->name('pharmacies.inventory.update');
        Route::get('/pharmacies/prescriptions', [PharmacyPrescriptionOrderController::class, 'index'])
            ->name('pharmacies.prescriptions.index');
        Route::post('/pharmacies/prescriptions/lookup', [PharmacyPrescriptionOrderController::class, 'lookup'])
            ->middleware('throttle:30,1')->name('pharmacies.prescriptions.lookup');
        Route::patch('/pharmacies/prescriptions/{order}/cancel', [PharmacyPrescriptionOrderController::class, 'cancel'])
            ->name('pharmacies.prescriptions.cancel');
        Route::get('/pharmacies/prescriptions/{order}/bill', [
            PharmacyPrescriptionOrderController::class,
            'bill',
        ])->name('pharmacies.prescriptions.bill');
        Route::patch('/pharmacies/prescriptions/{order}/process', [
            PharmacyPrescriptionOrderController::class,
            'process',
        ])->name('pharmacies.prescriptions.process');
        Route::patch('/pharmacies/prescriptions/{order}/dispense', [
            PharmacyPrescriptionOrderController::class,
            'dispense',
        ])->name('pharmacies.prescriptions.dispense');
    });
