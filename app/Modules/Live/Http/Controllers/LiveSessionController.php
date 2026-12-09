<?php

namespace App\Modules\Live\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Classes\Services\ClassAccess;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Models\LiveSessionAttendee;
use App\Modules\Live\Services\LiveAccess;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Staff side of live sessions: schedule for a course or a class, change,
 * cancel, start as host, end, and see who came. live.manage on the
 * course or class (its scope decides which); live.view to look only.
 */
class LiveSessionController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly LiveAccess $access,
        private readonly LiveSessionService $sessions,
    ) {}

    public function index(Request $request, CourseAccess $courses, ClassAccess $classes): Response
    {
        $me = $this->me($request);
        $canCreate = $this->authorizer->allows($me, 'live.manage');
        $viewAll = $this->authorizer->allowsEverywhere($me, 'live.view');
        abort_unless($canCreate || $viewAll, 403);

        $query = LiveSession::query()->with(['course:id,title', 'classGroup:id,name', 'host.user:id,name']);
        if (! $viewAll) {
            $this->access->scopeManageable($query, $me);
        }

        $upcoming = $request->query('show') !== 'past';
        $list = $query
            ->when($upcoming, fn ($q) => $q->whereIn('status', ['scheduled', 'live'])->orderBy('starts_at'))
            ->when(! $upcoming, fn ($q) => $q->whereIn('status', ['ended', 'cancelled'])->orderByDesc('starts_at'))
            ->limit(200)
            ->get();

        $zoom = IntegrationAccount::zoom();

        return Inertia::render('manage/live/index', [
            'sessions' => $list->map(fn (LiveSession $s) => $this->row($s)),
            'show' => $upcoming ? 'upcoming' : 'past',
            'canCreate' => $canCreate,
            'zoomReady' => $zoom?->isActive() ?? false,
            'courses' => $canCreate ? $courses->scopeManageable(Course::query(), $me, 'live.manage')->orderBy('title')->get(['id', 'title']) : [],
            'classes' => $canCreate ? $classes->scopeManageable(ClassGroup::query(), $me, 'live.manage')->orderBy('name')->get(['id', 'name', 'course_id']) : [],
            'classSessions' => $canCreate ? ClassSession::query()
                ->whereIn('class_group_id', $classes->scopeManageable(ClassGroup::query(), $me, 'live.manage')->select('id'))
                ->where('status', 'scheduled')
                ->whereNull('live_session_id')
                ->where('starts_at', '>=', now()->subHour())
                ->orderBy('starts_at')
                ->limit(300)
                ->get(['id', 'class_group_id', 'title', 'starts_at', 'ends_at'])
                ->map(fn (ClassSession $c) => [
                    'id' => $c->id,
                    'class_group_id' => $c->class_group_id,
                    'title' => $c->title,
                    'starts_at' => $c->starts_at->toIso8601String(),
                    'minutes' => (int) $c->starts_at->diffInMinutes($c->ends_at),
                ]) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->authorizer->allows($me, 'live.manage'), 403);

        $data = $request->validate([
            ...$this->rules(),
            'audience' => ['required', Rule::in(['course', 'class'])],
            'course_id' => ['required_if:audience,course', 'nullable', 'uuid'],
            'class_group_id' => ['required_if:audience,class', 'nullable', 'uuid'],
            'class_session_id' => ['nullable', 'uuid'],
            'provider' => ['required', Rule::in(['zoom', 'link'])],
        ]);
        app(Entitlements::class)->ensureRoom('live_sessions_per_month');

        $course = null;
        $class = null;
        if ($data['audience'] === 'class') {
            $class = ClassGroup::query()->whereKey($data['class_group_id'])->first() ?? throw ValidationException::withMessages(['class_group_id' => __('Choose a class.')]);
        } else {
            $course = Course::query()->whereKey($data['course_id'])->first() ?? throw ValidationException::withMessages(['course_id' => __('Choose a course.')]);
        }
        abort_unless($this->access->canScheduleFor($me, $course, $class), 403);

        if (($data['class_session_id'] ?? null) !== null) {
            $exists = $class !== null && ClassSession::query()
                ->whereKey($data['class_session_id'])
                ->where('class_group_id', $class->id)
                ->where('status', 'scheduled')
                ->exists();
            if (! $exists) {
                throw ValidationException::withMessages(['class_session_id' => __('That meeting is not a scheduled meeting of this class.')]);
            }
        }

        $session = $this->sessions->schedule($me, [
            ...$this->payload($data),
            'course_id' => $course !== null ? $course->id : $class->course_id,
            'class_group_id' => $class?->id,
            'class_session_id' => $class === null ? null : ($data['class_session_id'] ?? null),
            'provider' => $data['provider'],
        ]);

        return redirect()->route('manage.live.show', $session->id)->with('status', 'live-scheduled');
    }

    public function show(Request $request, LiveSession $session): Response
    {
        $me = $this->me($request);
        abort_unless($this->access->canView($me, $session), 403);
        $session->load(['course:id,title', 'classGroup:id,name', 'host.user:id,name', 'classSession:id,title,starts_at']);

        $invited = $this->sessions->invited($session);
        $attendees = $session->attendees()->with('membership.user:id,name')->orderBy('first_joined_at')->get();

        return Inertia::render('manage/live/show', [
            'session' => [
                ...$this->row($session),
                'description' => $session->description,
                'join_url' => $session->join_url,
                'passcode' => $session->passcode_enc,
                'recording_passcode' => $session->recording_passcode_enc,
                'class_session' => $session->classSession === null ? null : [
                    'id' => $session->classSession->id,
                    'title' => $session->classSession->title,
                ],
            ],
            'invitedCount' => count($invited),
            'attendees' => $attendees->map(fn (LiveSessionAttendee $a) => [
                'id' => $a->id,
                'name' => $a->membership?->user->name ?? $a->display_name ?? __('Guest'),
                'is_member' => $a->membership_id !== null,
                'invited' => in_array($a->membership_id, $invited, true),
                'first_joined_at' => $a->first_joined_at?->toIso8601String(),
                'last_left_at' => $a->last_left_at?->toIso8601String(),
                'minutes' => $a->minutes,
                'clicked_join_at' => $a->clicked_join_at?->toIso8601String(),
            ]),
            'canManage' => $this->access->canManage($me, $session),
        ]);
    }

    public function update(Request $request, LiveSession $session): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->access->canManage($me, $session), 403);

        $data = $request->validate($this->rules($session->provider));
        $this->sessions->update($session, $this->payload($data));

        return back()->with('status', 'live-saved');
    }

    public function destroy(Request $request, LiveSession $session): RedirectResponse
    {
        abort_unless($this->access->canManage($this->me($request), $session), 403);
        $this->sessions->cancel($session);

        return back()->with('status', 'live-cancelled');
    }

    /** Opens the meeting as host (a full-page redirect to Zoom or the link). */
    public function start(Request $request, LiveSession $session): HttpResponse
    {
        abort_unless($this->access->canManage($this->me($request), $session), 403);

        return Inertia::location($this->sessions->hostUrl($session));
    }

    public function end(Request $request, LiveSession $session): RedirectResponse
    {
        abort_unless($this->access->canManage($this->me($request), $session), 403);
        $this->sessions->end($session);

        return back()->with('status', 'live-ended');
    }

    /** @return array<string, mixed> */
    private function rules(?string $provider = null): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'join_url' => [$provider === 'link' ? 'required' : 'required_if:provider,link', 'nullable', 'url:https', 'max:2000'],
            'passcode' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, description: string|null, starts_at: CarbonImmutable, duration_minutes: int, join_url: string|null, passcode: string|null}
     */
    private function payload(array $data): array
    {
        return [
            'title' => trim((string) $data['title']),
            'description' => ($data['description'] ?? null) ?: null,
            'starts_at' => CarbonImmutable::parse((string) $data['starts_at'])->utc(),
            'duration_minutes' => (int) $data['duration_minutes'],
            'join_url' => ($data['join_url'] ?? null) ?: null,
            'passcode' => ($data['passcode'] ?? null) ?: null,
        ];
    }

    /** @return array<string, mixed> */
    private function row(LiveSession $s): array
    {
        return [
            'id' => $s->id,
            'title' => $s->title,
            'course' => $s->course?->title,
            'class' => $s->classGroup?->name,
            'host' => $s->host?->user?->name,
            'starts_at' => $s->starts_at->toIso8601String(),
            'duration_minutes' => $s->duration_minutes,
            'provider' => $s->provider,
            'status' => $s->status,
            'started_at' => $s->started_at?->toIso8601String(),
            'ended_at' => $s->ended_at?->toIso8601String(),
            'recording_url' => $s->recording_url,
        ];
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
