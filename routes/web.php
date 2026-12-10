<?php

use App\Http\Controllers\LocaleController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Branding\Http\Controllers\AssetController;
use App\Modules\Branding\Http\Controllers\BrandingController;
use App\Modules\Branding\Http\Controllers\EmailIdentityController;
use App\Modules\Branding\Http\Controllers\PageController;
use App\Modules\Branding\Http\Controllers\SiteController;
use App\Modules\Courses\Http\Controllers\CategoryController;
use App\Modules\Courses\Http\Controllers\CourseController;
use App\Modules\Courses\Http\Controllers\CourseStudentController;
use App\Modules\Courses\Http\Controllers\CurriculumController;
use App\Modules\Courses\Http\Controllers\LessonController;
use App\Modules\Courses\Http\Controllers\VideoWebhookController;
use App\Modules\Identity\Http\Controllers\ApiTokenController;
use App\Modules\Identity\Http\Controllers\DashboardController;
use App\Modules\Identity\Http\Controllers\JoinAcademyController;
use App\Modules\Learning\Http\Controllers\CatalogController;
use App\Modules\Learning\Http\Controllers\LearnController;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\Http\Controllers\AcademyController;
use App\Modules\Tenancy\Http\Controllers\DomainController;
use App\Modules\Tenancy\Http\Controllers\HandoffController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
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

