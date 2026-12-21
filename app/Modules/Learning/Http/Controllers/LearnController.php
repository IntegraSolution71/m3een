<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Http\Controllers\StudyAssistantController;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonResource;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Courses\Services\MediaService;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\DeviceGuard;
use App\Modules\Learning\Services\Progression;
use App\Support\Embed\LessonEmbed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The student's side: "my courses", the lesson player, completing lessons,
 * video progress, and downloading lesson files.
 *
 * Every lesson, video link and file goes through the same check: staff
 * who may edit the course, or Progression::canOpen for everyone else
 * (enrolled with access now, drip and sequence respected; visitors only
 * see preview lessons).
 */
class LearnController extends Controller
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly Progression $progression,
        private readonly DeviceGuard $devices,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->access->membership($request->user()->id);

        $enrollments = Enrollment::query()
            ->where('student_membership_id', $me?->id)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED, Enrollment::STATUS_EXPIRED])
            ->with('course')
            ->orderByDesc('last_activity_at')
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (Enrollment $e) => $e->course !== null);

        return Inertia::render('learn/index', [
            'enrollments' => $enrollments->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'status' => $e->status,
                'has_access' => $e->grantsAccess(),
                'progress_percent' => $e->progress_percent,
                'expires_at' => $e->expires_at?->toIso8601String(),
                'last_lesson_id' => $e->last_lesson_id,
                'course' => [
                    'title' => $e->course->title,
                    'slug' => $e->course->slug,
                    'cover_url' => $e->course->coverUrl(),
                ],
            ])->values(),
            'certificates' => $me === null ? [] : Certificate::query()
                ->where('student_membership_id', $me->id)
                ->whereNull('revoked_at')
                ->orderByDesc('issued_at')
                ->get()
                ->map(fn (Certificate $c) => [
                    'serial' => $c->serial,
                    'course_title' => $c->course_title,
                    'issued_at' => $c->issued_at->toIso8601String(),
                    'url' => $c->url(),
                ])->values(),
        ]);
    }

    public function lesson(Request $request, string $course, string $lesson, MediaService $media): Response
    {
        [$courseModel, $lessonModel, $enrollment, $staff] = $this->resolve($request, $course, $lesson);

        if ($enrollment !== null && ! $staff && ! $this->devices->admits($request, $enrollment->student)) {
            return Inertia::render('learn/device-limit', [
                'course' => $courseModel->only(['id', 'title', 'slug']),
                'limit' => $this->devices->limit(),
                'devices' => $this->devices->devicesOf($enrollment->student),
            ]);
        }

        $lessonModel->load(['media', 'file', 'resources.file']);

        $outline = $this->progression->outline($courseModel, $enrollment, $staff);
        $flat = collect($outline)->flatMap(fn ($s) => $s['lessons'])->values();
        $index = $flat->search(fn ($l) => $l['id'] === $lessonModel->id);

        return Inertia::render('learn/lesson', [
            'course' => $courseModel->only(['id', 'title', 'slug', 'sequential']),
            'outline' => $outline,
            'lesson' => [
                ...$lessonModel->only(['id', 'title', 'type', 'body', 'duration_seconds', 'is_preview', 'status']),
                'embed' => $lessonModel->type === 'embed' ? LessonEmbed::from($lessonModel->embed_url) : null,
                'summary' => $lessonModel->summary_published ? $lessonModel->summary : null,
                'state' => $flat[$index]['state'] ?? 'available',
                'video' => $lessonModel->media === null ? null : [
                    'status' => $lessonModel->media->status,
                    // Signed for this view; expires after a few hours.
                    'embed_url' => $media->playbackUrl($lessonModel->media),
                    // Students only: staff previewing a course see the plain player.
                    'watermark' => ! $staff && AcademySettings::current()->video_watermark
                        ? $request->user()->name.' · '.$request->user()->email
                        : null,
                ],
                'file' => $lessonModel->file === null ? null : [
                    'name' => $lessonModel->file->original_name,
                    'size_bytes' => $lessonModel->file->size_bytes,
                    'url' => route('learn.files.show', $lessonModel->file, false),
                ],
                'resources' => $lessonModel->resources->map(fn (LessonResource $r) => [
                    'id' => $r->id,
                    'title' => $r->title,
                    'size_bytes' => $r->file->size_bytes,
                    'url' => route('learn.files.show', $r->file_id, false),
                ]),
            ],
            'previous' => $index > 0 ? $flat[$index - 1] : null,
            'next' => $index !== false && $index < $flat->count() - 1 ? $flat[$index + 1] : null,
            'enrollment' => $enrollment === null ? null : [
                'progress_percent' => $enrollment->progress_percent,
                'status' => $enrollment->status,
                'has_access' => $enrollment->grantsAccess(),
            ],
            'isStaff' => $staff,
            // Questions and answers: for staff and students with access.
            'questions' => $staff || ($enrollment !== null && $enrollment->grantsAccess())
                ? LessonQuestionController::forLesson($lessonModel, $this->access->membership($request->user()?->id), $staff)
                : null,
            // The study assistant (Phase 3): students with access, and staff to try it.
            'assistant' => $staff || ($enrollment !== null && $enrollment->grantsAccess())
                ? StudyAssistantController::pageProps($this->access->membership($request->user()?->id))
                : null,
            // A quiz lesson opens its exam; passing it completes the lesson.
            'assessment' => $lessonModel->type !== 'quiz' ? null : Assessment::query()
                ->where('lesson_id', $lessonModel->id)
                ->when(! $staff, fn ($q) => $q->where('status', '!=', 'draft'))
                ->first(['id', 'title', 'type', 'status']),
        ]);
    }

    public function complete(Request $request, string $course, string $lesson): RedirectResponse
    {
        [$courseModel, $lessonModel, $enrollment] = $this->resolve($request, $course, $lesson);
        abort_unless($enrollment?->grantsAccess() ?? false, 403);
        // A quiz lesson with an exam completes when the exam is passed.
        abort_if($lessonModel->type === 'quiz' && Assessment::query()->where('lesson_id', $lessonModel->id)->exists(), 422, __('Pass the exam to complete this lesson.'));

        $enrollment = $this->progression->complete($enrollment, $lessonModel);

        $next = collect($this->progression->outline($courseModel, $enrollment))
            ->flatMap(fn ($s) => $s['lessons'])
            ->first(fn ($l) => $l['state'] === 'available');

        return back()->with('status', $enrollment->status === Enrollment::STATUS_COMPLETED ? 'course-completed' : 'lesson-completed')
            ->with('next_lesson_id', $next['id'] ?? null);
    }

    public function watched(Request $request, string $course, string $lesson): \Illuminate\Http\Response
    {
        [, $lessonModel, $enrollment] = $this->resolve($request, $course, $lesson);
        abort_unless($enrollment?->grantsAccess() ?? false, 403);

        $data = $request->validate(['seconds' => ['required', 'integer', 'min:0', 'max:86400']]);
        $this->progression->watched($enrollment, $lessonModel, (int) $data['seconds']);

        return response()->noContent();
    }

    /**
     * A lesson file or resource, streamed after the same access check as
     * its lesson. Another academy's file id is not found.
     */
    public function file(Request $request, string $file): StreamedResponse
    {
        $stored = StoredFile::query()->whereKey($file)->whereIn('purpose', ['lesson_file', 'lesson_resource'])->firstOrFail();

        $lesson = Lesson::query()->where('file_id', $stored->id)->first()
            ?? LessonResource::query()->where('file_id', $stored->id)->firstOrFail()->lesson;

        $course = $lesson->course ?? abort(404);
        $me = $this->access->membership($request->user()?->id);
        $staff = $this->access->canEdit($me, $course);
        $enrollment = $this->access->enrollmentOf($me, $course);
        abort_unless($this->progression->canOpen($course, $lesson, $enrollment, $staff), 403);
        abort_if($enrollment !== null && ! $staff && ! $this->devices->admits($request, $enrollment->student), 403, __('You have reached the number of devices this academy allows.'));

        $disk = Storage::disk($stored->disk);
        abort_unless($disk->exists($stored->storage_key), 404);

        return $disk->download($stored->storage_key, $stored->original_name ?? basename($stored->storage_key), [
            'Content-Type' => $stored->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /**
     * @return array{0: Course, 1: Lesson, 2: Enrollment|null, 3: bool}
     */
    private function resolve(Request $request, string $courseSlug, string $lessonId): array
    {
        $course = Course::query()->where('slug', $courseSlug)->firstOrFail();
        $lesson = Lesson::query()->whereKey($lessonId)->where('course_id', $course->id)->firstOrFail();
        $me = $this->access->membership($request->user()?->id);
        $staff = $this->access->canEdit($me, $course);
        $enrollment = $this->access->enrollmentOf($me, $course);

        if (! $this->progression->canOpen($course, $lesson, $enrollment, $staff)) {
            // Not found for people with no business here; forbidden for
            // enrolled students who simply have not reached the lesson yet.
            abort_if(! $staff && $enrollment === null && ! $course->isOpenToVisitors(), 404);
            abort(403, __('This lesson is not open for you yet.'));
        }

        return [$course, $lesson, $enrollment, $staff];
    }
}
