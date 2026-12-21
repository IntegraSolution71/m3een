<?php

namespace App\Modules\People\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Insights\Services\TopicMastery;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\DeviceGuard;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Services\StudentDirectory;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's student directory and each student's file: profile,
 * enrollments, classes, attendance, certificates and linked parents.
 */
class StudentController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly StudentDirectory $directory,
        private readonly Authorizer $authorizer,
        private readonly DeviceGuard $devices,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        $query = $this->directory->visible($me) ?? abort(403);

        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = $filters['q'] ?? null;

        $students = $query
            ->when($term, fn (Builder $q, string $t) => $q->whereHas('user', fn ($u) => $u
                ->where('name', 'ilike', '%'.addcslashes($t, '%_\\').'%')
                ->orWhere('email', 'ilike', '%'.addcslashes($t, '%_\\').'%')))
            ->with('user:id,name,email')
            ->withCount(['enrollments' => fn ($q) => $q->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])])
            ->orderByDesc('joined_at')
            ->limit(500)
            ->get();

        $profiles = StudentProfile::query()->whereIn('membership_id', $students->pluck('id'))->get()->keyBy('membership_id');

        return Inertia::render('manage/students/index', [
            'students' => $students->map(fn (Membership $m) => [
                'id' => $m->id,
                'name' => $m->user->name,
                'email' => $m->user->email,
                'status' => $m->status,
                'grade' => $profiles->get($m->id)?->grade,
                'phone' => $profiles->get($m->id)?->phone,
                'courses_count' => (int) $m->getAttribute('enrollments_count'),
                'joined_at' => $m->joined_at?->toIso8601String(),
            ])->values(),
            'filters' => (object) array_filter($filters),
            'deviceLimit' => $this->devices->limit(),
            'videoWatermark' => (bool) AcademySettings::current()->video_watermark,
            'canSetDeviceLimit' => Gate::allows('settings.manage'),
            'grades' => AcademySettings::grades(),
        ]);
    }

    public function show(Request $request, Membership $student): Response
    {
        $me = $this->me($request);
        abort_unless($this->directory->canSee($me, $student), 404);
        $student->load('user:id,name,email');

        $canManage = $this->directory->canManage($me, $student);
        $canLinkParents = $canManage && $this->authorizer->allows($me, 'guardians.manage');
        $profile = StudentProfile::query()->where('membership_id', $student->id)->first();

        $parents = GuardianLink::query()
            ->where('student_membership_id', $student->id)
            ->get()
            ->map(function (GuardianLink $link) {
                $parent = Membership::query()->with('user:id,name,email')->find($link->parent_membership_id);

                return [
                    'id' => $link->id,
                    'name' => $parent?->user->name,
                    'email' => $parent?->user->email,
                    'relationship' => $link->relationship,
                    'verified' => $link->verified_at !== null,
                ];
            });

        return Inertia::render('manage/students/show', [
            'student' => [
                'id' => $student->id,
                'name' => $student->user->name,
                'email' => $student->user->email,
                'status' => $student->status,
                'joined_at' => $student->joined_at?->toIso8601String(),
            ],
            'profile' => [
                'phone' => $profile?->phone,
                'birth_date' => $profile?->birth_date?->toDateString(),
                'grade' => $profile?->grade,
                'school' => $profile?->school,
                'notes' => $canManage ? $profile?->notes : null,
            ],
            'canManage' => $canManage,
            'canLinkParents' => $canLinkParents,
            'parents' => $parents,
            'deviceLimit' => $this->devices->limit(),
            'devices' => $this->devices->devicesOf($student),
            ...self::record($student),
        ]);
    }

    public function updateProfile(Request $request, Membership $student): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->directory->canSee($me, $student), 404);
        abort_unless($this->directory->canManage($me, $student), 403);

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]+$/'],
            'birth_date' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'grade' => ['nullable', 'string', 'max:80'],
            'school' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        StudentProfile::query()->updateOrCreate(['membership_id' => $student->id], $data);

        return back()->with('status', 'profile-saved');
    }

    /**
     * Links a parent by the email of their M3een account. The parent joins
     * the academy with the parent role if they are not in it yet. A link
     * made by staff is verified at once.
     */
    public function linkParent(Request $request, Membership $student, MembershipService $memberships): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->directory->canSee($me, $student), 404);
        abort_unless($this->directory->canManage($me, $student) && $this->authorizer->allows($me, 'guardians.manage'), 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'relationship' => ['nullable', 'in:mother,father,guardian,other'],
        ]);

        $user = User::query()->where('email', Str::lower($data['email']))->first();
        if ($user === null) {
            return back()->withErrors(['email' => __('No M3een account uses this email. Ask the parent to sign up on the academy site first.')]);
        }
        if ($user->id === $student->user_id) {
            return back()->withErrors(['email' => __('A student cannot be their own parent.')]);
        }

        DB::transaction(function () use ($user, $student, $data, $memberships) {
            $parent = Membership::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['status' => Membership::STATUS_ACTIVE, 'joined_at' => now()],
            );
            $memberships->assign($parent, 'parent');

            GuardianLink::query()->updateOrCreate(
                ['parent_membership_id' => $parent->id, 'student_membership_id' => $student->id],
                ['relationship' => $data['relationship'] ?? null, 'verified_at' => now()],
            );
        });
        $this->context->forgetMembership();

        return back()->with('status', 'parent-linked');
    }

    public function unlinkParent(Request $request, Membership $student, GuardianLink $link): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($link->student_membership_id === $student->id, 404);
        abort_unless($this->directory->canSee($me, $student), 404);
        abort_unless($this->directory->canManage($me, $student) && $this->authorizer->allows($me, 'guardians.manage'), 403);

        $link->delete();

        return back()->with('status', 'parent-unlinked');
    }

    /**
     * A student's learning record, shared by the staff view and the
     * parent's view of a child.
     *
     * @return array<string, mixed>
     */
    public static function record(Membership $student, bool $staff = true): array
    {
        $enrollments = Enrollment::query()
            ->where('student_membership_id', $student->id)
            ->with(['course' => fn ($q) => $q->withTrashed()->select(['id', 'title', 'slug'])])
            ->orderByDesc('created_at')
            ->get();

        $attendance = AttendanceRecord::query()
            ->where('student_membership_id', $student->id)
            ->with('session.classGroup:id,name')
            ->latest()
            ->limit(100)
            ->get();

        return [
            'enrollments' => $enrollments->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'course_id' => $e->course_id,
                'course' => $e->course->title,
                'status' => $e->status,
                'source' => $e->source,
                'progress_percent' => $e->progress_percent,
                'starts_at' => $e->starts_at->toIso8601String(),
                'completed_at' => $e->completed_at?->toIso8601String(),
                'last_activity_at' => $e->last_activity_at?->toIso8601String(),
            ])->values(),
            'classes' => ClassGroupMember::query()
                ->where('student_membership_id', $student->id)
                ->with('classGroup:id,name')
                ->get()
                ->filter(fn (ClassGroupMember $m) => $m->classGroup !== null)
                ->map(fn (ClassGroupMember $m) => ['id' => $m->class_group_id, 'name' => $m->classGroup->name])
                ->values(),
            'attendance' => [
                'summary' => collect(AttendanceRecord::STATUSES)->mapWithKeys(fn (string $s) => [
                    $s => AttendanceRecord::query()->where('student_membership_id', $student->id)->where('status', $s)->count(),
                ]),
                'recent' => $attendance->filter(fn (AttendanceRecord $r) => $r->session !== null)->map(fn (AttendanceRecord $r) => [
                    'id' => $r->id,
                    'status' => $r->status,
                    'note' => $r->note,
                    'class' => $r->session->classGroup?->name,
                    'title' => $r->session->title,
                    'starts_at' => $r->session->starts_at->toIso8601String(),
                ])->values(),
            ],
            // Staff see every graded attempt; parents only released results.
            'results' => Attempt::query()
                ->where('student_membership_id', $student->id)
                ->where('status', Attempt::GRADED)
                ->with(['assessment' => fn ($q) => $q->withTrashed()->with(['course' => fn ($c) => $c->withTrashed()->select(['id', 'title'])])])
                ->latest('graded_at')
                ->limit(100)
                ->get()
                ->filter(fn (Attempt $a) => $a->assessment !== null && ($staff || $a->assessment->resultsReleased()))
                ->map(fn (Attempt $a) => [
                    'id' => $a->id,
                    'assessment' => $a->assessment->title,
                    'course' => $a->assessment->course?->title,
                    'number' => $a->number,
                    'score' => $a->score,
                    'max_score' => $a->max_score,
                    'percent' => $a->percent(),
                    'passed' => $a->passed,
                    'graded_at' => $a->graded_at?->toIso8601String(),
                    'url' => route('attempts.show', $a->id, false),
                ])->values(),
            // Topics under 60% over at least 3 answers (see TopicMastery).
            'weak_topics' => app(TopicMastery::class)->weakFor($student->id, releasedOnly: ! $staff),
            'certificates' => Certificate::query()
                ->where('student_membership_id', $student->id)
                ->orderByDesc('issued_at')
                ->get()
                ->map(fn (Certificate $c) => [
                    'serial' => $c->serial,
                    'course_title' => $c->course_title,
                    'issued_at' => $c->issued_at->toIso8601String(),
                    'valid' => $c->isValid(),
                    'url' => $c->url(),
                ])->values(),
        ];
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
