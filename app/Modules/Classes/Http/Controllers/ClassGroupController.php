<?php

namespace App\Modules\Classes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Classes\Services\ClassAccess;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Organization\Models\Branch;
use App\Modules\People\Http\Controllers\TeacherController;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Classes (groups of students taught together), their students and
 * their sessions. attendance.manage with its scope: everywhere, in a
 * branch, or classes one teaches.
 */
class ClassGroupController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly ClassAccess $access,
    ) {}

    public function index(Request $request, CourseAccess $courses): Response
    {
        $me = $this->me($request);
        $canCreate = $this->authorizer->allows($me, 'attendance.manage');
        abort_unless($canCreate || $this->authorizer->allowsEverywhere($me, 'attendance.view'), 403);

        $groups = $this->access->listable($me)
            ->with(['course:id,title', 'teacher.user:id,name', 'branch:id,name'])
            ->withCount('members')
            ->orderBy('name')
            ->get();

        return Inertia::render('manage/classes/index', [
            'classes' => $groups->map(fn (ClassGroup $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'course' => $g->course?->title,
                'teacher' => $g->teacher?->user->name,
                'branch' => $g->branch?->name,
                'location' => $g->location,
                'members_count' => (int) $g->members_count,
                'next_session' => $g->sessions()->where('status', 'scheduled')->where('starts_at', '>=', now())->orderBy('starts_at')->value('starts_at'),
            ]),
            'canCreate' => $canCreate,
            ...$this->options($me, $courses),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->authorizer->allows($me, 'attendance.manage'), 403);

        $group = new ClassGroup($this->validated($request, $me));
        abort_unless($this->access->can($me, 'attendance.manage', $group), 403);
        $group->save();

        return redirect()->route('manage.classes.show', $group->id)->with('status', 'class-created');
    }

    public function show(Request $request, ClassGroup $class, CourseAccess $courses): Response
    {
        $me = $this->me($request);
        abort_unless($this->access->canView($me, $class), 403);
        $canManage = $this->access->can($me, 'attendance.manage', $class);
        $class->load(['course:id,title', 'teacher.user:id,name', 'branch:id,name']);

        $sessions = $class->sessions()->with('teacher.user:id,name')->withCount('attendance')->orderBy('starts_at')->get();
        $counts = AttendanceRecord::query()
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->selectRaw('class_session_id, status, count(*) as n')
            ->groupBy('class_session_id', 'status')
            ->get()
            ->groupBy('class_session_id');

        return Inertia::render('manage/classes/show', [
            'classGroup' => [
                ...$class->only(['id', 'name', 'course_id', 'branch_id', 'teacher_membership_id', 'location']),
                'course' => $class->course?->title,
                'teacher' => $class->teacher?->user->name,
                'branch' => $class->branch?->name,
            ],
            'canManage' => $canManage,
            'members' => $class->members()->with('student.user:id,name,email')->get()->map(fn (ClassGroupMember $m) => [
                'id' => $m->id,
                'membership_id' => $m->student_membership_id,
                'name' => $m->student->user->name,
                'email' => $m->student->user->email,
            ])->sortBy('name')->values(),
            'sessions' => $sessions->map(fn (ClassSession $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'starts_at' => $s->starts_at->toIso8601String(),
                'ends_at' => $s->ends_at->toIso8601String(),
                'location' => $s->location,
                'status' => $s->status,
                'teacher' => $s->teacher?->user->name,
                'attendance' => collect($counts->get($s->id, []))->mapWithKeys(fn ($row) => [$row->status => (int) $row->n]),
            ]),
            ...($canManage ? $this->options($me, $courses) : ['teachers' => [], 'courses' => [], 'branches' => [], 'ownOnly' => true]),
        ]);
    }

    public function update(Request $request, ClassGroup $class): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);

        $class->fill($this->validated($request, $me, $class));
        // The class must stay within what the editor may manage.
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);
        $class->save();

        return back()->with('status', 'class-saved');
    }

    public function destroy(Request $request, ClassGroup $class): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);
        $class->delete();

        return redirect()->route('manage.classes.index')->with('status', 'class-deleted');
    }

    /** Adds a student by the email of their M3een account. */
    public function addMember(Request $request, ClassGroup $class, MembershipService $memberships): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $user = User::query()->where('email', Str::lower($data['email']))->first();
        if ($user === null) {
            return back()->withErrors(['email' => __('No M3een account uses this email. Ask the student to sign up on the academy site first.')]);
        }

        DB::transaction(function () use ($user, $class, $memberships) {
            $student = Membership::query()->where('user_id', $user->id)->first();
            // Only staff who may manage students bring new people into the academy.
            if ($student === null) {
                abort_unless($this->authorizer->allows($this->me(request()), 'students.manage'), 403);
                $student = $memberships->joinAsStudent($user);
            }
            if (! $student->hasRole('student')) {
                throw ValidationException::withMessages(['email' => __('This person is not a student of the academy.')]);
            }
            ClassGroupMember::query()->firstOrCreate(['class_group_id' => $class->id, 'student_membership_id' => $student->id]);
        });

        return back()->with('status', 'member-added');
    }

    public function removeMember(Request $request, ClassGroup $class, ClassGroupMember $member): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($member->class_group_id === $class->id, 404);
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);
        $member->delete();

        return back()->with('status', 'member-removed');
    }

    /**
     * Schedules a session, or a weekly series of up to 26 sessions at the
     * same time of day.
     */
    public function storeSession(Request $request, ClassGroup $class): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:720'],
            'location' => ['nullable', 'string', 'max:200'],
            'repeat_weeks' => ['nullable', 'integer', 'min:1', 'max:26'],
        ]);

        $start = CarbonImmutable::parse($data['starts_at'], config('app.timezone'));
        DB::transaction(function () use ($data, $start, $class) {
            for ($week = 0; $week < (int) ($data['repeat_weeks'] ?? 1); $week++) {
                $startsAt = $start->addWeeks($week);
                ClassSession::query()->create([
                    'class_group_id' => $class->id,
                    'teacher_membership_id' => $class->teacher_membership_id,
                    'title' => $data['title'] ?? null,
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->addMinutes((int) $data['duration_minutes']),
                    'location' => $data['location'] ?? $class->location,
                ]);
            }
        });

        return back()->with('status', 'session-saved');
    }

    public function cancelSession(Request $request, ClassGroup $class, ClassSession $session): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($session->class_group_id === $class->id, 404);
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);

        // A session with attendance taken is cancelled, never deleted.
        if ($session->attendance()->exists()) {
            $session->update(['status' => $session->status === 'cancelled' ? 'scheduled' : 'cancelled']);
        } else {
            $session->delete();
        }

        return back()->with('status', 'session-saved');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Membership $me, ?ClassGroup $class = null): array
    {
        $tenantId = $this->context->require()->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'course_id' => ['nullable', 'uuid', Rule::exists('courses', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'teacher_membership_id' => ['nullable', 'uuid', Rule::exists('memberships', 'id')->where('tenant_id', $tenantId)],
            'location' => ['nullable', 'string', 'max:200'],
        ]);

        // A teacher who only runs their own classes is always the teacher.
        if ($this->access->ownOnly($me)) {
            $data['teacher_membership_id'] = $me->id;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function options(Membership $me, CourseAccess $courses): array
    {
        $ownOnly = $this->access->ownOnly($me);
        $branchIds = $this->access->branchesFor($me);

        return [
            'ownOnly' => $ownOnly,
            'teachers' => $ownOnly ? [] : Membership::query()
                ->whereHas('roleAssignments.role', fn ($q) => $q->whereIn('key', TeacherController::TEACHING_ROLES))
                ->with('user:id,name')
                ->get()
                ->map(fn (Membership $m) => ['id' => $m->id, 'name' => $m->user->name])
                ->sortBy('name')
                ->values(),
            'courses' => $courses->scopeManageable(Course::query(), $me)->orderBy('title')->get(['id', 'title']),
            'branches' => $this->context->require()->type === 'institution'
                ? Branch::query()->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds ?? []))->get(['id', 'name'])
                : [],
        ];
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
