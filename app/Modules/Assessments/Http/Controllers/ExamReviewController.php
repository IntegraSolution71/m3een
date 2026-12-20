<?php

namespace App\Modules\Assessments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\ExtraAttempt;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Assessments\Services\ExamReview;
use App\Modules\Audit\AuditLogger;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * After an exam: question analysis and regrading, the attempts as a CSV
 * file, and an extra attempt for one student. Course staff may look;
 * changing marks or attempts needs grading.manage on the course.
 */
class ExamReviewController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly ExamReview $review,
    ) {}

    public function analysis(Request $request, Course $course, Assessment $assessment): Response
    {
        $me = $this->staff($request, $course, $assessment);

        return Inertia::render('manage/assessments/analysis', [
            'course' => $course->only(['id', 'title']),
            'assessment' => $assessment->only(['id', 'title']),
            'canGrade' => $this->access->canGrade($me, $course),
            'handedIn' => Attempt::query()->where('assessment_id', $assessment->id)->whereIn('status', [Attempt::SUBMITTED, Attempt::GRADED])->count(),
            'items' => $this->review->analysis($assessment),
        ]);
    }

    public function csv(Request $request, Course $course, Assessment $assessment, AuditLogger $audit): StreamedResponse
    {
        $this->staff($request, $course, $assessment);
        $rows = $this->review->csvRows($assessment);
        $audit->record('assessments.attempts_exported', $assessment, after: ['rows' => count($rows) - 1]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '');
            }
            fclose($out);
        }, 'attempts-'.(Str::slug($assessment->title) ?: $assessment->id).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function regrade(Request $request, Course $course, Assessment $assessment, string $question, AuditLogger $audit): RedirectResponse
    {
        $this->grader($request, $course, $assessment);
        $item = AssessmentQuestion::query()->where('assessment_id', $assessment->id)->where('question_id', $question)->firstOrFail();

        $data = $request->validate([
            'correct_option_ids' => ['nullable', 'array', 'max:20'],
            'correct_option_ids.*' => ['uuid'],
            'accepted_answers' => ['nullable', 'array', 'min:1', 'max:30'],
            'accepted_answers.*' => ['string', 'min:1', 'max:200'],
            'award_full_marks' => ['nullable', 'boolean'],
        ]);

        $before = ['award_full_marks' => $item->award_full_marks];
        $count = $this->review->regrade($item, $data);
        $audit->record('assessments.regraded', $assessment, before: $before, after: [...$data, 'question_id' => $question, 'attempts' => $count]);

        return back()->with('status', 'regraded');
    }

    public function extraAttempt(Request $request, Course $course, Assessment $assessment, Attempt $attempt): RedirectResponse
    {
        $me = $this->grader($request, $course, $assessment);
        abort_unless($attempt->assessment_id === $assessment->id, 404);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        ExtraAttempt::query()->create([
            'assessment_id' => $assessment->id,
            'student_membership_id' => $attempt->student_membership_id,
            'granted_by' => $me->id,
            'reason' => $data['reason'] ?? null,
        ]);

        return back()->with('status', 'extra-attempt');
    }

    private function staff(Request $request, Course $course, Assessment $assessment): ?Membership
    {
        abort_unless($assessment->course_id === $course->id && ! $assessment->isPlacement(), 404);
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->access->isStaff($me, $course), 403);

        return $me;
    }

    private function grader(Request $request, Course $course, Assessment $assessment): Membership
    {
        abort_unless($assessment->course_id === $course->id && ! $assessment->isPlacement(), 404);
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($me !== null && $this->access->canGrade($me, $course), 403);

        return $me;
    }
}
