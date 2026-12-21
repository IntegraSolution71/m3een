<?php

namespace App\Modules\Assessments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Assessments\Services\AttemptService;
use App\Modules\Assessments\Services\Grader;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An exam's attempts and grading one attempt (grading.manage on the
 * course; people who build the exam may look but not grade).
 */
class GradingController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly AttemptService $attempts,
    ) {}

    public function index(Request $request, Course $course, Assessment $assessment): Response
    {
        $me = $this->authorizeView($request, $course, $assessment);

        $attempts = Attempt::query()
            ->where('assessment_id', $assessment->id)
            ->with('student.user:id,name,email')
            ->orderByDesc('started_at')
            ->get()
            ->map(fn (Attempt $a) => $this->attempts->closeIfExpired($a));

        return Inertia::render('manage/assessments/attempts', [
            'course' => $course->only(['id', 'title']),
            'assessment' => [
                ...$assessment->only(['id', 'title', 'type', 'status', 'pass_percent', 'results_release']),
                'results_published_at' => $assessment->results_published_at?->toIso8601String(),
            ],
            'canGrade' => $this->access->canGrade($me, $course),
            'attempts' => $attempts->map(fn (Attempt $a) => [
                'id' => $a->id,
                'name' => $a->student?->user->name,
                'email' => $a->student?->user->email,
                'number' => $a->number,
                'status' => $a->status,
                'started_at' => $a->started_at->toIso8601String(),
                'submitted_at' => $a->submitted_at?->toIso8601String(),
                'auto_submitted' => $a->auto_submitted,
                'score' => $a->score,
                'max_score' => $a->max_score,
                'percent' => $a->percent(),
                'passed' => $a->passed,
            ])->values(),
        ]);
    }

    public function show(Request $request, Course $course, Assessment $assessment, Attempt $attempt): Response
    {
        $me = $this->authorizeView($request, $course, $assessment, $attempt);
        $attempt = $this->attempts->closeIfExpired($attempt);
        $attempt->load('student.user:id,name');

        return Inertia::render('manage/assessments/grade', [
            'course' => $course->only(['id', 'title']),
            'assessment' => $assessment->only(['id', 'title', 'pass_percent']),
            'canGrade' => $this->access->canGrade($me, $course),
            'attempt' => [
                ...AttemptPresenter::summary($attempt),
                'name' => $attempt->student?->user->name,
            ],
            'questions' => AttemptPresenter::questions($attempt, withKey: true),
            // Show "Suggest with AI" on essay answers when AI can run.
            'aiFeedback' => $this->access->canGrade($me, $course) && app(AiGateway::class)->status()['available'],
        ]);
    }

    public function grade(Request $request, Course $course, Assessment $assessment, Attempt $attempt, Grader $grader): RedirectResponse
    {
        abort_unless($assessment->course_id === $course->id && $attempt->assessment_id === $assessment->id, 404);
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->access->canGrade($me, $course), 403);

        $data = $request->validate([
            'marks' => ['required', 'array', 'max:300'],
            'marks.*.score' => ['nullable', 'numeric', 'min:0'],
            'marks.*.feedback' => ['nullable', 'string', 'max:5000'],
        ]);

        $grader->grade($attempt, $data['marks'], $me);

        return back()->with('status', 'attempt-graded');
    }

    private function authorizeView(Request $request, Course $course, Assessment $assessment, ?Attempt $attempt = null): ?Membership
    {
        abort_unless($assessment->course_id === $course->id, 404);
        abort_if($attempt !== null && $attempt->assessment_id !== $assessment->id, 404);
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->access->isStaff($me, $course), 403);

        return $me;
    }
}
