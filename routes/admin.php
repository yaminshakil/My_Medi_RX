<?php

use App\Http\Controllers\Admin\AccountStatusController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\Auth\PermissionController;
use App\Http\Controllers\Admin\Auth\RoleController;
use App\Http\Controllers\Admin\Auth\UserController;
use App\Http\Controllers\Admin\ChatbotKnowledgeController;
use App\Http\Controllers\Admin\DoctorVerificationController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\Menu\MenuController;
use App\Http\Controllers\Admin\Pediatric\PediatricDoseRuleController;
use App\Http\Controllers\Admin\PharmacistController;
use App\Http\Controllers\Admin\PharmacyAnalyticsController;
use App\Http\Controllers\Admin\PharmacyController;
use App\Http\Controllers\Admin\PharmacyInventoryCsvController;
use App\Http\Controllers\Admin\PharmacyInventoryItemController;
use App\Http\Controllers\Admin\PharmacyLicenseController;
use App\Http\Controllers\Admin\PlatformAnalyticsController;
use App\Http\Controllers\Admin\PlatformReportController;
use App\Http\Controllers\Admin\Pregnancy\PregnancyProfileController;
use App\Http\Controllers\Admin\Pregnancy\PregnancyTipController;
use App\Http\Controllers\Admin\Pregnancy\PregnancyWeeklyHighlightController;
use App\Http\Controllers\Admin\PrescriptionMonitorController;
use App\Http\Controllers\Admin\Review\AdminReviewController;
use App\Http\Controllers\Admin\Vaccines\VaccineController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware(['auth', 'verified', 'role.redirect:Admin'])->group(function () {
    Route::post('/menus/update-order', [MenuController::class, 'updateOrder'])->name('menus.updateOrder');
    Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');
    Route::get('/menus/create', [MenuController::class, 'create'])->name('menus.create');
    Route::post('/menus/create', [MenuController::class, 'store'])->name('menus.store');
    Route::get('/menus/{id}/edit', [MenuController::class, 'edit'])->name('menus.edit');
    Route::post('/menus/{id}/update', [MenuController::class, 'update'])->name('menus.update');
    Route::delete('/menus/{id}/destroy', [MenuController::class, 'destroy'])->name('menus.destroy');
});

Route::prefix('admin')->middleware(['auth', 'verified', 'role.redirect:Admin,Doctor'])->group(function () {
    Route::get('/users/{id}/analytics/export/{format}', [UserController::class, 'exportDoctorAnalytics'])
        ->where(['id' => '[0-9]+', 'format' => 'csv|pdf'])
        ->middleware('permission:users.menu')
        ->name('users.analytics.export');
    Route::resource('users', UserController::class)->only(['create', 'store'])->middleware('permission:users.menu');
    Route::resource('users', UserController::class)->only(['edit', 'update', 'destroy'])->middleware('permission:users.menu|staff.users.manage');
    Route::resource('users', UserController::class)->only(['index', 'show'])->middleware('permission:users.menu|staff.users.view|staff.users.manage');

    Route::resource('roles', RoleController::class)->only(['index', 'edit', 'update'])->middleware('permission:roles.menu');

    Route::resource('permissions', PermissionController::class)->except(['show'])->middleware('permission:permissions.menu');
});

// Everyone has notifications, so no role is asked for here.
Route::controller(NotificationController::class)->prefix('admin/notifications')->name('notifications.')
    ->middleware(['auth', 'verified'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('recent', 'recent')->name('recent');
        Route::post('read-all', 'readAll')->name('read-all');
        Route::post('{notification}/read', 'read')->whereUuid('notification')->name('read');
        Route::post('{notification}/unread', 'unread')->whereUuid('notification')->name('unread');
    });

