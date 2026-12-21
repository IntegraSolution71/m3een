<?php

use App\Http\Controllers\LocaleController;
use App\Modules\Ai\Http\Controllers\AiGradingController;
use App\Modules\Ai\Http\Controllers\AiQuestionsController;
use App\Modules\Ai\Http\Controllers\AiSettingsController;
use App\Modules\Ai\Http\Controllers\CourseSuggestionsController;
use App\Modules\Ai\Http\Controllers\LessonAiController;
use App\Modules\Ai\Http\Controllers\StudyAssistantController;
use App\Modules\Analytics\Http\Controllers\AnalyticsController;
use App\Modules\Assessments\Http\Controllers\AssessmentController;
use App\Modules\Assessments\Http\Controllers\ExamController;
use App\Modules\Assessments\Http\Controllers\ExamReviewController;
use App\Modules\Assessments\Http\Controllers\GradingController;
use App\Modules\Assessments\Http\Controllers\PlacementController;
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
use App\Modules\Branding\Http\Controllers\SeoController;
use App\Modules\Branding\Http\Controllers\SiteController;
use App\Modules\Branding\Models\Page;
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
use App\Modules\HelpDesk\Http\Controllers\HelpDeskController;
use App\Modules\HelpDesk\Http\Controllers\HelpRequestController;
use App\Modules\Identity\Http\Controllers\ApiTokenController;
use App\Modules\Identity\Http\Controllers\DashboardController;
use App\Modules\Identity\Http\Controllers\GoogleSignInController;
use App\Modules\Identity\Http\Controllers\JoinAcademyController;
use App\Modules\Insights\Http\Controllers\AtRiskController;
use App\Modules\Insights\Http\Controllers\TopicsController;
use App\Modules\Integrations\Http\Controllers\WebhookController;
use App\Modules\Learning\Http\Controllers\BundleSiteController;
use App\Modules\Learning\Http\Controllers\CatalogController;
use App\Modules\Learning\Http\Controllers\LearnController;
use App\Modules\Learning\Http\Controllers\LessonQuestionController;
use App\Modules\Learning\Http\Controllers\ReviewController;
use App\Modules\Library\Http\Controllers\LibraryController;
use App\Modules\Library\Http\Controllers\LibraryManageController;
use App\Modules\Live\Http\Controllers\IntegrationController;
use App\Modules\Live\Http\Controllers\LiveController;
use App\Modules\Live\Http\Controllers\LiveSessionController;
use App\Modules\Live\Http\Controllers\ZoomWebhookController;
use App\Modules\Marketing\Http\Controllers\GoController;
use App\Modules\Marketing\Http\Controllers\MarketingController;
use App\Modules\Messaging\Http\Controllers\MessagingController;
use App\Modules\Messaging\Http\Controllers\MessagingPreferenceController;
use App\Modules\Messaging\Http\Controllers\MessagingWebhookController;
use App\Modules\Notifications\Http\Controllers\AnnouncementController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use App\Modules\Organization\Http\Controllers\InvitationController;
use App\Modules\Organization\Http\Controllers\OrganizationController;
use App\Modules\Organization\Http\Controllers\ReportsController;
use App\Modules\Organization\Http\Controllers\RoleController;
use App\Modules\Organization\Http\Controllers\StaffController;
use App\Modules\Payments\Http\Controllers\CheckoutController;
use App\Modules\Payments\Http\Controllers\GatewayAccountController;
use App\Modules\Payments\Http\Controllers\ManageOrderController;
use App\Modules\Payments\Http\Controllers\MyOrdersController;
use App\Modules\Payments\Http\Controllers\PaymentReportController;
use App\Modules\Payments\Http\Controllers\PaymentWebhookController;
use App\Modules\Payments\Http\Controllers\ReceiptReviewController;
use App\Modules\Payments\Http\Controllers\TeacherEarningsController;
use App\Modules\People\Http\Controllers\ChildrenController;
use App\Modules\People\Http\Controllers\FamilyController;
use App\Modules\People\Http\Controllers\GradeLevelController;
use App\Modules\People\Http\Controllers\StudentController;
use App\Modules\People\Http\Controllers\StudentDeviceController;
use App\Modules\People\Http\Controllers\TeacherController;
use App\Modules\People\Http\Controllers\TeacherSiteController;
use App\Modules\Platform\Http\Controllers\AcademyDirectoryController;
use App\Modules\Platform\Http\Controllers\MonitoringController;
use App\Modules\Platform\Http\Controllers\OversightController;
use App\Modules\Platform\Http\Controllers\SupportViewerController;
use App\Modules\Platform\Http\Controllers\TicketDeskController;
use App\Modules\Platform\Http\Controllers\WelcomeController;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Support\Http\Controllers\SupportAccessController;
use App\Modules\Support\Http\Controllers\TicketController;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\Http\Controllers\AcademyController;
use App\Modules\Tenancy\Http\Controllers\DomainController;
use App\Modules\Tenancy\Http\Controllers\HandoffController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// On an academy's host "/" is the academy's own homepage.
Route::get('/', fn () => match (HostZone::current()) {
    HostZone::Admin => redirect()->route('dashboard'),
    HostZone::Tenant => app(SiteController::class)->home(),
    default => app(WelcomeController::class)(app(PlatformSettings::class)),
})->name('home');

Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');

