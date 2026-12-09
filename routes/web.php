<?php

use App\Http\Controllers\LocaleController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Identity\Http\Controllers\ApiTokenController;
use App\Modules\Identity\Http\Controllers\DashboardController;
use App\Modules\Identity\Http\Controllers\JoinAcademyController;
use App\Modules\Tenancy\Http\Controllers\AcademyController;
use App\Modules\Tenancy\Http\Controllers\HandoffController;
use App\Modules\Tenancy\HostZone;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => match (HostZone::current()) {
    HostZone::Admin => redirect()->route('dashboard'),
    default => Inertia::render('welcome'),
})->name('home');

Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');

/*
| /dashboard in every zone: "my academies" on app.m3een.io, the academy
| dashboard on an academy's host, the Super Admin on admin.m3een.io.
*/
Route::middleware(['auth', 'verified', 'mfa'])->group(function () {
    Route::get('dashboard', DashboardController::class)
        ->middleware('zone.access')
        ->name('dashboard');
});

// app.m3een.io
Route::middleware(['zone:central', 'auth', 'verified'])->group(function () {
    Route::post('academies', [AcademyController::class, 'store'])->name('academies.store');
    Route::post('academies/{tenantId}/open', [AcademyController::class, 'open'])
        ->whereUuid('tenantId')
        ->name('academies.open');
});

// An academy's own host
Route::middleware('zone:tenant')->group(function () {
    Route::get('auth/handoff', HandoffController::class)
        ->middleware('throttle:20,1')
        ->name('academy.handoff');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::post('join', JoinAcademyController::class)->name('academy.join');

        Route::middleware(['member', 'mfa'])->group(function () {
            Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
            Route::post('settings/api-tokens', [ApiTokenController::class, 'store'])
                ->middleware('password.confirm')
                ->name('api-tokens.store');
        });
    });
});

require __DIR__.'/settings.php';
