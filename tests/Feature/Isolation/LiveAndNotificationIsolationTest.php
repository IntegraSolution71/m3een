<?php

namespace Tests\Feature\Isolation;

use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Courses\Models\Course;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Models\LiveSessionAttendee;
use App\Modules\Live\Zoom\ZoomSignature;
use App\Modules\Notifications\Models\Announcement;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for every phase 4 part 4 table: Zoom connections,
 * live sessions, attendees, announcements, notifications and email
 * preferences. Row-level security hides other academies' rows, composite
 * keys refuse cross-academy references, every address answers 404 for
 * another academy's ids, and one academy's Zoom cannot touch another's
 * sessions.
 */
class LiveAndNotificationIsolationTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private const array TABLES = [
        'integration_accounts', 'live_sessions', 'live_session_attendees',
        'announcements', 'notifications', 'notification_preferences',
    ];

    private Tenant $a;

    private Tenant $b;

    private Course $courseA;

    /** @var array<string, string> ids of academy B's records */
    private array $bIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');
        $this->courseA = $this->course($this->a, [], 1);
        $this->bIds = $this->seedB();
    }

    public function test_the_new_tables_are_tenant_tables_with_forced_row_level_security(): void
    {
        foreach (self::TABLES as $table) {
            $row = DB::selectOne(<<<'SQL'
                SELECT c.relrowsecurity AS rls, c.relforcerowsecurity AS forced,
                       EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'tenant_isolation') AS policy
                FROM pg_class c WHERE c.relname = ?
            SQL, [$table]);

            $this->assertNotNull($row, "{$table} is missing.");
            $this->assertTrue($row->rls && $row->forced && $row->policy, "{$table} is not protected by row-level security.");
        }
    }

    public function test_row_level_security_hides_every_row_of_another_academy(): void
    {
        foreach (self::TABLES as $table) {
            $inB = $this->inTenant($this->b, fn () => DB::table($table)->count());
            $seenFromA = $this->inTenant($this->a, fn () => DB::table($table)->where('tenant_id', $this->b->id)->count());

            $this->assertGreaterThan(0, $inB, "The setup created no {$table} row in B.");
            $this->assertSame(0, $seenFromA, "{$table}: academy A can read B's rows.");
        }
    }

    public function test_composite_keys_refuse_every_cross_academy_reference(): void
    {
        $b = $this->bIds;
        $course = $this->courseA;
        [$aSession, $aClass, $aMember] = $this->inTenant($this->a, function () use ($course) {
            $member = $this->membershipOf($this->a, $this->ownerOf($this->a))->id;
            $class = ClassGroup::query()->create(['name' => 'A']);

            return [
                LiveSession::query()->create(['title' => 'A', 'course_id' => $course->id, 'starts_at' => now(), 'duration_minutes' => 30, 'provider' => 'link']),
                $class,
                $member,
            ];
        });
        $session = fn (array $extra) => fn () => LiveSession::query()->create(['title' => 'x', 'starts_at' => now(), 'duration_minutes' => 30, 'provider' => 'link', ...$extra]);

        $attempts = [
            'session for B course' => $session(['course_id' => $b['course']]),
            'session for B class' => $session(['class_group_id' => $b['class']]),
            'session on B class meeting' => $session(['class_group_id' => $aClass->id, 'class_session_id' => $b['class_session']]),
            'session hosted by B member' => $session(['course_id' => $course->id, 'host_membership_id' => $b['member']]),
            'attendee of B session' => fn () => LiveSessionAttendee::query()->create(['live_session_id' => $b['session'], 'participant_key' => 'x']),
            'B member attending A session' => fn () => LiveSessionAttendee::query()->create(['live_session_id' => $aSession->id, 'membership_id' => $b['member'], 'participant_key' => 'y']),
            'announcement to B course' => fn () => Announcement::query()->create(['audience' => 'course', 'course_id' => $b['course'], 'title' => 'x', 'body' => 'x']),
            'announcement to B class' => fn () => Announcement::query()->create(['audience' => 'class', 'class_group_id' => $b['class'], 'title' => 'x', 'body' => 'x']),
            'announcement by B member' => fn () => Announcement::query()->create(['audience' => 'academy', 'author_membership_id' => $b['member'], 'title' => 'x', 'body' => 'x']),
            'notification for B member' => fn () => Notification::query()->create(['membership_id' => $b['member'], 'type' => 'announcement', 'data' => []]),
            'preferences of B member' => fn () => NotificationPreference::query()->create(['membership_id' => $b['member']]),
            'zoom connected by B member' => fn () => IntegrationAccount::query()->create(['provider' => 'zoom', 'credentials_enc' => ['account_id' => 'a', 'client_id' => 'b', 'client_secret' => 'c'], 'connected_by' => $b['member']]),
            'class meeting linked to B session' => fn () => ClassSession::query()->whereKey(
                ClassSession::query()->create(['class_group_id' => $aClass->id, 'starts_at' => now(), 'ends_at' => now()->addHour()])->id
            )->update(['live_session_id' => $b['session']]),
        ];

        foreach ($attempts as $what => $write) {
            try {
                $this->inTenant($this->a, $write);
                $this->fail("Accepted a cross-academy reference: {$what}.");
            } catch (QueryException $e) {
                $this->assertSame('23503', $e->getCode(), "{$what}: ".$e->getMessage());
            }
        }

        $this->assertNotNull($aMember);
    }

    public function test_every_new_address_answers_404_for_another_academys_ids(): void
    {
        $owner = $this->ownerOf($this->a);
        $b = $this->bIds;
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (! preg_match('#^(manage/)?(live|announcements|notifications)/\{#', $uri)) {
                continue;
            }

            $path = strtr($uri, [
                '{session}' => $b['session'],
                '{announcement}' => $b['announcement'],
                '{notification}' => $b['notification'],
            ]);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->actingAs($owner)->call($method, $this->host($this->a, '/'.$path), ['title' => 'x', 'starts_at' => now()->toIso8601String(), 'duration_minutes' => 30]);
                $this->assertSame(404, $response->status(), "{$method} /{$path} answered {$response->status()} for another academy's record.");
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(9, $checked);
    }

    public function test_one_academys_zoom_webhook_cannot_touch_another_academys_sessions(): void
    {
        // A's own Zoom app, with a valid signature, names B's meeting id.
        $aAccount = $this->inTenant($this->a, fn () => IntegrationAccount::query()->create([
            'provider' => 'zoom', 'status' => 'active', 'webhook_secret_enc' => 'a-secret',
            'credentials_enc' => ['account_id' => 'a', 'client_id' => 'b', 'client_secret' => 'c'],
        ]));
        $body = (string) json_encode(['event' => 'meeting.ended', 'payload' => ['object' => ['id' => '555000111']]]);
        $timestamp = (string) time();

        $this->call('POST', $this->central("/webhooks/zoom/{$aAccount->id}"), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ZM_REQUEST_TIMESTAMP' => $timestamp,
            'HTTP_X_ZM_SIGNATURE' => ZoomSignature::sign('a-secret', $timestamp, $body),
        ], $body)->assertNoContent();
        $this->assertSame('scheduled', $this->inTenant($this->b, fn () => LiveSession::query()->whereKey($this->bIds['session'])->value('status')));

        // B's account address with A's secret is refused.
        $this->call('POST', $this->central("/webhooks/zoom/{$this->bIds['integration']}"), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ZM_REQUEST_TIMESTAMP' => $timestamp,
            'HTTP_X_ZM_SIGNATURE' => ZoomSignature::sign('a-secret', $timestamp, $body),
        ], $body)->assertUnauthorized();

        // The webhook only exists on app.m3een.io, not on an academy's host.
        $this->call('POST', $this->host($this->a, "/webhooks/zoom/{$aAccount->id}"), [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertNotFound();
    }

    public function test_a_person_in_both_academies_sees_only_this_academys_notifications(): void
    {
        $person = $this->ownerOf($this->b);
        $this->member($this->a, 'student', $person);

        $this->actingAs($person)->get($this->host($this->a, '/notifications'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('notifications', 0)->where('unreadNotifications', 0));
        $this->get($this->host($this->b, '/notifications'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('notifications', 1)->where('unreadNotifications', 1));
        $this->get($this->host($this->a, '/live'))->assertOk()->assertInertia(fn ($p) => $p->has('upcoming', 0));
    }

    /** @return array<string, string> */
    private function seedB(): array
    {
        $b = $this->b;
        $course = $this->course($b, ['slug' => 'b-course'], 1);
        $owner = $this->ownerOf($b);
        $student = $this->member($b, 'student');
        $this->enroll($b, $course, $student);

        return $this->inTenant($b, function () use ($b, $course, $owner, $student) {
            $member = $this->membershipOf($b, $owner)->id;
            $studentId = $this->membershipOf($b, $student)->id;
            $class = ClassGroup::query()->create(['name' => 'B class', 'course_id' => $course->id]);
            $classSession = ClassSession::query()->create(['class_group_id' => $class->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
            $integration = IntegrationAccount::query()->create([
                'provider' => 'zoom', 'status' => 'active', 'webhook_secret_enc' => 'b-secret',
                'credentials_enc' => ['account_id' => 'a', 'client_id' => 'b', 'client_secret' => 'c'],
            ]);
            $session = LiveSession::query()->create([
                'title' => 'B session', 'course_id' => $course->id, 'starts_at' => now()->addDay(), 'duration_minutes' => 30,
                'provider' => 'zoom', 'provider_meeting_id' => '555000111', 'join_url' => 'https://zoom.us/j/555000111',
            ]);
            LiveSessionAttendee::query()->create(['live_session_id' => $session->id, 'membership_id' => $studentId, 'participant_key' => $studentId]);
            $announcement = Announcement::query()->create(['audience' => 'academy', 'author_membership_id' => $studentId, 'title' => 'B', 'body' => 'B', 'published_at' => now()]);
            $notification = Notification::query()->create(['membership_id' => $member, 'type' => 'announcement', 'data' => ['title' => 'B', 'announcement' => $announcement->id], 'url' => '/announcements/'.$announcement->id]);
            NotificationPreference::query()->create(['membership_id' => $member]);

            return [
                'member' => $member,
                'course' => $course->id,
                'class' => $class->id,
                'class_session' => $classSession->id,
                'integration' => $integration->id,
                'session' => $session->id,
                'announcement' => $announcement->id,
                'notification' => $notification->id,
            ];
        });
    }
}
