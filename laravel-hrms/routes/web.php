<?php

use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CareerPortalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 1. Step-by-Step Installation Wizard (Locked Automatically After Step 5)
|--------------------------------------------------------------------------
*/
Route::prefix('install')->name('install.')->middleware('not.installed')->group(function () {
    Route::get('/', [InstallController::class, 'step1'])->name('step1');
    Route::get('/database', [InstallController::class, 'step2'])->name('step2');
    Route::post('/database', [InstallController::class, 'saveDatabase'])->name('step2.save');
    Route::get('/redis', [InstallController::class, 'step3'])->name('step3');
    Route::post('/redis', [InstallController::class, 'saveRedis'])->name('step3.save');
    Route::post('/redis/skip', [InstallController::class, 'skipRedis'])->name('step3.skip');
    Route::get('/smtp', [InstallController::class, 'step4'])->name('step4');
    Route::post('/smtp/test', [InstallController::class, 'testSmtp'])->name('step4.test');
    Route::post('/smtp', [InstallController::class, 'saveSmtp'])->name('step4.save');
    Route::get('/admin', [InstallController::class, 'step5'])->name('step5');
    Route::post('/admin', [InstallController::class, 'createSuperAdmin'])->name('step5.save');
    Route::get('/appearance', [InstallController::class, 'step6'])->name('step6');
    Route::post('/appearance', [InstallController::class, 'saveAppearance'])->name('step6.save');
});

/*
|--------------------------------------------------------------------------
| 2. Public Brand Asset Delivery & Public Careers Portal
|--------------------------------------------------------------------------
*/
// Streams uploaded company logo directly from storage/app/public (works on Hostinger/cPanel without symlinks)
Route::get('/brand/logo', [SettingsController::class, 'logo'])->name('brand.logo');

Route::middleware('installed')->group(function () {
    Route::get('/', [CareerPortalController::class, 'index'])->name('careers.index');
    Route::get('/careers', [CareerPortalController::class, 'index']);
    Route::post('/careers/check-mobile', [CareerPortalController::class, 'checkMobile'])->name('careers.check_mobile');
    Route::get('/careers/{job:slug}', [CareerPortalController::class, 'show'])->name('careers.show');
    Route::post('/careers/{job:slug}/apply', [CareerPortalController::class, 'apply'])->name('careers.apply');
    Route::get('/careers/track/lookup', [CareerPortalController::class, 'trackForm'])->name('careers.track.form');
    Route::get('/careers/track/{trackingCode}', [CareerPortalController::class, 'track'])->name('careers.track');
    Route::get('/careers/track/{trackingCode}/status.json', [CareerPortalController::class, 'trackStatusJson'])
        ->name('careers.track.json');

    // Admin Authentication (authenticated users are redirected straight to dashboard)
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    });
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

    /*
    |--------------------------------------------------------------------------
    | 3. Protected HRMS Admin Workspace (RBAC Permission Enforced)
    |--------------------------------------------------------------------------
    */
    Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        // Roles & Permissions
        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('roles.index');
        Route::get('/roles/create', [RoleController::class, 'create'])->middleware('permission:roles.create')->name('roles.create');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.create')->name('roles.store');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->middleware('permission:roles.edit')->name('roles.edit');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.edit')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete')->name('roles.destroy');

        // Jobs Module
        Route::get('/jobs', [JobController::class, 'index'])->middleware('permission:jobs.view')->name('jobs.index');
        Route::get('/jobs/create', [JobController::class, 'create'])->middleware('permission:jobs.create')->name('jobs.create');
        Route::post('/jobs', [JobController::class, 'store'])->middleware('permission:jobs.create')->name('jobs.store');
        Route::get('/jobs/{job}/edit', [JobController::class, 'edit'])->middleware('permission:jobs.edit')->name('jobs.edit');
        Route::put('/jobs/{job}', [JobController::class, 'update'])->middleware('permission:jobs.edit')->name('jobs.update');
        Route::patch('/jobs/{job}/toggle-status', [JobController::class, 'toggleStatus'])
            ->middleware('permission:jobs.toggle_status')
            ->name('jobs.toggle');
        Route::delete('/jobs/{job}', [JobController::class, 'destroy'])->middleware('permission:jobs.delete')->name('jobs.destroy');

        // Applications Workflow Module
        Route::get('/applications', [ApplicationController::class, 'index'])
            ->middleware('permission:applications.view')
            ->name('applications.index');
        Route::get('/applications/{application}', [ApplicationController::class, 'show'])
            ->middleware('permission:applications.view')
            ->name('applications.show');
        Route::post('/applications/{application}/transition', [ApplicationController::class, 'transition'])
            ->middleware('permission:applications.update_status')
            ->name('applications.transition');

        // System Settings (Appearance, Firebase OTP, SMTP, Redis, Company Profile)
        Route::get('/settings', [SettingsController::class, 'index'])
            ->middleware('permission:settings.view')
            ->name('settings.index');
        Route::get('/settings/appearance', [SettingsController::class, 'appearance'])
            ->middleware('permission:settings.manage')
            ->name('settings.appearance.edit');
        Route::post('/settings/appearance', [SettingsController::class, 'updateAppearance'])
            ->middleware('permission:settings.manage')
            ->name('settings.appearance');
        Route::post('/settings/workflow', [SettingsController::class, 'updateWorkflow'])
            ->middleware('permission:settings.manage')
            ->name('settings.workflow');
        Route::post('/settings/firebase', [SettingsController::class, 'updateFirebase'])
            ->middleware('permission:settings.manage')
            ->name('settings.firebase');
        Route::post('/settings/smtp/test', [SettingsController::class, 'testSmtp'])
            ->middleware('permission:settings.manage')
            ->name('settings.smtp.test');
        Route::post('/settings/smtp', [SettingsController::class, 'updateSmtp'])
            ->middleware('permission:settings.manage')
            ->name('settings.smtp');
        Route::post('/settings/redis', [SettingsController::class, 'updateRedis'])
            ->middleware('permission:settings.manage')
            ->name('settings.redis');
    });
});