// What an administrator can also hand to staff; see config/staff.php.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'verified'])->group(function () {
    Route::patch('users/{id}/status', AccountStatusController::class)->whereNumber('id')
        ->middleware('permission:staff.users.suspend')->name('users.status');

    Route::controller(DoctorVerificationController::class)->prefix('doctor-verifications')->name('doctor-verifications.')
        ->middleware('permission:staff.doctors.verify')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('documents/{document}', 'file')->whereNumber('document')->name('file');
            Route::get('{doctor:id}', 'show')->whereNumber('doctor')->name('show');
            Route::patch('{doctor:id}', 'update')->whereNumber('doctor')->name('update');
        });

    Route::controller(PrescriptionMonitorController::class)->prefix('prescription-monitor')->name('prescription-monitor.')
        ->middleware('permission:staff.prescriptions.monitor')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('scan', 'scan')->middleware('throttle:6,1')->name('scan');
            Route::get('{prescription:id}', 'show')->whereNumber('prescription')->withTrashed()->name('show');
            Route::post('{prescription:id}/flags', 'flag')->whereNumber('prescription')->withTrashed()->name('flag');
            Route::patch('flags/{flag}', 'review')->whereNumber('flag')->name('review');
        });

    Route::resource('announcements', AnnouncementController::class)->only(['index', 'store', 'update', 'destroy'])
        ->whereNumber('announcement')->middleware('permission:staff.announcements.manage');

    Route::controller(ChatbotKnowledgeController::class)->prefix('chatbot-knowledge')->name('chatbot-knowledge.')
        ->middleware('permission:staff.knowledge.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('try', 'tryQuestion')->middleware('throttle:60,1')->name('try');
            Route::put('behaviour', 'saveBehaviour')->name('behaviour');
            Route::post('entries', 'storeEntry')->name('entries.store');
            Route::put('entries/{entry}', 'updateEntry')->whereNumber('entry')->name('entries.update');
            Route::delete('entries/{entry}', 'destroyEntry')->whereNumber('entry')->name('entries.destroy');
            Route::post('rules', 'storeRule')->name('rules.store');
            Route::put('rules/{rule}', 'updateRule')->whereNumber('rule')->name('rules.update');
            Route::delete('rules/{rule}', 'destroyRule')->whereNumber('rule')->name('rules.destroy');
        });

    Route::get('analytics', PlatformAnalyticsController::class)->middleware('permission:staff.analytics.view')->name('analytics');

    Route::controller(PlatformReportController::class)->prefix('platform-reports')->name('platform-reports.')
        ->middleware('permission:staff.reports.export')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{report}/{format}', 'download')->whereIn('format', ['csv', 'pdf'])->middleware('throttle:20,1')->name('download');
        });

    Route::get('system-logs', AuditLogController::class)->middleware('permission:staff.logs.view')->name('system-logs');

    Route::controller(MaintenanceController::class)->prefix('maintenance')->name('maintenance.')
        ->middleware('permission:staff.maintenance.manage')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
        });
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'verified', 'role.redirect:Admin'])->scopeBindings()->group(function () {
    Route::get('pharmacies/analytics', PharmacyAnalyticsController::class)
        ->name('pharmacies.analytics');
    Route::resource('pharmacies', PharmacyController::class);
    Route::patch('pharmacies/{pharmacy}/status', [PharmacyController::class, 'updateStatus'])
        ->name('pharmacies.status');

    Route::post('pharmacies/{pharmacy}/licenses', [PharmacyLicenseController::class, 'store'])
        ->name('pharmacies.licenses.store');
    Route::put('pharmacies/{pharmacy}/licenses/{license}', [PharmacyLicenseController::class, 'update'])
        ->name('pharmacies.licenses.update');
    Route::delete('pharmacies/{pharmacy}/licenses/{license}', [PharmacyLicenseController::class, 'destroy'])
        ->name('pharmacies.licenses.destroy');
    Route::get('pharmacies/{pharmacy}/licenses/{license}/document', [PharmacyLicenseController::class, 'download'])
        ->name('pharmacies.licenses.document');
    Route::patch('pharmacies/{pharmacy}/licenses/{license}/review', [PharmacyLicenseController::class, 'review'])
        ->name('pharmacies.licenses.review');

    Route::post('pharmacies/{pharmacy}/pharmacists', [PharmacistController::class, 'store'])
        ->name('pharmacies.pharmacists.store');
    Route::put('pharmacies/{pharmacy}/pharmacists/{pharmacist}', [PharmacistController::class, 'update'])
        ->name('pharmacies.pharmacists.update');
    Route::delete('pharmacies/{pharmacy}/pharmacists/{pharmacist}', [PharmacistController::class, 'destroy'])
        ->name('pharmacies.pharmacists.destroy');
    Route::get('pharmacies/{pharmacy}/pharmacists/{pharmacist}/document', [PharmacistController::class, 'download'])
        ->name('pharmacies.pharmacists.document');
    Route::patch('pharmacies/{pharmacy}/pharmacists/{pharmacist}/review', [PharmacistController::class, 'review'])
        ->name('pharmacies.pharmacists.review');
});

