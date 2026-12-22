<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsureAdminApiRole;
use App\Http\Middleware\EnsureDoctorIsApproved;
use App\Http\Middleware\EnsureHospitalIsApproved;
use App\Http\Middleware\EnsurePharmacyIsApproved;
use App\Http\Middleware\EnsureProfileExists;
use App\Http\Middleware\EnsureRecordsUnlocked;
use App\Http\Middleware\EnsureSiteIsOpen;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NotifyAdminsOfSuccessfulPost;
use App\Http\Middleware\NotifyFirebaseOfSuccessfulApiPost;
use App\Http\Middleware\RecordStaffActivity;
use App\Http\Middleware\RoleRedirectMiddleware;
use App\Http\Middleware\SetLocale;
use App\Services\Admin\AuditTrail;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(NotifyAdminsOfSuccessfulPost::class);
        $middleware->api(append: [
            EnsureSiteIsOpen::class.':api',
            EnsureAccountIsActive::class.':api',
            EnsureDoctorIsApproved::class.':api',
            RecordStaffActivity::class,
            NotifyFirebaseOfSuccessfulApiPost::class,
        ]);
        $middleware->preventRequestForgery(except: [
            'payments/sslcommerz/*',
            // Lock-screen buttons have no page behind them; the signed link is the proof.
            'medication-doses/*',
        ]);

        $middleware->alias([
            'role'               => RoleMiddleware::class,
            'permission'         => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'profile.exists'     => EnsureProfileExists::class,
            'role.redirect'      => RoleRedirectMiddleware::class,
            'subscription'       => EnsureActiveSubscription::class,
            'admin.api'          => EnsureAdminApiRole::class,
            'hospital.approved'  => EnsureHospitalIsApproved::class,
            'pharmacy.approved'  => EnsurePharmacyIsApproved::class,
        ]);

        // The theme cookie is written by the browser, so it is stored unencrypted.
        $middleware->encryptCookies(except: ['appearance']);

        $middleware->web(append: [
            HandleAppearance::class,
            SetLocale::class,
            EnsureAccountIsActive::class,
            EnsureRecordsUnlocked::class,
            RecordStaffActivity::class,
            HandleInertiaRequests::class,
            EnsureSiteIsOpen::class,
            EnsureDoctorIsApproved::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $error): void {
            AuditTrail::error($error);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
