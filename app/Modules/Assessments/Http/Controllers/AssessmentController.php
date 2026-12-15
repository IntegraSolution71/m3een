<?php

namespace App\Modules\Assessments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\PlacementBand;
use App\Modules\Assessments\Models\PlacementBandCourse;
use App\Modules\Assessments\Models\PlacementResult;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Assessments\Services\Grader;
use App\Modules\Assessments\Services\PlacementService;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A course's exams: list with banks, settings, picking questions, and
 * releasing results. Building needs assessments.manage; releasing results
 * needs grading.manage.
 */
class AssessmentController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly PlacementService $placement,
    ) {}

    public function index(Request $request, Course $course): Response
    {
        $me = $this->context->membershipFor($request->user()->id);
        $canManage = $this->access->canManage($me, $course);
        abort_unless($canManage || $this->access->canGrade($me, $course), 403);

        $toGrade = Attempt::query()
            ->whereIn('assessment_id', Assessment::query()->where('course_id', $course->id)->select('id'))
            ->where('status', Attempt::SUBMITTED)
            ->selectRaw('assessment_id, count(*) as n')
            ->groupBy('assessment_id')
            ->pluck('n', 'assessment_id');

        return Inertia::render('manage/assessments/index', [
            'course' => $course->only(['id', 'title']),
            'canManage' => $canManage,
            'banks' => QuestionBank::query()->where('course_id', $course->id)->withCount('questions')->orderBy('title')->get()
                ->map(fn (QuestionBank $b) => ['id' => $b->id, 'title' => $b->title, 'questions_count' => $b->questions_count])->values(),
            'assessments' => Assessment::query()->where('course_id', $course->id)->withCount(['items as questions_count', 'attempts'])->with('lesson:id,title')->latest()->get()
                ->map(fn (Assessment $a) => [
                    'id' => $a->id,
                    'title' => $a->title,
                    'type' => $a->type,
                    'status' => $a->status,
                    'questions_count' => $a->questions_count,
                    'attempts_count' => $a->attempts_count,
                    'to_grade' => (int) ($toGrade[$a->id] ?? 0),
                    'lesson' => $a->lesson?->title,
                    'closes_at' => $a->closes_at?->toIso8601String(),
                ])->values(),
            'types' => Assessment::TYPES,
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $me = $this->authorizeManage($request, $course);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(Assessment::TYPES)],
        ]);

        $assessment = Assessment::query()->create([
            ...$data,
            'course_id' => $course->id,
            'created_by' => $me,
            // Assignments are usually untimed with one hand-in.
            'attempts_allowed' => 1,
        ]);

        if ($assessment->isPlacement()) {
            $this->placement->ensureCode($assessment);
        }

        return to_route('manage.assessments.edit', [$course, $assessment])->with('status', 'assessment-created');
    }

    public function edit(Request $request, Course $course, Assessment $assessment): Response
    {
        abort_unless($assessment->course_id === $course->id, 404);
        $me = $this->context->membershipFor($request->user()->id);
        $canManage = $this->access->canManage($me, $course);
        abort_unless($canManage || $this->access->canGrade($me, $course), 403);

        $items = $assessment->items()->with('question.options')->get();

        return Inertia::render('manage/assessments/edit', [
            'course' => $course->only(['id', 'title']),
            'canManage' => $canManage,
            'canGrade' => $this->access->canGrade($me, $course),
            'assessment' => [
                ...$assessment->only([
                    'id', 'title', 'instructions', 'type', 'status', 'time_limit_minutes', 'attempts_allowed',
                    'shuffle_questions', 'shuffle_options', 'pass_percent', 'results_release', 'show_answers', 'lesson_id',
                ]),
                'opens_at' => $assessment->opens_at?->toIso8601String(),
                'closes_at' => $assessment->closes_at?->toIso8601String(),
                'results_published_at' => $assessment->results_published_at?->toIso8601String(),
                'has_attempts' => $assessment->hasBeenTaken(),
                'total_points' => $items->sum(fn (AssessmentQuestion $i) => $i->effectivePoints()),
            ],
            'items' => $items->map(fn (AssessmentQuestion $i) => [
                'question_id' => $i->question_id,
                'points' => $i->points,
                'question' => [...QuestionBankController::question($i->question), 'removed' => $i->question->trashed()],
            ])->values(),
            'banks' => QuestionBank::query()->where('course_id', $course->id)->orderBy('title')->with(['questions' => fn ($q) => $q->with('options')])->get()
                ->map(fn (QuestionBank $b) => [
                    'id' => $b->id,
                    'title' => $b->title,
                    'questions' => $b->questions->map(fn (Question $q) => QuestionBankController::question($q))->values(),
                ])->values(),
            'lessons' => Lesson::query()->where('course_id', $course->id)->where('type', 'quiz')->orderBy('position')->get(['id', 'title']),
            'types' => Assessment::TYPES,
            'placement' => $assessment->isPlacement() ? $this->placementProps($assessment) : null,
        ]);
    }

    public function update(Request $request, Course $course, Assessment $assessment): RedirectResponse
    {
        $this->authorizeManage($request, $course, $assessment);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'type' => ['required', Rule::in(Assessment::TYPES)],
            'status' => ['required', Rule::in(Assessment::STATUSES)],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'attempts_allowed' => ['nullable', 'integer', 'min:1', 'max:100'],
            'shuffle_questions' => ['boolean'],
            'shuffle_options' => ['boolean'],
            'pass_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:opens_at'],
            'results_release' => ['required', Rule::in(Assessment::RELEASES)],
            'show_answers' => ['boolean'],
            'lesson_id' => ['nullable', 'uuid', Rule::exists('lessons', 'id')->where('course_id', $course->id)->where('type', 'quiz')],
        ]);

        if ($data['status'] === 'published' && ! $assessment->items()->exists()) {
            throw ValidationException::withMessages(['status' => __('Add questions before publishing.')]);
        }

        if ($data['type'] === 'placement') {
            // Visitors get their result at once: nothing to grade by hand,
            // no quiz lesson, no held results.
            if ($data['status'] === 'published' && $this->placement->hasManualQuestions($assessment)) {
                throw ValidationException::withMessages(['status' => __('A placement test can only hold questions that are marked automatically. Remove essay and file questions first.')]);
            }
            $data['lesson_id'] = null;
            $data['results_release'] = 'immediate';
        } elseif ($assessment->isPlacement() && $assessment->placementResults()->exists()) {
            throw ValidationException::withMessages(['type' => __('Visitors have taken this placement test; it cannot become another type.')]);
        }

        if (($data['lesson_id'] ?? null) !== null && Assessment::query()->where('lesson_id', $data['lesson_id'])->whereKeyNot($assessment->id)->exists()) {
            throw ValidationException::withMessages(['lesson_id' => __('Another exam already uses this lesson.')]);
        }

        $assessment->update([
            ...$data,
            'opens_at' => isset($data['opens_at']) ? CarbonImmutable::parse($data['opens_at']) : null,
            'closes_at' => isset($data['closes_at']) ? CarbonImmutable::parse($data['closes_at']) : null,
        ]);

        if ($assessment->isPlacement()) {
            $this->placement->ensureCode($assessment);
        }

        return back()->with('status', 'assessment-saved');
    }

    /**
     * Replaces the exam's question list. Locked once a student has started
     * it, so every attempt is scored against the same questions.
     */
    public function questions(Request $request, Course $course, Assessment $assessment): RedirectResponse
    {
        $this->authorizeManage($request, $course, $assessment);
        abort_if($assessment->hasBeenTaken(), 422, __('Students have started this exam; its questions can no longer change.'));

        $data = $request->validate([
            'items' => ['present', 'array', 'max:300'],
            'items.*.question_id' => ['required', 'uuid', 'distinct', Rule::exists('questions', 'id')->where('course_id', $course->id)->whereNull('deleted_at')],
            'items.*.points' => ['nullable', 'numeric', 'min:0.25', 'max:1000'],
        ]);

        DB::transaction(function () use ($assessment, $course, $data) {
            $assessment->items()->delete();
            foreach (array_values($data['items']) as $i => $item) {
                AssessmentQuestion::query()->create([
                    'course_id' => $course->id,
                    'assessment_id' => $assessment->id,
                    'question_id' => $item['question_id'],
                    'points' => $item['points'] ?? null,
                    'position' => $i,
                ]);
            }

            if ($data['items'] === [] && $assessment->status === 'published') {
                $assessment->update(['status' => 'draft']);
            }
        });

        return back()->with('status', 'questions-saved');
    }

    public function destroy(Request $request, Course $course, Assessment $assessment): RedirectResponse
    {
        $this->authorizeManage($request, $course, $assessment);

        if ($assessment->hasBeenTaken()) {
            // Keep attempts and results; the exam just disappears from lists.
            $assessment->delete();
        } else {
            DB::transaction(function () use ($assessment) {
                $assessment->items()->delete();
                $assessment->forceDelete();
            });
        }

        return to_route('manage.assessments.index', $course)->with('status', 'assessment-deleted');
    }

    public function release(Request $request, Course $course, Assessment $assessment, Grader $grader): RedirectResponse
    {
        abort_unless($assessment->course_id === $course->id, 404);
        abort_unless($this->access->canGrade($this->context->membershipFor($request->user()->id), $course), 403);

        $request->boolean('withdraw') ? $grader->withdraw($assessment) : $grader->release($assessment);

        return back()->with('status', $request->boolean('withdraw') ? 'results-withdrawn' : 'results-released');
    }

    /**
     * Replaces a placement test's score bands and the courses each suggests.
     */
    public function bands(Request $request, Course $course, Assessment $assessment): RedirectResponse
    {
        $this->authorizeManage($request, $course, $assessment);
        abort_unless($assessment->isPlacement(), 404);

        $data = $request->validate([
            'bands' => ['present', 'array', 'max:10'],
            'bands.*.min_percent' => ['required', 'integer', 'min:0', 'max:100', 'distinct'],
            'bands.*.label' => ['required', 'string', 'max:120'],
            'bands.*.message' => ['nullable', 'string', 'max:2000'],
            'bands.*.course_ids' => ['present', 'array', 'max:12'],
            'bands.*.course_ids.*' => ['uuid', Rule::exists('courses', 'id')->where('status', 'published')->whereNull('deleted_at')],
        ]);

        DB::transaction(function () use ($assessment, $data) {
            $assessment->bands()->delete();
            $rows = $data['bands'];
            usort($rows, fn (array $x, array $y) => $x['min_percent'] <=> $y['min_percent']);
            foreach ($rows as $row) {
                $band = PlacementBand::query()->create([
                    'assessment_id' => $assessment->id,
                    'min_percent' => $row['min_percent'],
                    'label' => $row['label'],
                    'message' => $row['message'] ?? null,
                ]);
                foreach (array_values(array_unique($row['course_ids'])) as $i => $courseId) {
                    PlacementBandCourse::query()->create(['band_id' => $band->id, 'course_id' => $courseId, 'position' => $i]);
                }
            }
        });

        return back()->with('status', 'bands-saved');
    }

    /** @return array<string, mixed> */
    private function placementProps(Assessment $assessment): array
    {
        $code = $this->placement->ensureCode($assessment);

        return [
            'url' => route('placement.show', $code),
            'bands' => $assessment->bands()->get()->map(fn (PlacementBand $b) => [
                'min_percent' => $b->min_percent,
                'label' => $b->label,
                'message' => $b->message,
                'course_ids' => PlacementBandCourse::query()->where('band_id', $b->id)->orderBy('position')->pluck('course_id')->values(),
            ])->values(),
            'courses' => Course::query()->where('status', 'published')->orderBy('title')->get(['id', 'title']),
            'results' => $assessment->placementResults()->with(['membership.user:id,name,email', 'band:id,label'])->latest()->limit(50)->get()
                ->map(fn (PlacementResult $r) => [
                    'id' => $r->id,
                    'percent' => $r->percent,
                    'band' => $r->band?->label,
                    'name' => $r->membership?->user?->name,
                    'email' => $r->membership?->user?->email,
                    'taken_at' => $r->created_at->toIso8601String(),
                ])->values(),
            'results_count' => $assessment->placementResults()->count(),
        ];
    }

    private function authorizeManage(Request $request, Course $course, ?Assessment $assessment = null): ?string
    {
        abort_if($assessment !== null && $assessment->course_id !== $course->id, 404);
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->access->canManage($me, $course), 403);

        return $me?->id;
    }
}
