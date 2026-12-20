<?php

namespace App\Modules\Assessments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Assessments\Services\AttemptService;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The student's side of exams: a course's exams, an exam's page with past
 * attempts, starting, answering, handing in, and results.
 *
 * Another student's attempt is not found. A parent may open a child's
 * attempt once its results are released (results.view children).
 */
class ExamController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly AttemptService $attempts,
    ) {}

    public function index(Request $request, string $course): Response
    {
        $courseModel = Course::query()->where('slug', $course)->firstOrFail();
        $me = $this->me($request);
        $staff = $this->access->isStaff($me, $courseModel);
        $enrollment = $this->access->enrollmentOf($me, $courseModel);
        abort_unless($staff || $enrollment !== null, 404);

        $assessments = Assessment::query()
            ->where('course_id', $courseModel->id)
            ->whereIn('status', ['published', 'closed'])
            ->where('type', '<>', 'placement')
            ->orderBy('created_at')
            ->get();

        $mine = Attempt::query()
            ->whereIn('assessment_id', $assessments->pluck('id'))
            ->where('student_membership_id', $me?->id)
            ->get()
            ->groupBy('assessment_id');

        return Inertia::render('exams/index', [
            'course' => $courseModel->only(['id', 'title', 'slug']),
            'assessments' => $assessments->map(fn (Assessment $a) => [
                ...$this->card($a),
                'attempts_allowed' => $this->attempts->allowedFor($a, $me),
                'attempts_used' => $mine->get($a->id)?->count() ?? 0,
                'best_percent' => $a->resultsReleased()
                    ? $mine->get($a->id)?->where('status', Attempt::GRADED)->max(fn (Attempt $x) => $x->percent())
                    : null,
            ])->values(),
        ]);
    }

    public function show(Request $request, string $course, Assessment $assessment): Response
    {
        [$courseModel, $me, $enrollment] = $this->resolve($request, $course, $assessment);

        $mine = $me === null ? collect() : Attempt::query()
            ->where('assessment_id', $assessment->id)
            ->where('student_membership_id', $me->id)
            ->orderBy('number')
            ->get()
            ->map(fn (Attempt $a) => $this->attempts->closeIfExpired($a));

        $open = $mine->first(fn (Attempt $a) => $a->isOpen());
        $released = $assessment->resultsReleased();

        return Inertia::render('exams/show', [
            'course' => $courseModel->only(['id', 'title', 'slug']),
            'assessment' => [
                ...$this->card($assessment),
                'attempts_allowed' => $this->attempts->allowedFor($assessment, $me),
                'instructions' => $assessment->instructions,
                'questions_count' => $assessment->items()->count(),
                'total_points' => $assessment->items()->with('question')->get()->sum(fn ($i) => $i->effectivePoints()),
            ],
            'attempts' => $mine->map(fn (Attempt $a) => [
                ...AttemptPresenter::summary($a),
                // Scores stay hidden until the results are released.
                ...($a->status === Attempt::GRADED && $released ? [] : ['score' => null, 'percent' => null, 'passed' => null]),
            ])->values(),
            'openAttemptId' => $open?->id,
            'cannotStart' => $open !== null ? null : $this->access->cannotStartBecause($me, $assessment, $enrollment, $mine->count(), $me === null ? 0 : $this->attempts->extraAttempts($assessment, $me)),
        ]);
    }

    public function start(Request $request, string $course, Assessment $assessment): RedirectResponse
    {
        [, $me, $enrollment] = $this->resolve($request, $course, $assessment);
        abort_if($me === null, 403);

        $open = $this->attempts->openAttempt($assessment, $me);
        if ($open === null) {
            $reason = $this->access->cannotStartBecause($me, $assessment, $enrollment, $this->attempts->attemptsUsed($assessment, $me), $this->attempts->extraAttempts($assessment, $me));
            abort_if($reason !== null, 403, __('exam.cannot_start.'.$reason));
            $open = $this->attempts->start($assessment, $me);
        }

        return to_route('attempts.show', $open);
    }

    public function attempt(Request $request, Attempt $attempt): Response
    {
        $me = $this->me($request);
        $assessment = $attempt->assessment;
        $course = $assessment->course ?? abort(404);
        $own = $me !== null && $attempt->student_membership_id === $me->id;
        $canSee = $this->access->canSeeResult($me, $attempt);
        abort_unless($own || $canSee, 404);

        $attempt = $this->attempts->closeIfExpired($attempt);

        if ($own && $attempt->isOpen()) {
            return Inertia::render('exams/take', [
                'course' => $course->only(['id', 'title', 'slug']),
                'assessment' => $assessment->only(['id', 'title', 'type', 'instructions']),
                'attempt' => AttemptPresenter::summary($attempt),
                'questions' => AttemptPresenter::questions($attempt, withKey: false, withScores: false),
                'serverNow' => now()->toIso8601String(),
                'graceSeconds' => AttemptService::GRACE_SECONDS,
            ]);
        }

        $visible = $canSee;
        $withKey = $visible && ($assessment->show_answers || $this->access->isStaff($me, $course));

        return Inertia::render('exams/result', [
            'course' => $course->only(['id', 'title', 'slug']),
            'assessment' => [
                ...$assessment->only(['id', 'title', 'type', 'pass_percent']),
                'released' => $assessment->resultsReleased(),
            ],
            'attempt' => [
                ...AttemptPresenter::summary($attempt),
                ...($visible ? [] : ['score' => null, 'percent' => null, 'passed' => null]),
            ],
            'visible' => $visible,
            'own' => $own,
            'questions' => $visible ? AttemptPresenter::questions($attempt, withKey: $withKey) : [],
        ]);
    }

    public function save(Request $request, Attempt $attempt): RedirectResponse
    {
        $this->ownOpen($request, $attempt);
        $data = $request->validate([
            'answers' => ['present', 'array', 'max:300'],
            'answers.*.option_ids' => ['nullable', 'array', 'max:10'],
            'answers.*.option_ids.*' => ['uuid'],
            'answers.*.text' => ['nullable', 'string', 'max:20000'],
        ]);

        $this->attempts->save($attempt, $data['answers']);

        if ($request->boolean('submit')) {
            $this->attempts->submit($attempt);

            return to_route('attempts.show', $attempt)->with('status', 'attempt-submitted');
        }

        return back()->with('status', 'answers-saved');
    }

    public function upload(Request $request, Attempt $attempt, Question $question): RedirectResponse
    {
        $this->ownOpen($request, $attempt);
        abort_unless(collect($attempt->layout)->contains('question_id', $question->id), 404);
        $file = $request->validate([
            'file' => ['required', 'file', 'mimes:'.implode(',', (array) config('m3een.assessments.answer_mimes')), 'max:'.config('m3een.assessments.answer_max_kb')],
        ])['file'];

        $this->attempts->attachFile($attempt, $question, $file, $request->user()->id);

        return back()->with('status', 'file-uploaded');
    }

    public function submit(Request $request, Attempt $attempt): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($me !== null && $attempt->student_membership_id === $me->id, 404);
        $this->attempts->submit($attempt);

        return to_route('attempts.show', $attempt)->with('status', 'attempt-submitted');
    }

    /**
     * A file answer: for the student who sent it, the course's graders,
     * and a parent once the results are released.
     */
    public function file(Request $request, AttemptAnswer $answer): StreamedResponse
    {
        $me = $this->me($request);
        $attempt = Attempt::query()->findOrFail($answer->attempt_id);
        abort_unless(
            ($me !== null && $attempt->student_membership_id === $me->id) || $this->access->canSeeResult($me, $attempt),
            404,
        );

        $stored = $answer->file ?? abort(404);
        $disk = Storage::disk($stored->disk);
        abort_unless($disk->exists($stored->storage_key), 404);

        return $disk->download($stored->storage_key, $stored->original_name ?? basename($stored->storage_key), [
            'Content-Type' => $stored->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /** @return array<string, mixed> */
    private function card(Assessment $a): array
    {
        return [
            ...$a->only(['id', 'title', 'type', 'status', 'time_limit_minutes', 'attempts_allowed', 'pass_percent']),
            'opens_at' => $a->opens_at?->toIso8601String(),
            'closes_at' => $a->closes_at?->toIso8601String(),
            'is_open' => $a->isOpen(),
            'released' => $a->resultsReleased(),
        ];
    }

    /** @return array{0: Course, 1: Membership|null, 2: Enrollment|null} */
    private function resolve(Request $request, string $course, Assessment $assessment): array
    {
        $courseModel = Course::query()->where('slug', $course)->firstOrFail();
        abort_unless($assessment->course_id === $courseModel->id && ! $assessment->isPlacement(), 404);
        $me = $this->me($request);
        $staff = $this->access->isStaff($me, $courseModel);
        $enrollment = $this->access->enrollmentOf($me, $courseModel);
        abort_unless($staff || $enrollment !== null, 404);
        abort_unless($staff || $assessment->status !== 'draft', 404);

        return [$courseModel, $me, $enrollment];
    }

    private function ownOpen(Request $request, Attempt $attempt): void
    {
        $me = $this->me($request);
        abort_unless($me !== null && $attempt->student_membership_id === $me->id, 404);
    }

    private function me(Request $request): ?Membership
    {
        return $this->context->membershipFor($request->user()?->id);
    }
}
