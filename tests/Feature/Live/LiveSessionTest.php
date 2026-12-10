<?php

namespace Tests\Feature\Live;

use App\Models\User;
use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Models\LiveSessionAttendee;
use App\Modules\Live\Zoom\ZoomSignature;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Connecting an academy's Zoom, scheduling, changing, cancelling and
 * joining live sessions, Zoom's signed webhooks (attendance and
 * recordings), and the reminder an hour before.
 */
class LiveSessionTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private const string SECRET = 'zoom-webhook-secret';

    /** @var list<array{method: string, url: string}> */
    private array $zoomCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakeZoom();
    }

    public function test_an_owner_connects_zoom_and_the_secrets_never_reach_the_browser(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/integrations/zoom'), [
                'account_id' => 'acc_123',
                'client_id' => 'client_abc',
                'client_secret' => 'very-secret-value',
                'webhook_secret' => 'hook-secret-value',
            ])->assertRedirect()->assertSessionHas('status', 'zoom-connected');

        $account = $this->inTenant($a, fn () => IntegrationAccount::query()->sole());
        $this->assertSame('active', $account->status);
        $this->assertSame('teacher@academy.test', $account->external_account_email);
        $this->assertSame('very-secret-value', $account->credentials_enc['client_secret']);

        // Stored encrypted, and never sent to the page.
        $raw = $this->inTenant($a, fn () => \DB::table('integration_accounts')->value('credentials_enc'));
        $this->assertStringNotContainsString('very-secret-value', $raw);
        $page = $this->get($this->host($a, '/manage/integrations'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('manage/integrations')
                ->where('zoom.status', 'active')
                ->where('zoom.has_webhook_secret', true)
                ->missing('zoom.client_secret')
                ->where('zoom.webhook_url', fn ($url) => str_ends_with($url, '/webhooks/zoom/'.$account->id)));
        $this->assertStringNotContainsString('very-secret-value', $page->getContent());
        $this->assertStringNotContainsString('hook-secret-value', $page->getContent());

        // Editing without a secret keeps the stored one.
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/integrations/zoom'), ['account_id' => 'acc_123', 'client_id' => 'client_abc'])
            ->assertSessionHasNoErrors();
        $this->assertSame('very-secret-value', $this->inTenant($a, fn () => IntegrationAccount::query()->sole()->credentials_enc['client_secret']));

        // Wrong credentials: kept, but marked as failing with Zoom's reason.
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($a, '/manage/integrations/zoom'), ['account_id' => 'acc_123', 'client_id' => 'bad_client', 'client_secret' => 'wrong'])
            ->assertSessionHas('status', 'zoom-failed');
        $account = $this->inTenant($a, fn () => IntegrationAccount::query()->sole());
        $this->assertSame('failed', $account->status);
        $this->assertSame('Invalid client_id or client_secret', $account->last_error);

        // A teacher may not touch the academy's Zoom.
        $this->actingAs($this->member($a, 'teacher'))->get($this->host($a, '/manage/integrations'))->assertForbidden();

        $this->actingAs($owner)->delete($this->host($a, '/manage/integrations/zoom'))->assertRedirect();
        $this->assertSame(0, $this->inTenant($a, fn () => IntegrationAccount::query()->count()));
    }

    public function test_a_teacher_schedules_a_zoom_session_and_enrolled_students_are_told_and_can_join(): void
    {
        $a = $this->academy('alpha');
        $this->connectZoom($a);
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $teacher);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $outsider = $this->member($a, 'student');
        $startsAt = now()->addDay()->setTime(18, 0);

        $this->actingAs($teacher)->post($this->host($a, '/manage/live'), [
            'audience' => 'course',
            'course_id' => $course->id,
            'provider' => 'zoom',
            'title' => 'مراجعة الوحدة الأولى',
            'starts_at' => $startsAt->toIso8601String(),
            'duration_minutes' => 60,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $session = $this->inTenant($a, fn () => LiveSession::query()->sole());
        $this->assertSame('987654321', $session->provider_meeting_id);
        $this->assertSame('https://zoom.us/j/987654321?pwd=abc', $session->join_url);
        $this->assertSame('abc', $session->passcode_enc);
        $this->assertSame($this->membershipOf($a, $teacher)->id, $session->host_membership_id);
        $this->assertTrue($this->zoomWasCalled('POST', '/v2/users/me/meetings'));

        // The enrolled student is told, in the app and by email; nobody else.
        $note = $this->inTenant($a, fn () => Notification::query()->sole());
        $this->assertSame($this->membershipOf($a, $student)->id, $note->membership_id);
        $this->assertSame('live_scheduled', $note->type);
        $this->assertSame('/live/'.$session->id, $note->url);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($student->email));
        Mail::assertSent(NotificationMail::class, 1);

        // Before it opens: listed, but no link or passcode yet.
        $this->actingAs($student)->get($this->host($a, '/live'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('live/index')->has('upcoming', 1)->where('upcoming.0.joinable', false));
        $this->get($this->host($a, "/live/{$session->id}"))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('live/show')->where('session.passcode', null));
        $this->get($this->host($a, "/live/{$session->id}/join"))->assertRedirect("/live/{$session->id}");

        // Fifteen minutes before: the student joins, and it is remembered.
        $this->travelTo($startsAt->copy()->subMinutes(10));
        $this->get($this->host($a, "/live/{$session->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('session.joinable', true)->where('session.passcode', 'abc'));
        $this->get($this->host($a, "/live/{$session->id}/join"))->assertRedirect('https://zoom.us/j/987654321?pwd=abc');
        $this->assertNotNull($this->inTenant($a, fn () => LiveSessionAttendee::query()->sole()->clicked_join_at));

        // A student of the academy who is not in the course is not invited.
        $this->actingAs($outsider)->get($this->host($a, "/live/{$session->id}/join"))->assertForbidden();
        $this->get($this->host($a, '/live'))->assertInertia(fn (AssertableInertia $p) => $p->has('upcoming', 0));

        // The host gets a fresh start link from Zoom each time.
        $this->actingAs($teacher)->get($this->host($a, "/manage/live/{$session->id}/start"))
            ->assertRedirect('https://zoom.us/s/987654321?zak=fresh');
    }

    public function test_changing_and_cancelling_updates_zoom_and_tells_the_students(): void
    {
        [$a, $teacher, $student, $session] = $this->scheduledZoomSession();
        $newTime = $session->starts_at->addDays(2);

        $this->actingAs($teacher)->put($this->host($a, "/manage/live/{$session->id}"), [
            'title' => $session->title,
            'starts_at' => $newTime->toIso8601String(),
            'duration_minutes' => 90,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->zoomWasCalled('PATCH', '/v2/meetings/987654321'));
        $this->assertSame(['live_changed', 'live_scheduled'], $this->typesFor($a, $student));

        // Only the title changed: Zoom is updated, students are not bothered.
        $this->put($this->host($a, "/manage/live/{$session->id}"), [
            'title' => 'New title',
            'starts_at' => $newTime->toIso8601String(),
            'duration_minutes' => 90,
        ])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->typesFor($a, $student));

        $this->delete($this->host($a, "/manage/live/{$session->id}"))->assertRedirect();
        $this->assertTrue($this->zoomWasCalled('DELETE', '/v2/meetings/987654321'));
        $this->assertSame('cancelled', $this->inTenant($a, fn () => $session->fresh()->status));
        $this->assertSame(['live_cancelled', 'live_changed', 'live_scheduled'], $this->typesFor($a, $student));

        // A cancelled session cannot be started or joined.
        $this->get($this->host($a, "/manage/live/{$session->id}/start"))->assertSessionHasErrors('session');
        $this->actingAs($student)->get($this->host($a, "/live/{$session->id}/join"))->assertRedirect("/live/{$session->id}");
    }

    public function test_when_zoom_refuses_nothing_is_saved(): void
    {
        $a = $this->academy('alpha');
        $this->connectZoom($a);
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $teacher);

        $this->actingAs($teacher)->post($this->host($a, '/manage/live'), [
            'audience' => 'course',
            'course_id' => $course->id,
            'provider' => 'zoom',
            'title' => 'FAIL',
            'starts_at' => now()->addDay()->toIso8601String(),
            'duration_minutes' => 60,
        ])->assertSessionHasErrors('provider');
        $this->assertSame(0, $this->inTenant($a, fn () => LiveSession::query()->count()));

        // Without a Zoom connection only link meetings are possible.
        $b = $this->academy('bravo');
        $bTeacher = $this->member($b, 'teacher');
        $bCourse = $this->course($b, [], 1, $bTeacher);
        $this->actingAs($bTeacher)->post($this->host($b, '/manage/live'), [
            'audience' => 'course', 'course_id' => $bCourse->id, 'provider' => 'zoom',
            'title' => 'x', 'starts_at' => now()->addDay()->toIso8601String(), 'duration_minutes' => 60,
        ])->assertSessionHasErrors('provider');
    }

    public function test_a_teacher_cannot_schedule_for_someone_elses_course_or_class(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $other = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $other);
        [$class] = $this->classWithSession($a, $other);

        $this->actingAs($teacher)->post($this->host($a, '/manage/live'), $this->linkSession(['audience' => 'course', 'course_id' => $course->id]))->assertForbidden();
        $this->post($this->host($a, '/manage/live'), $this->linkSession(['audience' => 'class', 'class_group_id' => $class->id]))->assertForbidden();

        $session = $this->inTenant($a, fn () => LiveSession::query()->create([
            'title' => 'x', 'course_id' => $course->id, 'starts_at' => now()->addDay(), 'duration_minutes' => 30,
            'provider' => 'link', 'join_url' => 'https://meet.example.com/x', 'host_membership_id' => $this->membershipOf($a, $other)->id,
        ]));
        $this->get($this->host($a, "/manage/live/{$session->id}"))->assertForbidden();
        $this->delete($this->host($a, "/manage/live/{$session->id}"))->assertForbidden();
        $this->get($this->host($a, '/manage/live'))->assertInertia(fn (AssertableInertia $p) => $p->has('sessions', 0));

        // Support staff see every session, read-only.
        $this->actingAs($this->member($a, 'support_staff'))->get($this->host($a, "/manage/live/{$session->id}"))
            ->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('canManage', false));

        // A student cannot manage at all.
        $this->actingAs($this->member($a, 'student'))->get($this->host($a, '/manage/live'))->assertForbidden();
    }

    public function test_zoom_webhooks_are_verified_and_fill_in_class_attendance(): void
    {
        $a = $this->academy('alpha');
        $account = $this->connectZoom($a);
        $teacher = $this->member($a, 'teacher');
        $onTime = $this->member($a, 'student');
        $late = $this->member($a, 'student');
        $absent = $this->member($a, 'student');
        $excused = $this->member($a, 'student');
        [$class, $meeting] = $this->classWithSession($a, $teacher, [$onTime, $late, $absent, $excused]);
        $startsAt = now()->addDay()->setTime(17, 0)->startOfMinute();

        $this->actingAs($teacher)->post($this->host($a, '/manage/live'), [
            'audience' => 'class',
            'class_group_id' => $class->id,
            'class_session_id' => $meeting->id,
            'provider' => 'zoom',
            'title' => 'Fractions',
            'starts_at' => $startsAt->toIso8601String(),
            'duration_minutes' => 60,
        ])->assertSessionHasNoErrors();
        $session = $this->inTenant($a, fn () => LiveSession::query()->sole());
        $this->assertSame($session->id, $this->inTenant($a, fn () => $meeting->fresh()->live_session_id));

        // The teacher excused one student by hand before the class.
        $this->put($this->host($a, "/manage/classes/{$class->id}/sessions/{$meeting->id}"), ['marks' => [
            ['membership_id' => $this->membershipOf($a, $excused)->id, 'status' => 'excused'],
        ]])->assertSessionHasNoErrors();

        // Zoom's address check is answered with the HMAC of its token.
        $this->zoomHook($account, ['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => 'abc123']])
            ->assertOk()
            ->assertExactJson(['plainToken' => 'abc123', 'encryptedToken' => hash_hmac('sha256', 'abc123', self::SECRET)]);

        // Bad signatures, stale timestamps and unknown accounts are refused alike.
        $body = json_encode(['event' => 'meeting.started', 'payload' => ['object' => ['id' => '987654321']]]);
        $this->call('POST', $this->central("/webhooks/zoom/{$account->id}"), [], [], [], $this->zoomHeaders('wrong-secret', $body), $body)->assertUnauthorized();
        $this->call('POST', $this->central("/webhooks/zoom/{$account->id}"), [], [], [], $this->zoomHeaders(self::SECRET, $body, time() - 3600), $body)->assertUnauthorized();
        $this->call('POST', $this->central('/webhooks/zoom/'.fake()->uuid()), [], [], [], $this->zoomHeaders(self::SECRET, $body), $body)->assertUnauthorized();
        $this->assertSame('scheduled', $this->inTenant($a, fn () => $session->fresh()->status));

        $object = fn (array $extra = []) => ['object' => ['id' => 987654321, ...$extra]];
        $participant = fn (User $u, string $join, ?string $leave = null) => $object(['participant' => array_filter([
            'user_name' => $u->name, 'email' => strtoupper($u->email), 'join_time' => $join, 'leave_time' => $leave,
        ])]);
        $at = fn (int $minutes) => $startsAt->copy()->addMinutes($minutes)->utc()->format('Y-m-d\TH:i:s\Z');

        $this->zoomHook($account, ['event' => 'meeting.started', 'payload' => $object(['start_time' => $at(-2)])])->assertNoContent();
        $this->zoomHook($account, ['event' => 'meeting.participant_joined', 'payload' => $participant($onTime, $at(1))])->assertNoContent();
        $this->zoomHook($account, ['event' => 'meeting.participant_left', 'payload' => $participant($onTime, $at(1), $at(21))]);
        // The same events again (Zoom retries): nothing is counted twice.
        $this->zoomHook($account, ['event' => 'meeting.participant_joined', 'payload' => $participant($onTime, $at(1))]);
        $this->zoomHook($account, ['event' => 'meeting.participant_left', 'payload' => $participant($onTime, $at(1), $at(21))]);
        // Back again until the end.
        $this->zoomHook($account, ['event' => 'meeting.participant_joined', 'payload' => $participant($onTime, $at(30))]);
        $this->zoomHook($account, ['event' => 'meeting.participant_joined', 'payload' => $participant($late, $at(25))]);
        $this->zoomHook($account, ['event' => 'meeting.participant_joined', 'payload' => $participant($excused, $at(0))]);
        $guest = ['object' => ['id' => 987654321, 'participant' => ['user_name' => 'Visitor', 'join_time' => $at(5)]]];
        $this->zoomHook($account, ['event' => 'meeting.participant_joined', 'payload' => $guest]);
        $this->assertSame('live', $this->inTenant($a, fn () => $session->fresh()->status));

        $this->zoomHook($account, ['event' => 'meeting.ended', 'payload' => $object(['end_time' => $at(60)])])->assertNoContent();

        $session = $this->inTenant($a, fn () => $session->fresh());
        $this->assertSame('ended', $session->status);
        $attendee = $this->inTenant($a, fn () => LiveSessionAttendee::query()->where('membership_id', $this->membershipOf($a, $onTime)->id)->sole());
        $this->assertSame(20 + 30, $attendee->minutes);
        $this->assertCount(2, $attendee->segments);
        $this->assertSame(1, $this->inTenant($a, fn () => LiveSessionAttendee::query()->whereNull('membership_id')->count()));

        $marks = $this->inTenant($a, fn () => AttendanceRecord::query()->where('class_session_id', $meeting->id)->get()->keyBy('student_membership_id'));
        $this->assertSame(['present', 'zoom'], [$marks[$this->membershipOf($a, $onTime)->id]->status, $marks[$this->membershipOf($a, $onTime)->id]->source]);
        $this->assertSame('late', $marks[$this->membershipOf($a, $late)->id]->status);
        $this->assertSame('absent', $marks[$this->membershipOf($a, $absent)->id]->status);
        // Marked by hand: left alone.
        $this->assertSame(['excused', 'manual'], [$marks[$this->membershipOf($a, $excused)->id]->status, $marks[$this->membershipOf($a, $excused)->id]->source]);

        // The ended event again changes nothing.
        $this->zoomHook($account, ['event' => 'meeting.ended', 'payload' => $object(['end_time' => $at(90)])]);
        $this->assertSame(50, $this->inTenant($a, fn () => $attendee->fresh()->minutes));

        // The recording: stored once, students told once.
        $recording = $object(['share_url' => 'https://zoom.us/rec/share/xyz', 'recording_play_passcode' => 'p4ss']);
        $this->zoomHook($account, ['event' => 'recording.completed', 'payload' => $recording])->assertNoContent();
        $this->zoomHook($account, ['event' => 'recording.completed', 'payload' => $recording]);
        $this->assertSame('https://zoom.us/rec/share/xyz', $this->inTenant($a, fn () => $session->fresh()->recording_url));
        $this->assertSame(['live_recording', 'live_scheduled'], $this->typesFor($a, $absent));

        $this->actingAs($absent)->get($this->host($a, "/live/{$session->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('session.recording_url', 'https://zoom.us/rec/share/xyz')->where('session.recording_passcode', 'p4ss'));
        $this->actingAs($teacher)->get($this->host($a, "/manage/live/{$session->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('attendees', 4)->where('invitedCount', 4));
    }

    public function test_a_link_session_for_a_class_runs_without_zoom(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $student = $this->member($a, 'student');
        [$class] = $this->classWithSession($a, $teacher, [$student]);

        $this->actingAs($teacher)->post($this->host($a, '/manage/live'), $this->linkSession(['audience' => 'class', 'class_group_id' => $class->id]))
            ->assertSessionHasNoErrors();
        $session = $this->inTenant($a, fn () => LiveSession::query()->sole());
        $this->assertSame('link', $session->provider);
        $this->assertSame([], $this->zoomCalls);
        $this->assertSame(['live_scheduled'], $this->typesFor($a, $student));

        // A plain http link is refused.
        $this->put($this->host($a, "/manage/live/{$session->id}"), ['title' => 'x', 'starts_at' => now()->addDay()->toIso8601String(), 'duration_minutes' => 30, 'join_url' => 'http://insecure.example.com'])
            ->assertSessionHasErrors('join_url');

        $this->get($this->host($a, "/manage/live/{$session->id}/start"))->assertRedirect('https://meet.example.com/abc-defg-hij');
        $this->assertSame('live', $this->inTenant($a, fn () => $session->fresh()->status));
        $this->post($this->host($a, "/manage/live/{$session->id}/end"))->assertRedirect();
        $this->assertSame('ended', $this->inTenant($a, fn () => $session->fresh()->status));
    }

    public function test_students_are_reminded_once_within_the_hour_before(): void
    {
        [$a, , $student, $session] = $this->scheduledZoomSession();
        $later = $this->inTenant($a, fn () => LiveSession::query()->create([
            'title' => 'Later', 'course_id' => $session->course_id, 'starts_at' => now()->addHours(5),
            'duration_minutes' => 30, 'provider' => 'link', 'join_url' => 'https://meet.example.com/x',
        ]));

        // The due list is computed by the database clock.
        $this->inTenant($a, fn () => $session->forceFill(['starts_at' => now()->addMinutes(50)])->save());
        $this->artisan('m3een:live-reminders')->assertSuccessful();
        $this->artisan('m3een:live-reminders')->assertSuccessful();

        $this->assertSame(['live_reminder', 'live_scheduled'], $this->typesFor($a, $student));
        $this->assertNotNull($this->inTenant($a, fn () => $session->fresh()->reminder_sent_at));
        $this->assertNull($this->inTenant($a, fn () => $later->fresh()->reminder_sent_at));
    }

    // -- helpers -----------------------------------------------------------

    private function fakeZoom(): void
    {
        Http::fake(function (HttpRequest $request) {
            $url = $request->url();
            $this->zoomCalls[] = ['method' => $request->method(), 'url' => $url];

            if (str_starts_with($url, 'https://zoom.us/oauth/token')) {
                return str_starts_with((string) base64_decode(substr($request->header('Authorization')[0] ?? '', 6)), 'bad_client:')
                    ? Http::response(['reason' => 'Invalid client_id or client_secret', 'error' => 'invalid_client'], 400)
                    : Http::response(['access_token' => 'token-1', 'expires_in' => 3600]);
            }

            return match (true) {
                $request->method() === 'GET' && str_ends_with($url, '/v2/users/me') => Http::response(['email' => 'teacher@academy.test']),
                $request->method() === 'POST' && str_ends_with($url, '/v2/users/me/meetings') => ($request['topic'] ?? '') === 'FAIL'
                    ? Http::response(['code' => 3161, 'message' => 'Meeting hosting and scheduling capabilities are not allowed.'], 400)
                    : Http::response(['id' => 987654321, 'join_url' => 'https://zoom.us/j/987654321?pwd=abc', 'password' => 'abc'], 201),
                $request->method() === 'GET' && str_contains($url, '/v2/meetings/') => Http::response(['start_url' => 'https://zoom.us/s/987654321?zak=fresh']),
                default => Http::response(null, 204),
            };
        });
    }

    private function zoomWasCalled(string $method, string $path): bool
    {
        foreach ($this->zoomCalls as $call) {
            if ($call['method'] === $method && str_ends_with(parse_url($call['url'], PHP_URL_PATH) ?? '', $path)) {
                return true;
            }
        }

        return false;
    }

    private function connectZoom(Tenant $tenant): IntegrationAccount
    {
        return $this->inTenant($tenant, fn () => IntegrationAccount::query()->create([
            'provider' => 'zoom',
            'status' => 'active',
            'credentials_enc' => ['account_id' => 'acc', 'client_id' => 'client', 'client_secret' => 'secret'],
            'webhook_secret_enc' => self::SECRET,
            'verified_at' => now(),
        ]));
    }

    /** @return array<string, string> */
    private function zoomHeaders(string $secret, string $body, ?int $timestamp = null): array
    {
        $timestamp = (string) ($timestamp ?? time());

        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ZM_REQUEST_TIMESTAMP' => $timestamp,
            'HTTP_X_ZM_SIGNATURE' => ZoomSignature::sign($secret, $timestamp, $body),
        ];
    }

    /** @param  array<string, mixed>  $event */
    private function zoomHook(IntegrationAccount $account, array $event): TestResponse
    {
        $body = (string) json_encode($event);

        return $this->call('POST', $this->central("/webhooks/zoom/{$account->id}"), [], [], [], $this->zoomHeaders(self::SECRET, $body), $body);
    }

    /** @return array{0: Tenant, 1: User, 2: User, 3: LiveSession} */
    private function scheduledZoomSession(): array
    {
        $a = $this->academy('alpha');
        $this->connectZoom($a);
        $teacher = $this->member($a, 'teacher');
        $course = $this->course($a, [], 1, $teacher);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);

        $this->actingAs($teacher)->post($this->host($a, '/manage/live'), [
            'audience' => 'course', 'course_id' => $course->id, 'provider' => 'zoom', 'title' => 'Review',
            'starts_at' => now()->addDay()->setTime(18, 0)->toIso8601String(), 'duration_minutes' => 60,
        ])->assertSessionHasNoErrors();

        return [$a, $teacher, $student, $this->inTenant($a, fn () => LiveSession::query()->sole())];
    }

    /**
     * @param  list<User>  $students
     * @return array{0: ClassGroup, 1: ClassSession}
     */
    private function classWithSession(Tenant $tenant, User $teacher, array $students = []): array
    {
        return $this->inTenant($tenant, function () use ($tenant, $teacher, $students) {
            $class = ClassGroup::query()->create(['name' => 'Class '.uniqid(), 'teacher_membership_id' => $this->membershipOf($tenant, $teacher)->id]);
            foreach ($students as $student) {
                $class->members()->create(['student_membership_id' => $this->membershipOf($tenant, $student)->id]);
            }
            $session = ClassSession::query()->create([
                'class_group_id' => $class->id,
                'teacher_membership_id' => $class->teacher_membership_id,
                'starts_at' => now()->addDay()->setTime(17, 0),
                'ends_at' => now()->addDay()->setTime(18, 0),
            ]);

            return [$class, $session];
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function linkSession(array $extra): array
    {
        return [
            'provider' => 'link',
            'title' => 'Online class',
            'starts_at' => now()->addDay()->toIso8601String(),
            'duration_minutes' => 45,
            'join_url' => 'https://meet.example.com/abc-defg-hij',
            ...$extra,
        ];
    }

    /** @return list<string> the member's notification types, sorted */
    private function typesFor(Tenant $tenant, User $user): array
    {
        return $this->inTenant($tenant, fn () => Notification::query()
            ->where('membership_id', $this->membershipOf($tenant, $user)->id)
            ->orderBy('type')
            ->pluck('type')->all());
    }
}