Route::middleware(['auth', 'verified', 'role.redirect:Admin,Pharmacy'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('inventory/template', [PharmacyInventoryCsvController::class, 'template'])
            ->name('inventory.template');
        Route::get('inventory/export', [PharmacyInventoryCsvController::class, 'export'])
            ->name('inventory.export');
        Route::post('inventory/import', [PharmacyInventoryCsvController::class, 'import'])
            ->name('inventory.import');
        Route::patch('inventory/{inventoryItem}/stock', [PharmacyInventoryItemController::class, 'adjustStock'])
            ->name('inventory.stock');

        Route::resource('inventory', PharmacyInventoryItemController::class)
            ->only(['index', 'show', 'store', 'update', 'destroy'])
            ->parameters(['inventory' => 'inventoryItem'])
            ->whereNumber('inventoryItem');
        Route::post('inventory/{inventoryItem}/receive', [PharmacyInventoryItemController::class, 'receive'])
            ->name('inventory.receive');
        Route::put('inventory/{inventoryItem}/batches/{batch}', [PharmacyInventoryItemController::class, 'updateBatch'])
            ->whereNumber('batch')->name('inventory.batches.update');
    });

Route::middleware(['auth', 'role.redirect:Admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('reviews', AdminReviewController::class)->except(['show']);
    Route::patch('reviews/{review}/toggle-approved', [AdminReviewController::class, 'toggleApproved'])
        ->name('reviews.toggle-approved');
});

Route::middleware(['auth', 'role.redirect:Admin,Doctor'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('vaccines/import', [VaccineController::class, 'import'])->name('vaccines.import');
    Route::get('vaccines/template', [VaccineController::class, 'template'])->name('vaccines.template');
    Route::resource('vaccines', VaccineController::class)
        ->only(['index', 'store', 'update', 'destroy']);
});

Route::middleware(['auth', 'role.redirect:Admin,Doctor'])
    ->prefix('admin/pediatric-dose-rules')
    ->name('admin.pediatric-dose-rules.')
    ->group(function () {
        Route::get('/', [PediatricDoseRuleController::class, 'index'])
            ->name('index');

        Route::get('/create', [PediatricDoseRuleController::class, 'create'])
            ->name('create');

        Route::post('/', [PediatricDoseRuleController::class, 'store'])
            ->name('store');

        Route::get('/{pediatricDoseRule}', [PediatricDoseRuleController::class, 'show'])
            ->name('show');

        Route::get('/{pediatricDoseRule}/edit', [PediatricDoseRuleController::class, 'edit'])
            ->name('edit');

        Route::put('/{pediatricDoseRule}', [PediatricDoseRuleController::class, 'update'])
            ->name('update');

        Route::post('/{pediatricDoseRule}/submit', [PediatricDoseRuleController::class, 'submit'])
            ->name('submit');

        Route::post('/{pediatricDoseRule}/approve', [PediatricDoseRuleController::class, 'approve'])
            ->name('approve');

        Route::post('/{pediatricDoseRule}/reject', [PediatricDoseRuleController::class, 'reject'])
            ->name('reject');

        Route::post('/{pediatricDoseRule}/activate', [PediatricDoseRuleController::class, 'activate'])
            ->name('activate');

        Route::post('/{pediatricDoseRule}/deactivate', [PediatricDoseRuleController::class, 'deactivate'])
            ->name('deactivate');
    });

Route::prefix('admin/pregnancy')
    ->name('admin.pregnancy.')
    ->middleware(['auth', 'role.redirect:Admin,Doctor']) // Add your existing admin/permission middleware here.
    ->group(function () {
        Route::resource('profiles', PregnancyProfileController::class)
            ->except(['show']);

        Route::resource('highlights', PregnancyWeeklyHighlightController::class)
            ->except(['show']);

        Route::resource('tips', PregnancyTipController::class)
            ->except(['show']);
    });
