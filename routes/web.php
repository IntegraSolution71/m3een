<?php

use App\Http\Controllers\LocaleController;
use App\Modules\Assessments\Http\Controllers\AssessmentController;
use App\Modules\Assessments\Http\Controllers\ExamController;
use App\Modules\Assessments\Http\Controllers\GradingController;
use App\Modules\Assessments\Http\Controllers\QuestionBankController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Billing\Http\Controllers\Admin\AcademyBillingController;
use App\Modules\Billing\Http\Controllers\Admin\PlanController;
use App\Modules\Billing\Http\Controllers\Admin\RevenueController;
use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Billing\Http\Controllers\BillingWebhookController;
use App\Modules\Branding\Http\Controllers\AssetController;
use App\Modules\Branding\Http\Controllers\BrandingController;
use App\Modules\Branding\Http\Controllers\EmailIdentityController;
use App\Modules\Branding\Http\Controllers\PageController;
use App\Modules\Branding\Http\Controllers\SiteController;
use App\Modules\Certificates\Http\Controllers\CertificateController;
use App\Modules\Certificates\Http\Controllers\CertificateTemplateController;
use App\Modules\Classes\Http\Controllers\AttendanceController;
use App\Modules\Classes\Http\Controllers\ClassGroupController;
use App\Modules\Classes\Http\Controllers\ScheduleController;
use App\Modules\Courses\Http\Controllers\BundleController;
use App\Modules\Courses\Http\Controllers\CategoryController;
use App\Modules\Courses\Http\Controllers\CourseController;
use App\Modules\Courses\Http\Controllers\CourseStudentController;
use App\Modules\Courses\Http\Controllers\CurriculumController;
use App\Modules\Courses\Http\Controllers\LessonController;
use App\Modules\Courses\Http\Controllers\VideoWebhookController;
use App\Modules\Identity\Http\Controllers\ApiTokenController;
use App\Modules\Identity\Http\Controllers\DashboardController;
use App\Modules\Identity\Http\Controllers\JoinAcademyController;
use App\Modules\Learning\Http\Controllers\BundleSiteController;
use App\Modules\Learning\Http\Controllers\CatalogController;
use App\Modules\Learning\Http\Controllers\LearnController;
use App\Modules\Live\Http\Controllers\IntegrationController;
use App\Modules\Live\Http\Controllers\LiveController;
use App\Modules\Live\Http\Controllers\LiveSessionController;
use App\Modules\Live\Http\Controllers\ZoomWebhookController;
use App\Modules\Notifications\Http\Controllers\AnnouncementController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use App\Modules\Payments\Http\Controllers\CheckoutController;
use App\Modules\Payments\Http\Controllers\GatewayAccountController;
use App\Modules\Payments\Http\Controllers\ManageOrderController;
use App\Modules\Payments\Http\Controllers\MyOrdersController;
use App\Modules\Payments\Http\Controllers\PaymentReportController;
use App\Modules\Payments\Http\Controllers\PaymentWebhookController;
use App\Modules\People\Http\Controllers\ChildrenController;
use App\Modules\People\Http\Controllers\StudentController;
use App\Modules\People\Http\Controllers\TeacherController;
use App\Modules\People\Http\Controllers\TeacherSiteController;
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