// Video provider webhook (Bunny Stream), signed; no session or CSRF.
Route::post('webhooks/video', VideoWebhookController::class)
    ->middleware(['zone:central', 'throttle:600,1'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.video');

// An academy's own host
Route::middleware('zone:tenant')->group(function () {
    // The public academy site.
    Route::get('about', [SiteController::class, 'about'])->name('site.about');
    Route::get('contact', [SiteController::class, 'contact'])->name('site.contact');
    Route::get('courses', [CatalogController::class, 'index'])->name('site.courses');
    Route::get('courses/{slug}', [CatalogController::class, 'show'])->name('site.courses.show');
    Route::get('course-covers/{course}', [CatalogController::class, 'cover'])
        ->whereUuid('course')
        ->name('course.cover');

    // Lessons: preview lessons are open to visitors; the rest need an
    // enrollment (checked in the controller).
    Route::get('learn/{course}/lessons/{lesson}', [LearnController::class, 'lesson'])
        ->whereUuid('lesson')
        ->name('learn.lesson');
    Route::get('learn/files/{file}', [LearnController::class, 'file'])
        ->whereUuid('file')
        ->name('learn.files.show');
    Route::get('brand-assets/{file}', AssetController::class)
        ->whereUuid('file')
        ->name('academy.asset');

    Route::get('auth/handoff', HandoffController::class)
        ->middleware('throttle:20,1')
        ->name('academy.handoff');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::post('join', JoinAcademyController::class)->name('academy.join');
        Route::post('courses/{slug}/enroll', [CatalogController::class, 'enroll'])
            ->middleware('throttle:20,1')
            ->name('site.courses.enroll');

        Route::middleware(['member', 'mfa'])->group(function () {
            Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
            Route::post('settings/api-tokens', [ApiTokenController::class, 'store'])
                ->middleware('password.confirm')
                ->name('api-tokens.store');

            Route::get('learn', [LearnController::class, 'index'])->name('learn.index');
            Route::post('learn/{course}/lessons/{lesson}/complete', [LearnController::class, 'complete'])
                ->whereUuid('lesson')
                ->name('learn.complete');
            Route::post('learn/{course}/lessons/{lesson}/watched', [LearnController::class, 'watched'])
                ->whereUuid('lesson')
                ->middleware('throttle:120,1')
                ->name('learn.watched');

            // Courses: catalogue, curriculum, lessons, students.
            Route::prefix('manage')->name('manage.')->group(function () {
                Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
                Route::post('courses', [CourseController::class, 'store'])->name('courses.store');
                Route::get('courses/categories', [CategoryController::class, 'index'])->name('categories.index');
                Route::post('courses/{kind}', [CategoryController::class, 'store'])
                    ->whereIn('kind', ['categories', 'subjects'])
                    ->name('categories.store');
                Route::put('courses/{kind}/{id}', [CategoryController::class, 'update'])
                    ->whereIn('kind', ['categories', 'subjects'])->whereUuid('id')
                    ->name('categories.update');
                Route::delete('courses/{kind}/{id}', [CategoryController::class, 'destroy'])
                    ->whereIn('kind', ['categories', 'subjects'])->whereUuid('id')
                    ->name('categories.destroy');

                Route::whereUuid(['course', 'section', 'lesson', 'resource', 'instructor', 'enrollment'])->group(function () {
                    Route::get('courses/{course}', [CourseController::class, 'edit'])->name('courses.edit');
                    Route::put('courses/{course}', [CourseController::class, 'update'])->name('courses.update');
                    Route::put('courses/{course}/status', [CourseController::class, 'status'])->name('courses.status');
                    Route::delete('courses/{course}', [CourseController::class, 'destroy'])->name('courses.destroy');
                    Route::post('courses/{course}/cover', [CourseController::class, 'uploadCover'])
                        ->middleware('throttle:20,1')
                        ->name('courses.cover');
                    Route::delete('courses/{course}/cover', [CourseController::class, 'removeCover'])->name('courses.cover.remove');
                    Route::post('courses/{course}/instructors', [CourseController::class, 'addInstructor'])->name('courses.instructors.store');
                    Route::delete('courses/{course}/instructors/{instructor}', [CourseController::class, 'removeInstructor'])->name('courses.instructors.destroy');

                    Route::post('courses/{course}/sections', [CurriculumController::class, 'storeSection'])->name('sections.store');
                    Route::put('courses/{course}/sections/{section}', [CurriculumController::class, 'updateSection'])->name('sections.update');
                    Route::delete('courses/{course}/sections/{section}', [CurriculumController::class, 'destroySection'])->name('sections.destroy');
                    Route::post('courses/{course}/sections/{section}/lessons', [CurriculumController::class, 'storeLesson'])->name('lessons.store');
                    Route::put('courses/{course}/order', [CurriculumController::class, 'reorder'])->name('curriculum.reorder');

                    Route::get('courses/{course}/lessons/{lesson}', [LessonController::class, 'edit'])->name('lessons.edit');
                    Route::put('courses/{course}/lessons/{lesson}', [LessonController::class, 'update'])->name('lessons.update');
                    Route::delete('courses/{course}/lessons/{lesson}', [LessonController::class, 'destroy'])->name('lessons.destroy');
                    Route::post('courses/{course}/lessons/{lesson}/file', [LessonController::class, 'uploadFile'])
                        ->middleware('throttle:30,1')
                        ->name('lessons.file');
                    Route::post('courses/{course}/lessons/{lesson}/resources', [LessonController::class, 'addResource'])
                        ->middleware('throttle:30,1')
                        ->name('lessons.resources.store');
                    Route::delete('courses/{course}/lessons/{lesson}/resources/{resource}', [LessonController::class, 'removeResource'])->name('lessons.resources.destroy');
                    Route::post('courses/{course}/lessons/{lesson}/video', [LessonController::class, 'startVideo'])
                        ->middleware('throttle:20,1')
                        ->name('lessons.video.start');
                    Route::post('courses/{course}/lessons/{lesson}/video/refresh', [LessonController::class, 'refreshVideo'])
                        ->middleware('throttle:60,1')
                        ->name('lessons.video.refresh');

                    Route::get('courses/{course}/students', [CourseStudentController::class, 'index'])->name('courses.students.index');
                    Route::post('courses/{course}/students', [CourseStudentController::class, 'store'])->name('courses.students.store');
                    Route::post('courses/{course}/students/{enrollment}/revoke', [CourseStudentController::class, 'revoke'])->name('courses.students.revoke');
                    Route::post('courses/{course}/students/{enrollment}/reinstate', [CourseStudentController::class, 'reinstate'])->name('courses.students.reinstate');
                });
            });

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
