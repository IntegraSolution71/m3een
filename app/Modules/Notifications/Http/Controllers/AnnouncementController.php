<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Services\ClassAccess;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Models\Announcement;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Services\AnnouncementService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Announcements: staff send them (announcements.manage), recipients read
 * them. A reader is someone the announcement was delivered to.
 */
class AnnouncementController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly AnnouncementService $announcements,
    ) {}

    public function index(Request $request, CourseAccess $courses, ClassAccess $classes): Response
    {
        $me = $this->me($request);
        abort_unless($this->authorizer->allows($me, 'announcements.manage'), 403);
        $academyWide = $this->authorizer->allowsEverywhere($me, 'announcements.manage');

        $sent = Announcement::query()
            ->with(['author.user:id,name', 'course:id,title', 'classGroup:id,name'])
            ->when(! $academyWide, fn ($q) => $q->where('author_membership_id', $me->id))
            ->latest('published_at')
            ->limit(200)
            ->get();

        return Inertia::render('manage/announcements', [
            'announcements' => $sent->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'audience' => $a->audience,
                'target' => $a->course->title ?? $a->classGroup?->name,
                'include_parents' => $a->include_parents,
                'send_email' => $a->send_email,
                'send_messages' => $a->send_messages,
                'recipients_count' => $a->recipients_count,
                'author' => $a->author?->user?->name,
                'published_at' => $a->published_at?->toIso8601String(),
            ]),
            'audiences' => $academyWide ? Announcement::AUDIENCES : ['course', 'class'],
            'courses' => $courses->scopeManageable(Course::query(), $me, 'announcements.manage')->orderBy('title')->get(['id', 'title']),
            'classes' => $classes->scopeManageable(ClassGroup::query(), $me, 'announcements.manage')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->authorizer->allows($me, 'announcements.manage'), 403);

        $data = $request->validate([
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'course_id' => ['required_if:audience,course', 'nullable', 'uuid'],
            'class_group_id' => ['required_if:audience,class', 'nullable', 'uuid'],
            'include_parents' => ['boolean'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'send_email' => ['boolean'],
            'send_messages' => ['boolean'],
        ]);

        $course = $data['audience'] === 'course'
            ? (Course::query()->whereKey($data['course_id'])->first() ?? throw ValidationException::withMessages(['course_id' => __('Choose a course.')]))
            : null;
        $class = $data['audience'] === 'class'
            ? (ClassGroup::query()->whereKey($data['class_group_id'])->first() ?? throw ValidationException::withMessages(['class_group_id' => __('Choose a class.')]))
            : null;

        abort_unless($this->announcements->canSendTo($me, $data['audience'], $course, $class), 403);

        $announcement = new Announcement([
            'author_membership_id' => $me->id,
            'audience' => $data['audience'],
            'course_id' => $course?->id,
            'class_group_id' => $class?->id,
            'include_parents' => in_array($data['audience'], ['course', 'class'], true) && ($data['include_parents'] ?? false),
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'send_email' => $data['send_email'] ?? false,
            'send_messages' => $data['send_messages'] ?? false,
        ]);
        $this->announcements->publish($announcement);

        return back()->with('status', 'announcement-sent');
    }

    public function show(Request $request, Announcement $announcement): Response
    {
        $me = $this->me($request);

        $isRecipient = Notification::query()
            ->where('membership_id', $me->id)
            ->where('type', 'announcement')
            ->whereRaw("data->>'announcement' = ?", [$announcement->id])
            ->exists();
        $isSender = $announcement->author_membership_id === $me->id
            || $this->authorizer->allowsEverywhere($me, 'announcements.manage');

        // Not delivered to you: as if it did not exist.
        abort_unless($isRecipient || $isSender, 404);

        $announcement->load(['author.user:id,name', 'course:id,title', 'classGroup:id,name']);

        return Inertia::render('announcements/show', [
            'announcement' => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'author' => $announcement->author?->user?->name,
                'target' => $announcement->course->title ?? $announcement->classGroup?->name,
                'published_at' => $announcement->published_at?->toIso8601String(),
            ],
        ]);
    }

    private function me(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }
}
