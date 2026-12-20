<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\LessonAnswer;
use App\Modules\Learning\Models\LessonQuestion;
use App\Modules\Learning\Services\Progression;
use App\Modules\Notifications\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Questions under a lesson. Students who can open the lesson ask and see
 * the lesson's questions; course staff answer; the person who asked can
 * reply. Each side is notified of the other's message.
 */
class LessonQuestionController extends Controller
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly Progression $progression,
        private readonly Notifier $notifier,
    ) {}

    public function store(Request $request, string $course, string $lesson): RedirectResponse
    {
        [$courseModel, $lessonModel, $me] = $this->participant($request, $course, $lesson);
        $data = $request->validate(['body' => ['required', 'string', 'min:3', 'max:3000']]);

        $question = LessonQuestion::query()->create([
            'course_id' => $courseModel->id,
            'lesson_id' => $lessonModel->id,
            'author_membership_id' => $me->id,
            'body' => $data['body'],
        ]);

        $this->notifier->send(
            array_values(array_diff($this->staffOf($courseModel), [$me->id])),
            'lesson_question',
            ['name' => $me->user->name, 'lesson' => $lessonModel->title, 'course' => $courseModel->title],
            self::url($courseModel, $lessonModel, $question),
        );

        return back()->with('status', 'question-asked');
    }

    public function answer(Request $request, LessonQuestion $question): RedirectResponse
    {
        [$courseModel, $lessonModel, $me, $staff] = $this->participant($request, $question->course->slug, $question->lesson_id);
        abort_unless($staff || $question->author_membership_id === $me->id, 403);
        abort_if($question->hidden_at !== null && ! $staff, 404);
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:5000']]);

        DB::transaction(function () use ($question, $me, $staff, $data) {
            LessonAnswer::query()->create([
                'question_id' => $question->id,
                'author_membership_id' => $me->id,
                'body' => $data['body'],
                'by_staff' => $staff,
            ]);
            if ($staff && $question->answered_at === null) {
                $question->update(['answered_at' => now()]);
            }
        });

        // Staff reply: tell the student. Student reply: tell the staff who
        // answered, or the course's teachers if nobody has yet.
        $to = $staff
            ? [$question->author_membership_id]
            : (LessonAnswer::query()->where('question_id', $question->id)->where('by_staff', true)->distinct()->pluck('author_membership_id')->all()
                ?: $this->staffOf($courseModel));

        $this->notifier->send(
            array_values(array_diff(array_map('strval', $to), [$me->id])),
            $staff ? 'lesson_answer' : 'lesson_question',
            ['name' => $me->user->name, 'lesson' => $lessonModel->title, 'course' => $courseModel->title],
            self::url($courseModel, $lessonModel, $question),
        );

        return back()->with('status', 'answer-posted');
    }

    /** The person who asked may delete a question nobody has answered. */
    public function destroy(Request $request, LessonQuestion $question): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id) ?? abort(403);
        abort_unless($question->author_membership_id === $me->id, 403);
        abort_if($question->answers()->where('by_staff', true)->exists(), 422, __('Answered questions stay for other students.'));

        $question->delete();

        return back()->with('status', 'question-deleted');
    }

    public function visibility(Request $request, LessonQuestion $question, AuditLogger $audit): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canEdit($me, $question->course), 403);
        $hidden = $request->validate(['hidden' => ['required', 'boolean']])['hidden'];

        $question->update($hidden ? ['hidden_at' => now(), 'hidden_by' => $me?->id] : ['hidden_at' => null, 'hidden_by' => null]);
        $audit->record($hidden ? 'questions.hidden' : 'questions.shown', $question);

        return back()->with('status', $hidden ? 'question-hidden' : 'question-shown');
    }

    /** Questions on the courses this staff member can edit, unanswered first. */
    public function index(Request $request): Response
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($me !== null && $this->access->canCreate($me), 403);
        $status = $request->string('status')->toString() ?: 'unanswered';

        $questions = LessonQuestion::query()
            ->whereIn('course_id', $this->access->scopeManageable(Course::query(), $me)->select('id'))
            ->when($status === 'unanswered', fn ($q) => $q->whereNull('answered_at')->whereNull('hidden_at'))
            ->when($status === 'answered', fn ($q) => $q->whereNotNull('answered_at'))
            ->with(['course:id,title,slug', 'lesson:id,title', 'author.user:id,name'])
            ->withCount('answers')
            ->orderBy($status === 'unanswered' ? 'created_at' : 'updated_at', $status === 'unanswered' ? 'asc' : 'desc')
            ->limit(100)
            ->get();

        return Inertia::render('manage/questions/index', [
            'questions' => $questions->map(fn (LessonQuestion $q) => [
                'id' => $q->id,
                'body' => $q->body,
                'course' => $q->course->title,
                'lesson' => $q->lesson->title,
                'author' => $q->author->user->name,
                'answers_count' => (int) $q->getAttribute('answers_count'),
                'answered' => $q->answered_at !== null,
                'hidden' => $q->hidden_at !== null,
                'created_at' => $q->created_at->toIso8601String(),
                'url' => self::url($q->course, $q->lesson, $q),
            ])->values(),
            'status' => $status,
        ]);
    }

    /**
     * A lesson's questions as the lesson page shows them.
     *
     * @return list<array<string, mixed>>
     */
    public static function forLesson(Lesson $lesson, ?Membership $me, bool $staff): array
    {
        return array_values(LessonQuestion::query()
            ->where('lesson_id', $lesson->id)
            ->when(! $staff, fn ($q) => $q->where(fn ($w) => $w->whereNull('hidden_at')->orWhere('author_membership_id', $me?->id)))
            ->with(['author.user:id,name', 'answers.author.user:id,name'])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (LessonQuestion $q) => [
                'id' => $q->id,
                'body' => $q->body,
                'name' => $q->author->user->name,
                'mine' => $q->author_membership_id === $me?->id,
                'answered' => $q->answered_at !== null,
                'hidden' => $q->hidden_at !== null,
                'created_at' => $q->created_at->toIso8601String(),
                'answers' => $q->answers->map(fn (LessonAnswer $a) => [
                    'id' => $a->id,
                    'body' => $a->body,
                    'name' => $a->author->user->name,
                    'by_staff' => $a->by_staff,
                    'created_at' => $a->created_at->toIso8601String(),
                ])->values(),
            ])->all());
    }

    private static function url(Course $course, Lesson $lesson, LessonQuestion $question): string
    {
        return route('learn.lesson', ['course' => $course->slug, 'lesson' => $lesson->id], false).'#q-'.$question->id;
    }

    /**
     * Course staff or a student who can open the lesson; others get 404.
     *
     * @return array{0: Course, 1: Lesson, 2: Membership, 3: bool}
     */
    private function participant(Request $request, string $course, string $lesson): array
    {
        $courseModel = Course::query()->where('slug', $course)->firstOrFail();
        $lessonModel = Lesson::query()->whereKey($lesson)->where('course_id', $courseModel->id)->firstOrFail();
        $me = $this->access->membership($request->user()->id);
        abort_if($me === null, 404);
        $staff = $this->access->canEdit($me, $courseModel);
        $enrollment = $this->access->enrollmentOf($me, $courseModel);

        abort_unless($staff || ($enrollment !== null && $enrollment->grantsAccess() && $this->progression->canOpen($courseModel, $lessonModel, $enrollment)), 404);

        return [$courseModel, $lessonModel, $me, $staff];
    }

    /**
     * The course owner and its instructors.
     *
     * @return list<string>
     */
    private function staffOf(Course $course): array
    {
        return array_values(array_unique(array_filter([
            $course->owner_membership_id,
            ...CourseInstructor::query()->where('course_id', $course->id)->pluck('membership_id')->all(),
        ])));
    }
}
