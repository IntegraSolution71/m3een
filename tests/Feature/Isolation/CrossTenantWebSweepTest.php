<?php

namespace Tests\Feature\Isolation;

use App\Models\User;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\PlacementBand;
use App\Modules\Assessments\Models\PlacementResult;
use App\Modules\Assessments\Models\Question;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateTemplate;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\BundleItem;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Files\Models\StoredFile;
use App\Modules\HelpDesk\Models\HelpRequest;
use App\Modules\HelpDesk\Models\HelpRequestMessage;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Role;
use App\Modules\Integrations\Models\WebhookDelivery;
use App\Modules\Integrations\Models\WebhookEndpoint;
use App\Modules\Learning\Models\CourseReview;
use App\Modules\Learning\Models\LessonAnswer;
use App\Modules\Learning\Models\LessonQuestion;
use App\Modules\Learning\Models\StudentDevice;
use App\Modules\Library\Models\LibraryFile;
use App\Modules\Library\Models\LibraryPost;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\MarketingLink;
use App\Modules\Notifications\Models\Announcement;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Organization\Services\Invitations;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Services\PaymentRecorder;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\Support\Models\SupportAccessGrant;
use App\Modules\Support\Services\SupportTickets;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 9 cross-academy sweep of the web app.
 *
 * The per-module isolation tests each sweep the addresses of their own
 * phase. This test does it for every academy address at once, so an
 * address added later without its own isolation test is still covered:
 *
 * - academy A's owner (every permission, recent password confirmation)
 *   calls every academy-host route that takes a parameter, on A's host,
 *   with academy B's real record ids, read from the database in B's scope;
 * - nested routes are also tried with A's own parent and B's child;
 * - the only acceptable answers are 403 and 404, the body never contains
 *   the B id that was sent, and none of B's rows changes.
 *
 * A route parameter with no mapping below fails the test, so a new
 * parameter name cannot slip past the sweep.
 */
class CrossTenantWebSweepTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesPayments, CreatesTenants, RefreshDatabase;

    /**
     * Route parameter => tenant tables whose ids it may hold. Every id of
     * every listed table in B is tried.
     */
    private const array ID_PARAMS = [
        'announcement' => ['announcements'],
        'answer' => ['attempt_answers'],
        'assessment' => ['assessments'],
        'assignment' => ['membership_roles'],
        'attempt' => ['attempts'],
        'bank' => ['question_banks'],
        'branch' => ['branches'],
        'bundle' => ['bundles'],
        'child' => ['memberships'],
        'class' => ['class_groups'],
        'coupon' => ['coupons'],
        'course' => ['courses'],
        'delivery' => ['webhook_deliveries'],
        'department' => ['departments'],
        'device' => ['student_devices'],
        'domain' => ['tenant_domains'],
        'endpoint' => ['webhook_endpoints'],
        'enrollment' => ['enrollments'],
        'file' => ['files', 'library_files'],
        'grant' => ['support_access_grants'],
        'help' => ['help_requests'],
        'id' => ['course_categories', 'subjects'],
        'instructor' => ['course_instructors', 'memberships'],
        'invitation' => ['academy_invitations'],
        'invoice' => ['saas_invoices'],
        'issue' => ['payment_reconciliation_issues'],
        'lesson' => ['lessons'],
        'link' => ['guardian_links', 'marketing_links'],
        'member' => ['class_group_members', 'memberships'],
        'membership' => ['memberships'],
        'notification' => ['notifications'],
        'order' => ['orders'],
        'post' => ['library_posts'],
        'profile' => ['teacher_profiles'],
        'question' => ['questions', 'lesson_questions'],
        'receipt' => ['payment_receipts'],
        'refund' => ['refunds'],
        'result' => ['placement_results'],
        'resource' => ['lesson_resources'],
        'review' => ['course_reviews'],
        'role' => ['roles'],
        'section' => ['course_sections'],
        'session' => ['live_sessions', 'class_sessions'],
        'student' => ['memberships', 'student_profiles'],
        'teacher' => ['teacher_profiles', 'memberships'],
        'template' => ['certificate_templates'],
        'ticket' => ['support_tickets'],
    ];

    /** Parameters that are not record ids: a fixed, valid-looking value. */
    private const array VALUE_PARAMS = [
        'kind' => null,      // first value the route allows
        'locale' => 'en',
        'provider' => 'paymob',
        'token' => null,     // random
        'serial' => null,    // B's certificate serial, else random
        'slug' => null,      // B's course and bundle slugs
        'code' => null,      // B's placement test code
        'addon' => null,     // M3een's add-on catalogue (not academy data)
        'draft' => null,     // index of an AI question draft in the session
    ];

    private Tenant $a;

    private Tenant $b;

    private User $ownerA;

    public function test_every_academy_address_refuses_another_academys_records(): void
    {
        $this->a = $this->onPlan($this->academy('alpha'), 'business');
        $this->b = $this->onPlan($this->academy('bravo'), 'business');
        $this->ownerA = $this->ownerOf($this->a);

        $this->seed_($this->a);
        $this->seed_($this->b);

        $bIds = $this->harvest($this->b);
        $aIds = $this->harvest($this->a);
        $before = $this->fingerprint($this->b);

        $checked = 0;
        $withRealIds = 0;
        $failures = [];

        /** @var Route $route */
        foreach (RouteFacade::getRoutes() as $route) {
            // /api/v1 is swept with a real API token by CrossTenantApiTest.
            if (str_starts_with($route->uri(), 'api/') || ! in_array('zone:tenant', $route->gatherMiddleware(), true) || $this->onlyFixedValues($route)) {
                continue;
            }

            foreach ($this->variants($route, $bIds, $aIds) as [$values, $sentB]) {
                $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $values[$m[1]], $route->uri());

                foreach ($route->methods() as $method) {
                    if ($method === 'HEAD') {
                        continue;
                    }

                    $response = $this->withoutMiddleware(ThrottleRequests::class)
                        ->actingAs($this->ownerA)
                        ->withSession(['auth.password_confirmed_at' => time()])
                        ->call($method, $this->host($this->a, '/'.$uri), $this->body(), [], [], ['HTTP_ACCEPT' => 'text/html']);

                    $status = $response->status();
                    $checked++;
                    $withRealIds += $sentB === [] ? 0 : 1;

                    // A short link that is not found sends the visitor to the
                    // academy's own home page (phase 8, by design).
                    $toOwnHome = $route->uri() === 'go/{slug}' && $status === 302
                        && rtrim((string) $response->headers->get('Location'), '/') === rtrim($this->host($this->a, '/'), '/');

                    if (! $toOwnHome && ! in_array($status, [403, 404], true)) {
                        $bag = $status === 302 ? session('errors') : null;
                        $errors = $bag instanceof ViewErrorBag ? $bag->getBag('default')->keys() : array_keys((array) $bag);
                        $failures[] = "{$method} /{$uri} answered {$status}".($errors ? ' (validation: '.implode(', ', $errors).')' : '');

                        continue;
                    }

                    foreach ($sentB as $id) {
                        if (str_contains((string) $response->getContent(), $id)) {
                            $failures[] = "{$method} /{$uri} echoed academy B's id {$id}";
                        }
                    }
                }
            }
        }

        $this->assertSame([], $failures, "Cross-academy answers:\n".implode("\n", $failures));
        $this->assertGreaterThan(300, $checked, 'The sweep reached too few addresses.');
        $this->assertGreaterThan(300, $withRealIds, 'Too few requests carried a real record of academy B.');
        $this->assertSame($before, $this->fingerprint($this->b), "Academy B's data changed during the sweep.");
    }

    /**
     * Values to try for a route: every B candidate for each id parameter in
     * turn, and for nested routes A's own parent with B's last parameter.
     *
     * @param  array<string, array<string, list<string>>>  $bIds
     * @param  array<string, array<string, list<string>>>  $aIds
     * @return list<array{0: array<string, string>, 1: list<string>}>
     */
    private function variants(Route $route, array $bIds, array $aIds): array
    {
        $names = $route->parameterNames();
        $base = [];
        $candidates = [];

        foreach ($names as $name) {
            if (array_key_exists($name, self::VALUE_PARAMS)) {
                $base[$name] = $this->valueFor($route, $name, $bIds);

                continue;
            }

            $this->assertArrayHasKey($name, self::ID_PARAMS, "Route /{$route->uri()} has a parameter {{$name}} the sweep does not know. Map it in ID_PARAMS.");

            $candidates[$name] = [];
            foreach (self::ID_PARAMS[$name] as $table) {
                array_push($candidates[$name], ...($bIds[$table] ?? []));
            }
            $candidates[$name] = array_values(array_unique($candidates[$name])) ?: [(string) Str::uuid()];
            $base[$name] = $candidates[$name][0];
        }

        $variants = [[$base, array_values(array_intersect_key($base, $candidates))]];

        foreach ($candidates as $name => $ids) {
            foreach (array_slice($ids, 1, 4) as $id) {
                $values = [...$base, $name => $id];
                $variants[] = [$values, array_values(array_intersect_key($values, $candidates))];
            }
        }

        // A's own parent, B's child: the classic nested-route mistake.
        $idNames = array_keys($candidates);
        if (count($idNames) > 1) {
            $last = end($idNames);
            $values = $base;
            foreach ($idNames as $name) {
                if ($name === $last) {
                    continue;
                }
                $own = [];
                foreach (self::ID_PARAMS[$name] as $table) {
                    array_push($own, ...($aIds[$table] ?? []));
                }
                $values[$name] = $own[0] ?? $values[$name];
            }
            $variants[] = [$values, [$values[$last]]];
        }

        // Ids that are not B's (random fallbacks) are not "sent B ids".
        $allB = array_merge(...array_values(array_map(fn ($t) => $t, $bIds)) ?: [[]]);

        return array_map(fn ($v) => [$v[0], array_values(array_intersect($v[1], $allB))], $variants);
    }

    /**
     * Routes whose parameters are all fixed values (a gateway name, a
     * branding slot, M3een's add-on catalogue) address the academy's own
     * settings, not a record; there is no other academy's id to send.
     */
    private function onlyFixedValues(Route $route): bool
    {
        return array_diff($route->parameterNames(), ['kind', 'locale', 'provider', 'addon']) === [];
    }

    /** @param  array<string, array<string, list<string>>>  $bIds */
    private function valueFor(Route $route, string $name, array $bIds): string
    {
        $where = $route->wheres[$name] ?? null;

        return match ($name) {
            'kind' => is_string($where) ? explode('|', trim($where, '()'))[0] : 'subjects',
            'locale' => 'en',
            'provider' => is_string($where) ? explode('|', trim($where, '()'))[0] : 'paymob',
            'slug' => match ($route->uri()) {
                'go/{slug}' => $bIds['@go'][0] ?? 'no-such-link',
                'library/{slug}' => $bIds['@library'][0] ?? 'no-such-post',
                default => $bIds['@slug'][0] ?? 'no-such-slug',
            },
            'serial' => $bIds['@serial'][0] ?? Str::upper(Str::random(12)),
            'code' => $bIds['@code'][0] ?? 'nosuchcode',
            'addon' => (string) (DB::table('addons')->value('id') ?? Str::uuid()),
            'draft' => '0',
            default => Str::random(48),
        };
    }

    /** A body that passes most validation, so the lookup is what answers. */
    private function body(): array
    {
        return [
            'name' => ['en' => 'Overwritten', 'ar' => 'Overwritten'],
            'title' => 'Overwritten',
            'body' => 'Overwritten',
            'status' => 'published',
            'reason' => 'Overwritten by the sweep',
            'role' => 'teacher',
            'email' => 'sweep@example.com',
            'amount' => 1,
            'seconds' => 10,
            'hours' => 1,
            'suspended' => false,
            'is_active' => false,
        ];
    }

    /**
     * Every id of every tenant table in the academy, plus its slugs and
     * certificate serials.
     *
     * @return array<string, list<string>>
     */
    private function harvest(Tenant $tenant): array
    {
        return $this->inTenant($tenant, function () {
            $ids = [];
            $tables = array_unique(array_merge(...array_values(self::ID_PARAMS)));

            foreach ($tables as $table) {
                $ids[$table] = DB::table($table)->pluck('id')->map(fn ($id) => (string) $id)->all();
            }

            $ids['@slug'] = [...DB::table('courses')->pluck('slug')->all(), ...DB::table('bundles')->pluck('slug')->all()];
            $ids['@serial'] = DB::table('certificates')->pluck('serial')->all();
            $ids['@go'] = DB::table('marketing_links')->pluck('slug')->all();
            $ids['@library'] = DB::table('library_posts')->pluck('slug')->all();
            $ids['@code'] = DB::table('assessments')->whereNotNull('public_code')->pluck('public_code')->all();

            return $ids;
        });
    }

    /** A checksum of every tenant table's rows in the academy. */
    private function fingerprint(Tenant $tenant): string
    {
        return $this->inTenant($tenant, function () {
            $tables = DB::table('pg_policy')->join('pg_class', 'pg_class.oid', '=', 'pg_policy.polrelid')
                ->where('pg_policy.polname', 'tenant_isolation')
                ->where('pg_class.relkind', 'r')
                ->where('pg_class.relname', 'not like', 'audit_logs%')
                ->orderBy('pg_class.relname')->pluck('pg_class.relname');

            $sums = [];
            foreach ($tables as $table) {
                $sums[$table] = DB::selectOne("SELECT md5(coalesce(string_agg(t::text, '|' ORDER BY t::text), '')) AS h FROM \"{$table}\" t")->h;
            }

            return md5((string) json_encode($sums));
        });
    }

    /**
     * One or more rows in nearly every academy table: courses and lessons,
     * people and profiles, an exam attempt with a file answer, bundles,
     * certificates, classes, live sessions, notifications, a paid order
     * with a refund request and a reconciliation issue, a support ticket,
     * a support access request, a department, an invitation, a custom role,
     * and (phase 8) a coupon, a short link and an outgoing webhook with a delivery.
     */
    private function seed_(Tenant $tenant): void
    {
        $this->fakePaymob();
        Mail::fake();
        $account = $this->gatewayAccount($tenant);
        $owner = $this->ownerOf($tenant);
        $branch = $this->branch($tenant, ['name' => ['en' => 'Main']]);
        $course = $this->course($tenant, ['certificate_enabled' => true], 2);
        $student = $this->member($tenant, 'student');
        $enrollment = $this->enroll($tenant, $course, $student);
        $this->member($tenant, 'teacher');
        $exam = $this->exam($tenant, $course, [], ['file']);

        $this->course($tenant, ['slug' => 'paid-'.$tenant->slug, 'price_minor' => 20000, 'currency' => 'EGP'], 1);
        $buyer = User::factory()->create();
        $this->buy($tenant, $buyer, 'paid-'.$tenant->slug);
        $paid = $this->latestOrder($tenant);
        $this->paymobCallback($account, $this->paymobTransaction($paid, ['id' => random_int(70000000, 79999999)]))->assertOk();
        $this->actingAs($buyer)->post($this->host($tenant, "/orders/{$paid->id}/refund"), ['reason' => 'Refund please']);
        $staff = User::factory()->create();

        $this->inTenant($tenant, function () use ($tenant, $owner, $branch, $course, $student, $enrollment, $exam, $paid, $staff) {
            app(TenantContext::class)->set($tenant);
            $ownerId = $this->membershipOf($tenant, $owner)->id;
            $member = $this->membershipOf($tenant, $student)->id;

            app(PaymentRecorder::class)->issue($paid->fresh(), 'amount_mismatch', '20000', '19000', 'x');

            $fileQuestion = Question::query()->whereIn('id', $exam->items()->select('question_id'))->where('type', 'file')->firstOrFail();
            $attempt = Attempt::query()->create(['assessment_id' => $exam->id, 'student_membership_id' => $member, 'number' => 1, 'started_at' => now(), 'layout' => [], 'status' => 'graded', 'score' => 1, 'max_score' => 1]);
            $file = StoredFile::query()->create(['disk' => 'local', 'storage_key' => "tenants/{$tenant->id}/answer_file/x.pdf", 'purpose' => 'answer_file', 'mime' => 'application/pdf', 'size_bytes' => 1]);
            AttemptAnswer::query()->create(['attempt_id' => $attempt->id, 'question_id' => $fileQuestion->id, 'points' => 3, 'file_id' => $file->id]);

            // Phase 2: an open placement test with a band and a result.
            $placement = Assessment::query()->create(['course_id' => $course->id, 'title' => 'Placement', 'type' => 'placement', 'status' => 'published']);
            $placement->forceFill(['public_code' => substr(str_pad($tenant->slug, 6, 'x'), 0, 6).'code'])->save();
            AssessmentQuestion::query()->create(['course_id' => $course->id, 'assessment_id' => $placement->id, 'question_id' => $exam->items()->value('question_id'), 'position' => 0]);
            $band = PlacementBand::query()->create(['assessment_id' => $placement->id, 'min_percent' => 0, 'label' => 'All']);
            PlacementResult::query()->create(['assessment_id' => $placement->id, 'membership_id' => $member, 'band_id' => $band->id, 'score' => 1, 'max_score' => 1, 'percent' => 100, 'answers' => []]);
            CourseReview::query()->create(['course_id' => $course->id, 'student_membership_id' => $member, 'rating' => 4, 'body' => 'Good']);
            $asked = LessonQuestion::query()->create(['course_id' => $course->id, 'lesson_id' => $course->lessons()->value('id'), 'author_membership_id' => $member, 'body' => 'Why?']);
            LessonAnswer::query()->create(['question_id' => $asked->id, 'author_membership_id' => $ownerId, 'body' => 'Because.', 'by_staff' => true]);
            $help = HelpRequest::query()->create(['reference' => 'H-'.strtoupper(substr($tenant->slug, 0, 6)), 'membership_id' => $member, 'name' => 'S', 'email' => 's@example.com', 'category' => 'other', 'subject' => 'Help', 'token_hashes' => hash('sha256', $tenant->id), 'last_message_at' => now()]);
            HelpRequestMessage::query()->create(['help_request_id' => $help->id, 'author_membership_id' => $member, 'body' => 'Please help']);
            $post = LibraryPost::query()->create(['kind' => 'resource', 'slug' => 'guide-'.$tenant->slug, 'title' => 'Guide', 'status' => 'published', 'published_at' => now(), 'files_for' => 'members']);
            $postFile = StoredFile::query()->create(['disk' => 'local', 'storage_key' => "tenants/{$tenant->id}/library_file/x.pdf", 'purpose' => 'library_file', 'mime' => 'application/pdf', 'size_bytes' => 1]);
            LibraryFile::query()->create(['post_id' => $post->id, 'file_id' => $postFile->id, 'title' => 'Guide PDF']);

            $receiptFile = StoredFile::query()->create(['disk' => 'local', 'storage_key' => "tenants/{$tenant->id}/payment_receipt/x.png", 'purpose' => 'payment_receipt', 'mime' => 'image/png', 'size_bytes' => 1]);
            PaymentReceipt::query()->create(['order_id' => $paid->id, 'file_id' => $receiptFile->id, 'method' => 'wallet', 'status' => PaymentReceipt::REJECTED, 'rejection_reason' => 'Unreadable']);

            $photo = StoredFile::query()->create(['disk' => 'local', 'storage_key' => "tenants/{$tenant->id}/teacher_photo/x.png", 'purpose' => 'teacher_photo', 'mime' => 'image/png', 'size_bytes' => 1]);
            TeacherProfile::query()->create(['membership_id' => $ownerId, 'headline' => 'Teacher', 'is_public' => true, 'photo_file_id' => $photo->id]);
            StudentProfile::query()->create(['membership_id' => $member, 'grade' => '5']);
            StudentDevice::query()->create(['membership_id' => $member, 'token_hash' => hash('sha256', $tenant->id), 'label' => 'Chrome · Android', 'first_seen_at' => now(), 'last_seen_at' => now()]);
            $bundle = Bundle::query()->create(['title' => 'Pack', 'slug' => 'pack-'.$tenant->slug, 'status' => 'published', 'published_at' => now()]);
            BundleItem::query()->create(['bundle_id' => $bundle->id, 'course_id' => $course->id]);
            $template = CertificateTemplate::query()->create(['name' => 'T', 'heading' => 'T', 'body' => 'T', 'is_default' => true]);
            Certificate::query()->create(['enrollment_id' => $enrollment->id, 'student_membership_id' => $member, 'course_id' => $course->id, 'template_id' => $template->id, 'serial' => strtoupper(substr($tenant->slug, 0, 4)).'-SWEP-0001', 'student_name' => 'S', 'course_title' => 'C', 'issued_at' => now()]);
            $class = ClassGroup::query()->create(['name' => 'Class', 'course_id' => $course->id, 'teacher_membership_id' => $ownerId]);
            ClassGroupMember::query()->create(['class_group_id' => $class->id, 'student_membership_id' => $member]);
            ClassSession::query()->create(['class_group_id' => $class->id, 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
            GuardianLink::query()->create(['parent_membership_id' => $ownerId, 'student_membership_id' => $member, 'verified_at' => now()]);

            LiveSession::query()->create([
                'title' => 'Live', 'course_id' => $course->id, 'starts_at' => now()->addDay(), 'duration_minutes' => 30,
                'provider' => 'zoom', 'provider_meeting_id' => (string) random_int(100000000, 999999999), 'join_url' => 'https://zoom.us/j/1',
            ]);
            $announcement = Announcement::query()->create(['audience' => 'academy', 'author_membership_id' => $ownerId, 'title' => 'A', 'body' => 'A', 'published_at' => now()]);
            Notification::query()->create(['membership_id' => $ownerId, 'type' => 'announcement', 'data' => ['title' => 'A', 'announcement' => $announcement->id], 'url' => '/announcements/'.$announcement->id]);

            app(SupportTickets::class)->open($owner, ['subject' => 'Help', 'category' => 'other', 'priority' => 'normal', 'body' => 'Body']);
            SupportAccessGrant::query()->create(['requested_by' => $staff->id, 'reason' => 'Looking into a ticket', 'hours' => 2, 'status' => SupportAccessGrant::REQUESTED]);
            $branch->departments()->create(['name' => ['en' => 'Dept']]);
            app(Invitations::class)->invite($this->membershipOf($tenant, $owner), 'invitee-'.$tenant->slug.'@example.com', 'teacher', $branch->id, null);
            Role::query()->create(['key' => 'custom_'.$tenant->slug, 'name' => ['en' => 'Custom'], 'is_system' => false]);
            CourseCategory::query()->create(['name' => 'Category', 'slug' => 'cat-'.$tenant->slug]);

            // Phase 8: a coupon and an outgoing webhook with one delivery.
            Coupon::query()->create(['code' => strtoupper($tenant->slug).'10', 'kind' => 'percent', 'value' => 10]);
            $endpoint = WebhookEndpoint::query()->create(['url' => 'https://hooks.example.com/'.$tenant->slug, 'events' => ['order.paid'], 'secret_enc' => 'whsec-'.$tenant->slug]);
            MarketingLink::query()->create(['slug' => 'promo-'.$tenant->slug, 'name' => 'Promo', 'target' => 'home']);
            WebhookDelivery::query()->create(['endpoint_id' => $endpoint->id, 'event' => 'order.paid', 'payload' => ['x' => 1]]);
        });
    }
}