// An academy's own Zoom app sends its events here; signed with that app's
// secret token. The id names the academy's Zoom connection.
Route::post('webhooks/zoom/{integration}', ZoomWebhookController::class)
    ->whereUuid('integration')
    ->middleware(['zone:central', 'throttle:600,1'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.zoom');

// Payment gateways send events for one academy's gateway account here;
// each is signed with that account's own secret or keys.
Route::post('webhooks/payments/{provider}/{account}', PaymentWebhookController::class)
    ->whereIn('provider', ['paymob', 'fawry', 'stripe', 'paypal'])
    ->whereUuid('account')
    ->middleware(['zone:central', 'throttle:600,1'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.payments');

// Bedaya's own gateway reports payments for M3een invoices here, signed
// with Bedaya's webhook secret.
Route::post('webhooks/billing/{provider}', BillingWebhookController::class)
    ->whereIn('provider', ['paymob', 'fawry', 'stripe', 'paypal'])
    ->middleware(['zone:central', 'throttle:600,1'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.billing');

// admin.m3een.io: plans, academies' subscriptions, Bedaya's revenue.
Route::middleware(['zone:admin', 'auth', 'verified', 'mfa', 'staff'])->prefix('billing')->name('admin.billing.')->group(function () {
    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
    Route::put('plans/{plan}', [PlanController::class, 'update'])->whereUuid('plan')->name('plans.update');
    Route::put('addons/{addon}', [PlanController::class, 'updateAddon'])->whereUuid('addon')->name('addons.update');
    Route::put('settings', [PlanController::class, 'updateSettings'])->name('settings.update');
    Route::get('revenue', RevenueController::class)->name('revenue');

    Route::get('academies', [AcademyBillingController::class, 'index'])->name('academies.index');
    Route::whereUuid(['tenantId', 'invoice', 'override'])->prefix('academies/{tenantId}')->name('academies.')->group(function () {
        Route::get('/', [AcademyBillingController::class, 'show'])->name('show');
        Route::put('terms', [AcademyBillingController::class, 'terms'])->name('terms');
        Route::post('period', [AcademyBillingController::class, 'period'])->name('period');
        Route::post('trial', [AcademyBillingController::class, 'trial'])->name('trial');
        Route::post('lock', [AcademyBillingController::class, 'lock'])->name('lock');
        Route::post('overrides', [AcademyBillingController::class, 'override'])->name('overrides.store');
        Route::delete('overrides/{override}', [AcademyBillingController::class, 'removeOverride'])->name('overrides.destroy');
        Route::post('invoices', [AcademyBillingController::class, 'issueInvoice'])->name('invoices.store');
        Route::post('invoices/{invoice}/payments', [AcademyBillingController::class, 'recordPayment'])->name('invoices.payments');
        Route::post('invoices/{invoice}/void', [AcademyBillingController::class, 'voidInvoice'])->name('invoices.void');
        Route::post('invoices/{invoice}/review', [AcademyBillingController::class, 'review'])->name('invoices.review');
        Route::post('invoices/{invoice}/refunds', [AcademyBillingController::class, 'refund'])->name('invoices.refunds');
    });
});

// An academy's own host
Route::middleware('zone:tenant')->group(function () {
    // The public academy site.
    Route::get('about', [SiteController::class, 'about'])->name('site.about');
    Route::get('contact', [SiteController::class, 'contact'])->name('site.contact');
    Route::get('courses', [CatalogController::class, 'index'])->name('site.courses');
    Route::get('courses/{slug}', [CatalogController::class, 'show'])->name('site.courses.show');
    Route::get('bundles/{slug}', [BundleSiteController::class, 'show'])->name('site.bundles.show');
    Route::get('teachers', [TeacherSiteController::class, 'index'])->name('site.teachers');
    Route::get('teacher-photos/{profile}', [TeacherSiteController::class, 'photo'])
        ->whereUuid('profile')
        ->name('teacher.photo');
    // Anyone holding a serial can verify a certificate on the academy's host.
    Route::get('certificates/{serial}', [CertificateController::class, 'show'])
        ->where('serial', '[A-Za-z0-9-]{4,24}')
        ->middleware('throttle:60,1')
        ->name('certificates.show');
    Route::post('certificates/verify', [CertificateController::class, 'verify'])
        ->middleware('throttle:30,1')
        ->name('certificates.verify');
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
        Route::post('bundles/{slug}/enroll', [BundleSiteController::class, 'enroll'])
            ->middleware('throttle:20,1')
            ->name('site.bundles.enroll');
        // Buying a priced course or bundle: to the gateway's hosted page.
        Route::post('courses/{slug}/buy', [CheckoutController::class, 'course'])
            ->middleware('throttle:10,1')
            ->name('site.courses.buy');
        Route::post('bundles/{slug}/buy', [CheckoutController::class, 'bundle'])
            ->middleware('throttle:10,1')
            ->name('site.bundles.buy');

        Route::middleware(['member', 'mfa'])->group(function () {
            Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
            Route::post('settings/api-tokens', [ApiTokenController::class, 'store'])
                ->middleware('password.confirm')
                ->name('api-tokens.store');

            Route::get('learn', [LearnController::class, 'index'])->name('learn.index');
            Route::get('schedule', ScheduleController::class)->name('schedule');
            Route::get('children', [ChildrenController::class, 'index'])->name('children.index');
            Route::get('children/{child}', [ChildrenController::class, 'show'])->whereUuid('child')->name('children.show');
            Route::post('learn/{course}/lessons/{lesson}/complete', [LearnController::class, 'complete'])
                ->whereUuid('lesson')
                ->name('learn.complete');
            Route::post('learn/{course}/lessons/{lesson}/watched', [LearnController::class, 'watched'])
                ->whereUuid('lesson')
                ->middleware('throttle:120,1')
                ->name('learn.watched');

            // A student's own orders and payments.
            Route::whereUuid('order')->group(function () {
                Route::get('orders', [MyOrdersController::class, 'index'])->name('orders.index');
                Route::get('orders/{order}', [MyOrdersController::class, 'show'])->name('orders.show');
                Route::get('orders/{order}/return', [MyOrdersController::class, 'returned'])
                    ->middleware('throttle:30,1')
                    ->name('orders.return');
                Route::post('orders/{order}/refresh', [MyOrdersController::class, 'refresh'])
                    ->middleware('throttle:30,1')
                    ->name('orders.refresh');
                Route::post('orders/{order}/pay', [MyOrdersController::class, 'pay'])->name('orders.pay');
                Route::post('orders/{order}/cancel', [MyOrdersController::class, 'cancel'])->name('orders.cancel');
                Route::post('orders/{order}/refund', [MyOrdersController::class, 'requestRefund'])
                    ->middleware('throttle:5,10')
                    ->name('orders.refund');
            });

            // The academy's own M3een plan and invoices (reachable in every
            // academy state, see EnsureAcademyIsUsable).
            Route::prefix('manage/billing')->name('manage.billing.')->group(function () {
                Route::get('/', [BillingController::class, 'show'])->name('show');
                Route::post('plan', [BillingController::class, 'choosePlan'])->middleware('throttle:20,1')->name('plan');
                Route::post('addons/{addon}', [BillingController::class, 'addon'])->whereUuid('addon')->middleware('throttle:20,1')->name('addons');
                Route::post('cancel', [BillingController::class, 'cancel'])->middleware('password.confirm')->name('cancel');
                Route::post('resume', [BillingController::class, 'resume'])->name('resume');
                Route::whereUuid('invoice')->group(function () {
                    Route::get('invoices/{invoice}', [BillingController::class, 'invoice'])->name('invoices.show');
                    Route::post('invoices/{invoice}/pay', [BillingController::class, 'pay'])->middleware('throttle:10,1')->name('invoices.pay');
                    Route::get('invoices/{invoice}/return', [BillingController::class, 'returned'])->middleware('throttle:30,1')->name('invoices.return');
                });
            });

            // Payments for academy staff: gateways, orders, refunds, reports.
            Route::prefix('manage')->name('manage.')->group(function () {
                Route::get('payments/gateways', [GatewayAccountController::class, 'index'])->name('payments.gateways.index');
                Route::whereIn('provider', ['paymob', 'fawry', 'stripe', 'paypal'])->group(function () {
                    Route::put('payments/gateways/{provider}', [GatewayAccountController::class, 'update'])
                        ->middleware(['throttle:10,1', 'password.confirm'])
                        ->name('payments.gateways.update');
                    Route::post('payments/gateways/{provider}/check', [GatewayAccountController::class, 'check'])
                        ->middleware('throttle:10,1')
                        ->name('payments.gateways.check');
                    Route::delete('payments/gateways/{provider}', [GatewayAccountController::class, 'destroy'])
                        ->middleware('password.confirm')
                        ->name('payments.gateways.destroy');
                });

                Route::get('payments/reports', [PaymentReportController::class, 'index'])->name('payments.reports');
                Route::get('payments/export', [PaymentReportController::class, 'export'])
                    ->middleware('throttle:10,1')
                    ->name('payments.export');

                Route::get('orders', [ManageOrderController::class, 'index'])->name('orders.index');
                Route::whereUuid(['order', 'refund', 'issue'])->group(function () {
                    Route::get('orders/{order}', [ManageOrderController::class, 'show'])->name('orders.show');
                    Route::post('orders/{order}/check', [ManageOrderController::class, 'check'])
                        ->middleware('throttle:20,1')
                        ->name('orders.check');
                    Route::post('orders/{order}/refunds', [ManageOrderController::class, 'refund'])
                        ->middleware('throttle:10,1')
                        ->name('orders.refunds.store');
                    Route::post('refunds/{refund}/approve', [ManageOrderController::class, 'approveRefund'])
                        ->middleware('throttle:10,1')
                        ->name('refunds.approve');
                    Route::post('refunds/{refund}/reject', [ManageOrderController::class, 'rejectRefund'])->name('refunds.reject');
                    Route::post('payment-issues/{issue}/resolve', [ManageOrderController::class, 'resolveIssue'])->name('payment-issues.resolve');
                });
            });

            // Live sessions, announcements and notifications.
            Route::whereUuid(['session', 'announcement', 'notification'])->group(function () {
                Route::get('live', [LiveController::class, 'index'])->name('live.index');
                Route::get('live/{session}', [LiveController::class, 'show'])->name('live.show');
                Route::get('live/{session}/join', [LiveController::class, 'join'])
                    ->middleware('throttle:30,1')
                    ->name('live.join');
                Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
                Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
                Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
                Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
                Route::put('notifications/preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences');
            });

            Route::prefix('manage')->name('manage.')->group(function () {
                Route::get('live', [LiveSessionController::class, 'index'])->name('live.index');
                Route::post('live', [LiveSessionController::class, 'store'])
                    ->middleware('throttle:30,1')
                    ->name('live.store');
                Route::whereUuid('session')->group(function () {
                    Route::get('live/{session}', [LiveSessionController::class, 'show'])->name('live.show');
                    Route::put('live/{session}', [LiveSessionController::class, 'update'])->name('live.update');
                    Route::delete('live/{session}', [LiveSessionController::class, 'destroy'])->name('live.destroy');
                    Route::get('live/{session}/start', [LiveSessionController::class, 'start'])
                        ->middleware('throttle:30,1')
                        ->name('live.start');
                    Route::post('live/{session}/end', [LiveSessionController::class, 'end'])->name('live.end');
                });

                Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
                Route::post('announcements', [AnnouncementController::class, 'store'])
                    ->middleware('throttle:20,10')
                    ->name('announcements.store');

                Route::get('integrations', [IntegrationController::class, 'edit'])->name('integrations.edit');
                Route::put('integrations/zoom', [IntegrationController::class, 'update'])
                    ->middleware(['throttle:10,1', 'password.confirm'])
                    ->name('integrations.zoom.update');
                Route::post('integrations/zoom/check', [IntegrationController::class, 'check'])
                    ->middleware('throttle:10,1')
                    ->name('integrations.zoom.check');
                Route::delete('integrations/zoom', [IntegrationController::class, 'destroy'])->name('integrations.zoom.destroy');
            });

            // Exams: a course's exams, attempts, answers and results.
            Route::whereUuid(['assessment', 'attempt', 'question', 'answer'])->group(function () {
                Route::get('learn/{course}/exams', [ExamController::class, 'index'])->name('exams.index');
                Route::get('learn/{course}/exams/{assessment}', [ExamController::class, 'show'])->name('exams.show');
                Route::post('learn/{course}/exams/{assessment}/start', [ExamController::class, 'start'])
                    ->middleware('throttle:20,1')
                    ->name('exams.start');
                Route::get('attempts/{attempt}', [ExamController::class, 'attempt'])->name('attempts.show');
                Route::put('attempts/{attempt}', [ExamController::class, 'save'])
                    ->middleware('throttle:120,1')
                    ->name('attempts.save');
                Route::post('attempts/{attempt}/submit', [ExamController::class, 'submit'])->name('attempts.submit');
                Route::post('attempts/{attempt}/files/{question}', [ExamController::class, 'upload'])
                    ->middleware('throttle:30,1')
                    ->name('attempts.files.store');
                Route::get('attempt-files/{answer}', [ExamController::class, 'file'])->name('attempts.answers.file');
            });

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
                    Route::post('courses/{course}/students/{enrollment}/certificate', [CertificateController::class, 'issue'])->name('courses.students.certificate.issue');
                    Route::delete('courses/{course}/students/{enrollment}/certificate', [CertificateController::class, 'revoke'])->name('courses.students.certificate.revoke');

                    // Question banks and exams.
                    Route::whereUuid(['bank', 'question', 'assessment', 'attempt'])->group(function () {
                        Route::get('courses/{course}/assessments', [AssessmentController::class, 'index'])->name('assessments.index');
                        Route::post('courses/{course}/assessments', [AssessmentController::class, 'store'])->name('assessments.store');
                        Route::get('courses/{course}/assessments/{assessment}', [AssessmentController::class, 'edit'])->name('assessments.edit');
                        Route::put('courses/{course}/assessments/{assessment}', [AssessmentController::class, 'update'])->name('assessments.update');
                        Route::delete('courses/{course}/assessments/{assessment}', [AssessmentController::class, 'destroy'])->name('assessments.destroy');
                        Route::put('courses/{course}/assessments/{assessment}/questions', [AssessmentController::class, 'questions'])->name('assessments.questions');
                        Route::post('courses/{course}/assessments/{assessment}/release', [AssessmentController::class, 'release'])->name('assessments.release');
                        Route::get('courses/{course}/assessments/{assessment}/attempts', [GradingController::class, 'index'])->name('assessments.attempts');
                        Route::get('courses/{course}/assessments/{assessment}/attempts/{attempt}', [GradingController::class, 'show'])->name('assessments.attempts.show');
                        Route::put('courses/{course}/assessments/{assessment}/attempts/{attempt}', [GradingController::class, 'grade'])->name('assessments.attempts.grade');

                        Route::post('courses/{course}/banks', [QuestionBankController::class, 'store'])->name('banks.store');
                        Route::get('courses/{course}/banks/{bank}', [QuestionBankController::class, 'show'])->name('banks.show');
                        Route::put('courses/{course}/banks/{bank}', [QuestionBankController::class, 'update'])->name('banks.update');
                        Route::delete('courses/{course}/banks/{bank}', [QuestionBankController::class, 'destroy'])->name('banks.destroy');
                        Route::post('courses/{course}/banks/{bank}/questions', [QuestionBankController::class, 'storeQuestion'])->name('questions.store');
                        Route::put('courses/{course}/questions/{question}', [QuestionBankController::class, 'updateQuestion'])->name('questions.update');
                        Route::delete('courses/{course}/questions/{question}', [QuestionBankController::class, 'destroyQuestion'])->name('questions.destroy');
                    });
                });
            });

            // People, bundles, certificates, classes and attendance.
            Route::prefix('manage')->name('manage.')->group(function () {
                Route::get('students', [StudentController::class, 'index'])->name('students.index');
                Route::get('teachers', [TeacherController::class, 'index'])->name('teachers.index');
                Route::get('teacher-profile', [TeacherController::class, 'edit'])->name('teacher-profile.edit');
                Route::put('teacher-profile', [TeacherController::class, 'update'])->name('teacher-profile.update');
                Route::post('teacher-profile/photo', [TeacherController::class, 'uploadPhoto'])->middleware('throttle:20,1')->name('teacher-profile.photo');
                Route::delete('teacher-profile/photo', [TeacherController::class, 'removePhoto'])->name('teacher-profile.photo.remove');

                Route::get('bundles', [BundleController::class, 'index'])->name('bundles.index');
                Route::post('bundles', [BundleController::class, 'store'])->name('bundles.store');

                Route::get('certificates', [CertificateTemplateController::class, 'index'])->name('certificates.index');
                Route::post('certificates/templates', [CertificateTemplateController::class, 'store'])->name('certificates.templates.store');

                Route::get('classes', [ClassGroupController::class, 'index'])->name('classes.index');
                Route::post('classes', [ClassGroupController::class, 'store'])->name('classes.store');

                Route::whereUuid(['student', 'link', 'teacher', 'bundle', 'template', 'class', 'member', 'session'])->group(function () {
                    Route::get('students/{student}', [StudentController::class, 'show'])->name('students.show');
                    Route::put('students/{student}/profile', [StudentController::class, 'updateProfile'])->name('students.profile.update');
                    Route::post('students/{student}/parents', [StudentController::class, 'linkParent'])->name('students.parents.store');
                    Route::delete('students/{student}/parents/{link}', [StudentController::class, 'unlinkParent'])->name('students.parents.destroy');

                    Route::get('teachers/{teacher}', [TeacherController::class, 'edit'])->name('teachers.edit');
                    Route::put('teachers/{teacher}', [TeacherController::class, 'update'])->name('teachers.update');
                    Route::post('teachers/{teacher}/photo', [TeacherController::class, 'uploadPhoto'])->middleware('throttle:20,1')->name('teachers.photo');
                    Route::delete('teachers/{teacher}/photo', [TeacherController::class, 'removePhoto'])->name('teachers.photo.remove');

                    Route::get('bundles/{bundle}', [BundleController::class, 'edit'])->name('bundles.edit');
                    Route::put('bundles/{bundle}', [BundleController::class, 'update'])->name('bundles.update');
                    Route::put('bundles/{bundle}/status', [BundleController::class, 'status'])->name('bundles.status');
                    Route::delete('bundles/{bundle}', [BundleController::class, 'destroy'])->name('bundles.destroy');
                    Route::post('bundles/{bundle}/students', [BundleController::class, 'enroll'])->name('bundles.students.store');
                    Route::post('bundles/{bundle}/students/{student}/revoke', [BundleController::class, 'revoke'])->name('bundles.students.revoke');

                    Route::put('certificates/templates/{template}', [CertificateTemplateController::class, 'update'])->name('certificates.templates.update');
                    Route::delete('certificates/templates/{template}', [CertificateTemplateController::class, 'destroy'])->name('certificates.templates.destroy');

                    Route::get('classes/{class}', [ClassGroupController::class, 'show'])->name('classes.show');
                    Route::put('classes/{class}', [ClassGroupController::class, 'update'])->name('classes.update');
                    Route::delete('classes/{class}', [ClassGroupController::class, 'destroy'])->name('classes.destroy');
                    Route::post('classes/{class}/members', [ClassGroupController::class, 'addMember'])->name('classes.members.store');
                    Route::delete('classes/{class}/members/{member}', [ClassGroupController::class, 'removeMember'])->name('classes.members.destroy');
                    Route::post('classes/{class}/sessions', [ClassGroupController::class, 'storeSession'])->name('classes.sessions.store');
                    Route::delete('classes/{class}/sessions/{session}', [ClassGroupController::class, 'cancelSession'])->name('classes.sessions.cancel');
                    Route::get('classes/{class}/sessions/{session}', [AttendanceController::class, 'edit'])->name('classes.attendance.edit');
                    Route::put('classes/{class}/sessions/{session}', [AttendanceController::class, 'update'])->name('classes.attendance.update');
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
