<?php

use App\Http\Controllers\LocaleController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Branding\Http\Controllers\AssetController;
use App\Modules\Branding\Http\Controllers\BrandingController;
use App\Modules\Branding\Http\Controllers\EmailIdentityController;
use App\Modules\Branding\Http\Controllers\PageController;
use App\Modules\Branding\Http\Controllers\SiteController;
use App\Modules\Identity\Http\Controllers\ApiTokenController;
use App\Modules\Identity\Http\Controllers\DashboardController;
use App\Modules\Identity\Http\Controllers\JoinAcademyController;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\Http\Controllers\AcademyController;
use App\Modules\Tenancy\Http\Controllers\DomainController;
use App\Modules\Tenancy\Http\Controllers\HandoffController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// On an academy's host "/" is the academy's own homepage.
Route::get('/', fn () => match (HostZone::current()) {
    HostZone::Admin => redirect()->route('dashboard'),
    HostZone::Tenant => app(SiteController::class)->home(),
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
    Route::get('academies/slug-available', [AcademyController::class, 'slugAvailable'])
        ->middleware('throttle:30,1')
        ->name('academies.slug-available');
    Route::post('academies', [AcademyController::class, 'store'])
        ->middleware('throttle:10,60')
        ->name('academies.store');
    Route::post('academies/{tenantId}/open', [AcademyController::class, 'open'])
        ->whereUuid('tenantId')
        ->name('academies.open');
});

// An academy's own host
Route::middleware('zone:tenant')->group(function () {
    // The public academy site.
    Route::get('about', [SiteController::class, 'about'])->name('site.about');
    Route::get('contact', [SiteController::class, 'contact'])->name('site.contact');
    Route::get('courses', [SiteController::class, 'courses'])->name('site.courses');
    Route::get('brand-assets/{file}', AssetController::class)
        ->whereUuid('file')
        ->name('academy.asset');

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

            // Academy setup: branding, pages, domains, email identity.
            Route::prefix('manage')->name('manage.')->group(function () {
                Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
                Route::put('branding', [BrandingController::class, 'update'])->name('branding.update');
                Route::post('branding/{kind}', [BrandingController::class, 'upload'])
                    ->whereIn('kind', ['logo', 'favicon'])
                    ->middleware('throttle:20,1')
                    ->name('branding.upload');
                Route::delete('branding/{kind}', [BrandingController::class, 'removeAsset'])
                    ->whereIn('kind', ['logo', 'favicon'])
                    ->name('branding.remove');

                Route::get('pages', [PageController::class, 'index'])->name('pages.index');
                Route::get('pages/{slug}/{locale}', [PageController::class, 'edit'])
                    ->whereIn('slug', ['home', 'about', 'contact'])
                    ->whereIn('locale', ['ar', 'en'])
                    ->name('pages.edit');
                Route::put('pages/{slug}/{locale}', [PageController::class, 'update'])
                    ->whereIn('slug', ['home', 'about', 'contact'])
                    ->whereIn('locale', ['ar', 'en'])
                    ->name('pages.update');

                Route::get('domains', [DomainController::class, 'index'])->name('domains.index');
                Route::post('domains', [DomainController::class, 'store'])
                    ->middleware('throttle:10,1')
                    ->name('domains.store');
                Route::post('domains/{domain}/check', [DomainController::class, 'check'])
                    ->middleware('throttle:20,1')
                    ->name('domains.check');
                Route::post('domains/{domain}/primary', [DomainController::class, 'primary'])->name('domains.primary');
                Route::delete('domains/{domain}', [DomainController::class, 'destroy'])->name('domains.destroy');

                Route::get('email', [EmailIdentityController::class, 'edit'])->name('email.edit');
                Route::put('email', [EmailIdentityController::class, 'update'])->name('email.update');
                Route::post('email/test', [EmailIdentityController::class, 'test'])
                    ->middleware('throttle:3,10')
                    ->name('email.test');
            });
        });
    });
});

require __DIR__.'/settings.php';