// Search engines: per host (academy, M3een website, admin console).
Route::get('robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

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
// "Continue with Google": Google only talks to app.<root>; academy hosts
// start and finish the flow on their own host (GoogleSignInController).
Route::middleware(['zone:central', 'guest', 'throttle:20,1'])->group(function () {
    Route::get('auth/google', [GoogleSignInController::class, 'redirect'])->name('auth.google');
    Route::get('auth/google/callback', [GoogleSignInController::class, 'callback'])->name('auth.google.callback');
});

Route::post('webhooks/zoom/{integration}', ZoomWebhookController::class)
    ->whereUuid('integration')
    ->middleware(['zone:central', 'throttle:600,1'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.zoom');

// Twilio and Meta (WhatsApp) delivery statuses for one academy's own
// messaging account; signed with that account's secret. Meta first checks
// the address with a GET handshake.
Route::match(['get', 'post'], 'webhooks/messaging/{provider}/{account}', MessagingWebhookController::class)
    ->whereIn('provider', ['twilio', 'whatsapp'])
    ->whereUuid('account')
    ->middleware(['zone:central', 'throttle:600,1'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.messaging');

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

// admin.m3een.io: the Super Admin console (phase 7). Every page checks its
// own staff permission; academy data is read only inside the academy's
// scope, and only with the academy's support grant (SupportViewerController).
Route::middleware(['zone:admin', 'auth', 'verified', 'mfa', 'staff'])->name('admin.')->group(function () {
    // "tenants" in the address: app.m3een.io already uses /academies.
    Route::get('tenants', [AcademyDirectoryController::class, 'index'])->name('academies.index');
    Route::post('tenants', [AcademyDirectoryController::class, 'store'])->middleware('throttle:20,1')->name('academies.store');
    Route::whereUuid(['tenantId', 'grant', 'domain', 'ticket'])->prefix('tenants/{tenantId}')->name('academies.')->group(function () {
        Route::get('/', [AcademyDirectoryController::class, 'show'])->name('show');
        Route::post('status', [AcademyDirectoryController::class, 'status'])->name('status');
        Route::post('support-access', [SupportViewerController::class, 'request'])->middleware('throttle:10,1')->name('support-access.request');
        Route::post('support-access/{grant}/withdraw', [SupportViewerController::class, 'withdraw'])->name('support-access.withdraw');
        Route::get('support-view/{section}', [SupportViewerController::class, 'show'])->name('support-view');
        Route::post('domains/{domain}/check', [MonitoringController::class, 'recheckDomain'])->middleware('throttle:20,1')->name('domains.check');
        Route::get('tickets/{ticket}', [TicketDeskController::class, 'show'])->name('tickets.show');
        Route::post('tickets/{ticket}/messages', [TicketDeskController::class, 'reply'])->middleware('throttle:60,1')->name('tickets.reply');
        Route::put('tickets/{ticket}', [TicketDeskController::class, 'update'])->name('tickets.update');
    });

    Route::get('domains', [MonitoringController::class, 'domains'])->name('domains');
    Route::get('usage', [MonitoringController::class, 'usage'])->name('usage');
    Route::get('payments', [MonitoringController::class, 'payments'])->name('payments');
    Route::get('tickets', [TicketDeskController::class, 'index'])->name('tickets.index');
    Route::get('audit', [OversightController::class, 'audit'])->name('audit');
    Route::get('security', [OversightController::class, 'security'])->name('security');
    Route::get('settings/platform', [OversightController::class, 'settings'])->name('settings.edit');
    Route::put('settings/platform', [OversightController::class, 'updateSettings'])->name('settings.update');
});

// An academy's own host
Route::middleware('zone:tenant')->group(function () {
    // The public academy site.
    Route::get('about', [SiteController::class, 'about'])->name('site.about');
    Route::get('contact', [SiteController::class, 'contact'])->name('site.contact');
    // Help desk (Phase 2): the contact form, and the private link to its conversation.
    Route::post('contact', [HelpRequestController::class, 'send'])->middleware('throttle:5,10')->name('site.contact.send');
    Route::get('help/{help}/{token}', [HelpRequestController::class, 'showWithLink'])
        ->where(['help' => '[0-9a-fA-F-]{36}', 'token' => '[A-Za-z0-9]{40}'])
        ->middleware('throttle:60,1')
        ->name('help.link.show');
    Route::post('help/{help}/{token}/reply', [HelpRequestController::class, 'replyWithLink'])
        ->where(['help' => '[0-9a-fA-F-]{36}', 'token' => '[A-Za-z0-9]{40}'])
        ->middleware('throttle:10,1')
        ->name('help.link.reply');
    Route::get('terms', [SiteController::class, 'terms'])->name('site.terms');
    Route::get('privacy', [SiteController::class, 'privacy'])->name('site.privacy');
    Route::get('courses', [CatalogController::class, 'index'])->name('site.courses');
    Route::get('courses/{slug}', [CatalogController::class, 'show'])->name('site.courses.show');
    Route::get('bundles/{slug}', [BundleSiteController::class, 'show'])->name('site.bundles.show');
    Route::get('teachers', [TeacherSiteController::class, 'index'])->name('site.teachers');
    // Library and blog (Phase 2).
    Route::get('library', [LibraryController::class, 'index'])->name('site.library');
    Route::get('library/files/{file}', [LibraryController::class, 'download'])
        ->whereUuid('file')
        ->middleware('throttle:60,1')
        ->name('library.download');
    Route::get('library/covers/{post}', [LibraryController::class, 'cover'])->whereUuid('post')->name('library.cover');
    Route::get('library/{slug}', [LibraryController::class, 'show'])
        ->where('slug', '[\pL\pN-]{1,120}')
        ->name('site.library.show');
    Route::get('teachers/{profile}', [TeacherSiteController::class, 'show'])
        ->whereUuid('profile')
        ->name('site.teachers.show');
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
    // Placement test (Phase 2): public, results kept in the session.
    Route::get('placement/{code}', [PlacementController::class, 'show'])
        ->where('code', '[a-z0-9]{10}')
        ->name('placement.show');
    Route::post('placement/{code}', [PlacementController::class, 'submit'])
        ->where('code', '[a-z0-9]{10}')
        ->middleware('throttle:10,10')
        ->name('placement.submit');
    Route::get('placement/results/{result}', [PlacementController::class, 'result'])
        ->whereUuid('result')
        ->name('placement.result');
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

    // Tracking links (phase 8).
    Route::get('go/{slug}', GoController::class)
        ->where('slug', '[A-Za-z0-9-]{2,40}')
        ->middleware('throttle:120,1')
        ->name('site.go');

    Route::middleware(['guest', 'throttle:20,1'])->group(function () {
        Route::get('auth/google/start', [GoogleSignInController::class, 'start'])->name('academy.google.start');
        Route::get('auth/google/complete', [GoogleSignInController::class, 'complete'])->name('academy.google.complete');
    });

    Route::get('auth/handoff', HandoffController::class)
        ->middleware('throttle:20,1')
        ->name('academy.handoff');

    Route::middleware(['auth', 'verified'])->group(function () {
        // A staff invitation, opened by the invited person (any account; the
        // e-mail address must match to accept).
        Route::get('invitations/{token}', [InvitationController::class, 'show'])
            ->where('token', '[A-Za-z0-9]{48}')
            ->middleware('throttle:30,1')
            ->name('invitations.show');
        Route::post('invitations/{token}', [InvitationController::class, 'accept'])
            ->where('token', '[A-Za-z0-9]{48}')
            ->middleware('throttle:10,1')
            ->name('invitations.accept');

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
            Route::get('learn/suggestions', CourseSuggestionsController::class)->middleware('throttle:20,1')->name('learn.suggestions');
            Route::post('learn/{course}/lessons/{lesson}/questions', [LessonQuestionController::class, 'store'])->whereUuid('lesson')->middleware('throttle:10,1')->name('lesson-questions.store');
            Route::post('learn/{course}/lessons/{lesson}/assistant', [StudyAssistantController::class, 'ask'])->whereUuid('lesson')->middleware('throttle:10,1')->name('learn.assistant');
            Route::post('lesson-questions/{question}/answers', [LessonQuestionController::class, 'answer'])->whereUuid('question')->middleware('throttle:20,1')->name('lesson-questions.answers.store');
            Route::delete('lesson-questions/{question}', [LessonQuestionController::class, 'destroy'])->whereUuid('question')->name('lesson-questions.destroy');
            Route::put('courses/{slug}/review', [ReviewController::class, 'save'])->middleware('throttle:10,1')->name('site.courses.review');
            Route::delete('courses/{slug}/review', [ReviewController::class, 'destroy'])->name('site.courses.review.destroy');
            Route::put('my-grade', [CatalogController::class, 'saveGrade'])->middleware('throttle:20,1')->name('my-grade.update');
            Route::get('schedule', ScheduleController::class)->name('schedule');
            Route::get('children', [ChildrenController::class, 'index'])->name('children.index');
            Route::get('children/{child}', [ChildrenController::class, 'show'])->whereUuid('child')->name('children.show');
            // Family: parents link themselves with a code the student makes.
            Route::get('family', [FamilyController::class, 'index'])->name('family.index');
            Route::get('help', [HelpRequestController::class, 'index'])->name('help.index');
            Route::get('my-earnings', [TeacherEarningsController::class, 'mine'])->name('my-earnings');
            Route::get('help/{help}', [HelpRequestController::class, 'show'])->whereUuid('help')->name('help.show');
            Route::post('help/{help}/reply', [HelpRequestController::class, 'reply'])->whereUuid('help')->middleware('throttle:10,1')->name('help.reply');
            Route::post('family/code', [FamilyController::class, 'code'])->middleware('throttle:10,10')->name('family.code');
            Route::post('family/link', [FamilyController::class, 'link'])->middleware('throttle:5,10')->name('family.link');
            Route::delete('family/parents/{link}', [FamilyController::class, 'unlink'])->whereUuid('link')->name('family.parents.destroy');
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
                Route::get('orders/{order}/print', [MyOrdersController::class, 'printable'])->name('orders.print');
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
                // Manual transfers: the student's receipt (InstaPay, wallet, bank).
                Route::post('orders/{order}/receipt', [MyOrdersController::class, 'uploadReceipt'])
                    ->middleware('throttle:10,10')
                    ->name('orders.receipt');
                Route::get('orders/{order}/receipts/{receipt}', [MyOrdersController::class, 'receiptFile'])
                    ->whereUuid('receipt')
                    ->name('orders.receipts.show');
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
                Route::whereIn('provider', ['paymob', 'fawry', 'stripe', 'paypal', 'manual'])->group(function () {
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
                Route::get('teacher-earnings', [TeacherEarningsController::class, 'index'])->name('teacher-earnings.index');
                Route::get('teacher-earnings.csv', [TeacherEarningsController::class, 'csv'])->middleware('throttle:10,1')->name('teacher-earnings.csv');
                Route::put('teacher-earnings/shares/{instructor}', [TeacherEarningsController::class, 'updateShare'])->whereUuid('instructor')->name('teacher-earnings.shares.update');
                Route::get('payments/export', [PaymentReportController::class, 'export'])
                    ->middleware('throttle:10,1')
                    ->name('payments.export');

                // Receipts of manual transfers waiting for review.
                Route::get('payments/receipts', [ReceiptReviewController::class, 'index'])->name('payments.receipts.index');

                Route::get('orders', [ManageOrderController::class, 'index'])->name('orders.index');
                Route::whereUuid(['order', 'refund', 'issue', 'receipt'])->group(function () {
                    Route::get('payments/receipts/{receipt}/file', [ReceiptReviewController::class, 'file'])->name('payments.receipts.file');
                    Route::post('payments/receipts/{receipt}/approve', [ReceiptReviewController::class, 'approve'])
                        ->middleware('throttle:30,1')
                        ->name('payments.receipts.approve');
                    Route::post('payments/receipts/{receipt}/reject', [ReceiptReviewController::class, 'reject'])
                        ->middleware('throttle:30,1')
                        ->name('payments.receipts.reject');
                    Route::get('orders/{order}', [ManageOrderController::class, 'show'])->name('orders.show');
                    Route::get('orders/{order}/print', [ManageOrderController::class, 'printable'])->name('orders.print');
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
                Route::put('notifications/messaging', MessagingPreferenceController::class)->middleware('throttle:20,1')->name('notifications.messaging');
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
                Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
                Route::get('student-questions', [LessonQuestionController::class, 'index'])->name('lesson-questions.index');
                Route::get('help-desk', [HelpDeskController::class, 'index'])->name('help-desk.index');
                Route::get('library', [LibraryManageController::class, 'index'])->name('library.index');
                Route::post('library', [LibraryManageController::class, 'store'])->name('library.store');
                Route::whereUuid(['post', 'file'])->group(function () {
                    Route::get('library/{post}', [LibraryManageController::class, 'edit'])->name('library.edit');
                    Route::put('library/{post}', [LibraryManageController::class, 'update'])->name('library.update');
                    Route::delete('library/{post}', [LibraryManageController::class, 'destroy'])->name('library.destroy');
                    Route::post('library/{post}/cover', [LibraryManageController::class, 'cover'])->middleware('throttle:20,1')->name('library.cover');
                    Route::post('library/{post}/files', [LibraryManageController::class, 'addFile'])->middleware('throttle:30,1')->name('library.files.store');
                    Route::delete('library/{post}/files/{file}', [LibraryManageController::class, 'removeFile'])->name('library.files.destroy');
                });
                Route::whereUuid('help')->group(function () {
                    Route::get('help-desk/{help}', [HelpDeskController::class, 'show'])->name('help-desk.show');
                    Route::post('help-desk/{help}/messages', [HelpDeskController::class, 'reply'])->middleware('throttle:30,1')->name('help-desk.reply');
                    Route::put('help-desk/{help}', [HelpDeskController::class, 'update'])->name('help-desk.update');
                });
                Route::put('student-questions/{question}/visibility', [LessonQuestionController::class, 'visibility'])->whereUuid('question')->name('lesson-questions.visibility');
                Route::put('reviews/settings', [ReviewController::class, 'settings'])->name('reviews.settings');
                Route::put('reviews/{review}/visibility', [ReviewController::class, 'visibility'])->whereUuid('review')->name('reviews.visibility');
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
                    Route::post('courses/{course}/lessons/{lesson}/transcript/request', [LessonAiController::class, 'requestTranscript'])->middleware('throttle:10,10')->name('lessons.transcript.request');
                    Route::post('courses/{course}/lessons/{lesson}/transcript/refresh', [LessonAiController::class, 'refreshTranscript'])->middleware('throttle:30,1')->name('lessons.transcript.refresh');
                    Route::put('courses/{course}/lessons/{lesson}/transcript', [LessonAiController::class, 'updateTranscript'])->name('lessons.transcript.update');
                    Route::post('courses/{course}/lessons/{lesson}/summary', [LessonAiController::class, 'summarise'])->middleware('throttle:10,10')->name('lessons.summary.generate');
                    Route::put('courses/{course}/lessons/{lesson}/summary', [LessonAiController::class, 'updateSummary'])->name('lessons.summary.update');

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
                        Route::put('courses/{course}/assessments/{assessment}/bands', [AssessmentController::class, 'bands'])->name('assessments.bands');
                        Route::get('courses/{course}/assessments/{assessment}/attempts', [GradingController::class, 'index'])->name('assessments.attempts');
                        Route::get('courses/{course}/assessments/{assessment}/attempts/{attempt}', [GradingController::class, 'show'])->name('assessments.attempts.show');
                        Route::put('courses/{course}/assessments/{assessment}/attempts/{attempt}', [GradingController::class, 'grade'])->name('assessments.attempts.grade');
                        Route::post('courses/{course}/assessments/{assessment}/attempts/{attempt}/answers/{answer}/ai-feedback', [AiGradingController::class, 'suggest'])->whereUuid('answer')->middleware('throttle:30,1')->name('assessments.answers.ai-feedback');
                        Route::get('courses/{course}/topics', [TopicsController::class, 'show'])->name('courses.topics');
                        Route::get('courses/{course}/assessments/{assessment}/analysis', [ExamReviewController::class, 'analysis'])->name('assessments.analysis');
                        Route::get('courses/{course}/assessments/{assessment}/attempts.csv', [ExamReviewController::class, 'csv'])->name('assessments.csv');
                        Route::put('courses/{course}/assessments/{assessment}/questions/{question}/regrade', [ExamReviewController::class, 'regrade'])->name('assessments.regrade');
                        Route::post('courses/{course}/assessments/{assessment}/attempts/{attempt}/extra', [ExamReviewController::class, 'extraAttempt'])->name('assessments.attempts.extra');

                        Route::post('courses/{course}/banks', [QuestionBankController::class, 'store'])->name('banks.store');
                        Route::get('courses/{course}/banks/{bank}', [QuestionBankController::class, 'show'])->name('banks.show');
                        Route::put('courses/{course}/banks/{bank}', [QuestionBankController::class, 'update'])->name('banks.update');
                        Route::delete('courses/{course}/banks/{bank}', [QuestionBankController::class, 'destroy'])->name('banks.destroy');
                        Route::post('courses/{course}/banks/{bank}/questions', [QuestionBankController::class, 'storeQuestion'])->name('questions.store');
                        Route::post('courses/{course}/banks/{bank}/ai', [AiQuestionsController::class, 'generate'])->middleware('throttle:10,10')->name('banks.ai.generate');
                        Route::post('courses/{course}/banks/{bank}/ai/{draft}', [AiQuestionsController::class, 'accept'])->whereNumber('draft')->name('banks.ai.accept');
                        Route::delete('courses/{course}/banks/{bank}/ai/{draft?}', [AiQuestionsController::class, 'discard'])->whereNumber('draft')->name('banks.ai.discard');
                        Route::put('courses/{course}/questions/{question}', [QuestionBankController::class, 'updateQuestion'])->name('questions.update');
                        Route::delete('courses/{course}/questions/{question}', [QuestionBankController::class, 'destroyQuestion'])->name('questions.destroy');
                    });
                });
            });

            // People, bundles, certificates, classes and attendance.
            Route::prefix('manage')->name('manage.')->group(function () {
                Route::get('students', [StudentController::class, 'index'])->name('students.index');
                Route::put('students/device-limit', [StudentDeviceController::class, 'updateLimit'])->name('students.device-limit.update');
                Route::put('students/video-watermark', [StudentDeviceController::class, 'updateWatermark'])->name('students.video-watermark.update');
                Route::put('students/grades', [GradeLevelController::class, 'update'])->name('students.grades.update');
                Route::get('at-risk', [AtRiskController::class, 'index'])->name('at-risk.index');
                Route::put('at-risk/settings', [AtRiskController::class, 'updateSettings'])->name('at-risk.settings.update');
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
                    Route::delete('students/{student}/devices/{device}', [StudentDeviceController::class, 'destroy'])
                        ->whereUuid('device')
                        ->name('students.devices.destroy');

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

            // M3een support: tickets and support access (open in every academy state).
            Route::prefix('manage')->name('manage.')->whereUuid(['ticket', 'grant'])->group(function () {
                Route::get('support', [TicketController::class, 'index'])->name('support.index');
                Route::post('support', [TicketController::class, 'store'])->middleware('throttle:10,10')->name('support.store');
                Route::get('support/{ticket}', [TicketController::class, 'show'])->name('support.show');
                Route::post('support/{ticket}/messages', [TicketController::class, 'reply'])->middleware('throttle:30,1')->name('support.reply');
                Route::post('support/{ticket}/close', [TicketController::class, 'close'])->name('support.close');

                Route::get('support-access', [SupportAccessController::class, 'index'])->middleware('password.confirm')->name('support-access.index');
                Route::post('support-access', [SupportAccessController::class, 'offer'])->middleware('password.confirm')->name('support-access.offer');
                Route::post('support-access/{grant}/approve', [SupportAccessController::class, 'approve'])->middleware('password.confirm')->name('support-access.approve');
                Route::post('support-access/{grant}/decline', [SupportAccessController::class, 'decline'])->name('support-access.decline');
                Route::post('support-access/{grant}/revoke', [SupportAccessController::class, 'revoke'])->name('support-access.revoke');
            });

            // Institutions: branches, departments, staff, roles, reports, finance.
            Route::prefix('manage')->name('manage.')->whereUuid(['branch', 'department', 'membership', 'assignment', 'invitation', 'role'])->group(function () {
                Route::get('organization', [OrganizationController::class, 'index'])->name('organization.index');
                Route::post('organization/branches', [OrganizationController::class, 'storeBranch'])->name('organization.branches.store');
                Route::put('organization/branches/{branch}', [OrganizationController::class, 'updateBranch'])->name('organization.branches.update');
                Route::delete('organization/branches/{branch}', [OrganizationController::class, 'destroyBranch'])->name('organization.branches.destroy');
                Route::post('organization/branches/{branch}/departments', [OrganizationController::class, 'storeDepartment'])->name('organization.departments.store');
                Route::put('organization/departments/{department}', [OrganizationController::class, 'updateDepartment'])->name('organization.departments.update');
                Route::delete('organization/departments/{department}', [OrganizationController::class, 'destroyDepartment'])->name('organization.departments.destroy');

                Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
                Route::post('staff/invitations', [StaffController::class, 'invite'])->middleware('throttle:30,10')->name('staff.invite');
                Route::delete('staff/invitations/{invitation}', [StaffController::class, 'revokeInvitation'])->name('staff.invitations.destroy');
                Route::post('staff/{membership}/roles', [StaffController::class, 'assign'])->name('staff.roles.store');
                Route::delete('staff/{membership}/roles/{assignment}', [StaffController::class, 'remove'])->name('staff.roles.destroy');
                Route::put('staff/{membership}/status', [StaffController::class, 'status'])->name('staff.status');

                Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
                Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
                Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
                Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

                Route::get('reports', [ReportsController::class, 'index'])->name('reports.index');
                Route::get('finance', [ReportsController::class, 'finance'])->name('finance.index');
                Route::get('finance/export', [ReportsController::class, 'export'])->middleware('throttle:10,1')->name('finance.export');
            });

            // Phase 8: analytics, marketing, SMS/WhatsApp, outgoing webhooks.
            Route::prefix('manage')->name('manage.')->whereUuid(['coupon', 'link', 'endpoint', 'delivery'])->group(function () {
                Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
                Route::get('analytics/export', [AnalyticsController::class, 'export'])->middleware('throttle:10,1')->name('analytics.export');

                Route::get('marketing', [MarketingController::class, 'index'])->name('marketing.index');
                Route::post('marketing/coupons', [MarketingController::class, 'storeCoupon'])->name('marketing.coupons.store');
                Route::put('marketing/coupons/{coupon}', [MarketingController::class, 'updateCoupon'])->name('marketing.coupons.update');
                Route::put('marketing/coupons/{coupon}/active', [MarketingController::class, 'couponActive'])->name('marketing.coupons.active');
                Route::delete('marketing/coupons/{coupon}', [MarketingController::class, 'destroyCoupon'])->name('marketing.coupons.destroy');
                Route::post('marketing/links', [MarketingController::class, 'storeLink'])->name('marketing.links.store');
                Route::put('marketing/links/{link}', [MarketingController::class, 'updateLink'])->name('marketing.links.update');
                Route::put('marketing/links/{link}/active', [MarketingController::class, 'linkActive'])->name('marketing.links.active');
                Route::delete('marketing/links/{link}', [MarketingController::class, 'destroyLink'])->name('marketing.links.destroy');
                Route::put('marketing/tracking', [MarketingController::class, 'updateTracking'])->name('marketing.tracking.update');
                Route::put('marketing/announcement', [MarketingController::class, 'updateAnnouncement'])->name('marketing.announcement.update');

                Route::get('ai', [AiSettingsController::class, 'index'])->name('ai.index');
                Route::put('ai', [AiSettingsController::class, 'update'])->name('ai.update');
                Route::post('ai/test', [AiSettingsController::class, 'test'])->middleware('throttle:5,10')->name('ai.test');

                Route::get('messaging', [MessagingController::class, 'index'])->name('messaging.index');
                Route::whereIn('provider', ['twilio', 'cequens', 'smsmisr', 'whatsapp'])->group(function () {
                    Route::put('messaging/{provider}', [MessagingController::class, 'update'])->middleware('password.confirm')->name('messaging.update');
                    Route::post('messaging/{provider}/check', [MessagingController::class, 'check'])->middleware('throttle:10,1')->name('messaging.check');
                    Route::put('messaging/{provider}/enabled', [MessagingController::class, 'enabled'])->name('messaging.enabled');
                    Route::post('messaging/{provider}/test', [MessagingController::class, 'test'])->middleware('throttle:3,10')->name('messaging.test');
                    Route::delete('messaging/{provider}', [MessagingController::class, 'destroy'])->name('messaging.destroy');
                });

                Route::get('webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
                Route::post('webhooks', [WebhookController::class, 'store'])->middleware('password.confirm')->name('webhooks.store');
                Route::put('webhooks/{endpoint}', [WebhookController::class, 'update'])->middleware('password.confirm')->name('webhooks.update');
                Route::put('webhooks/{endpoint}/active', [WebhookController::class, 'active'])->name('webhooks.active');
                Route::post('webhooks/{endpoint}/rotate', [WebhookController::class, 'rotate'])->middleware('password.confirm')->name('webhooks.rotate');
                Route::post('webhooks/{endpoint}/test', [WebhookController::class, 'test'])->middleware('throttle:10,1')->name('webhooks.test');
                Route::post('webhooks/deliveries/{delivery}/redeliver', [WebhookController::class, 'redeliver'])->middleware('throttle:20,1')->name('webhooks.redeliver');
                Route::delete('webhooks/{endpoint}', [WebhookController::class, 'destroy'])->name('webhooks.destroy');
            });

            // Academy setup: branding, pages, domains, email identity.
            Route::prefix('manage')->name('manage.')->group(function () {
                Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
                Route::put('branding', [BrandingController::class, 'update'])->name('branding.update');
                Route::put('branding/template', [BrandingController::class, 'template'])->name('branding.template');
                Route::post('branding/{kind}', [BrandingController::class, 'upload'])
                    ->whereIn('kind', ['logo', 'favicon', 'hero'])
                    ->middleware('throttle:20,1')
                    ->name('branding.upload');
                Route::delete('branding/{kind}', [BrandingController::class, 'removeAsset'])
                    ->whereIn('kind', ['logo', 'favicon', 'hero'])
                    ->name('branding.remove');

                Route::get('pages', [PageController::class, 'index'])->name('pages.index');
                Route::get('pages/{slug}/{locale}', [PageController::class, 'edit'])
                    ->whereIn('slug', Page::SYSTEM_SLUGS)
                    ->whereIn('locale', ['ar', 'en'])
                    ->name('pages.edit');
                Route::put('pages/{slug}/{locale}', [PageController::class, 'update'])
                    ->whereIn('slug', Page::SYSTEM_SLUGS)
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
