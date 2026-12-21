<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Features\EssayFeedback;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Services\AssessmentAccess;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A suggested score and feedback for one essay answer, for the grader to
 * use or ignore (grading.manage on the course). Returns JSON; saves nothing.
 */
class AiGradingController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AssessmentAccess $access,
        private readonly EssayFeedback $feedback,
    ) {}

    public function suggest(Request $request, Course $course, Assessment $assessment, Attempt $attempt, AttemptAnswer $answer): JsonResponse
    {
        abort_unless($assessment->course_id === $course->id && $attempt->assessment_id === $assessment->id && $answer->attempt_id === $attempt->id, 404);
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->access->canGrade($me, $course), 403);

        $question = $answer->question;
        abort_unless($question->type === 'essay', 422, __('AI suggestions are for written answers only.'));
        if (trim((string) $answer->text) === '') {
            return response()->json(['error' => 'blank'], 422);
        }

        try {
            $suggestion = $this->feedback->suggest($question->body, $question->explanation, (float) $answer->points, (string) $answer->text, $me);
        } catch (AiUnavailable $e) {
            return response()->json(['error' => $e->reason], 409);
        } catch (AiFailed) {
            return response()->json(['error' => 'failed'], 502);
        }

        return response()->json($suggestion);
    }
}
