<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Features\StudyAssistant;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Services\Progression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The study assistant on a lesson page, for students who may open the
 * lesson (and staff, to try it). Returns JSON; stores no text.
 */
class StudyAssistantController extends Controller
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly Progression $progression,
        private readonly StudyAssistant $assistant,
        private readonly AiGateway $ai,
    ) {}

    /**
     * What the lesson page needs, or null when the assistant is not shown.
     *
     * @return array{available: bool, reason: string|null, left: int}|null
     */
    public static function pageProps(?Membership $me): ?array
    {
        if ($me === null) {
            return null;
        }
        $gateway = app(AiGateway::class);
        $status = $gateway->status();
        if (! $status['configured'] || ! $status['in_plan'] || ! $status['enabled']) {
            return null;
        }
        $left = max(0, $status['student_daily_cap'] - $gateway->questionsToday($me));

        return [
            'available' => $status['reason'] === null && $left > 0,
            'reason' => $status['reason'] ?? ($left === 0 ? 'daily_cap' : null),
            'left' => $left,
        ];
    }

    public function ask(Request $request, string $course, string $lesson): JsonResponse
    {
        $courseModel = Course::query()->where('slug', $course)->firstOrFail();
        $lessonModel = Lesson::query()->whereKey($lesson)->where('course_id', $courseModel->id)->firstOrFail();
        $me = $this->access->membership($request->user()->id);
        abort_if($me === null, 404);
        $staff = $this->access->canEdit($me, $courseModel);
        $enrollment = $staff ? null : $this->access->enrollmentOf($me, $courseModel);
        abort_unless($staff || ($enrollment !== null && $enrollment->grantsAccess() && $this->progression->canOpen($courseModel, $lessonModel, $enrollment)), 404);

        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:'.StudyAssistant::MAX_QUESTION_CHARS],
            'history' => ['array', 'max:'.StudyAssistant::MAX_HISTORY],
            'history.*.role' => ['required', Rule::in(['user', 'assistant'])],
            'history.*.content' => ['required', 'string', 'max:6000'],
        ]);

        // Only lessons this person may open now go to the model.
        $open = collect($this->progression->outline($courseModel, $enrollment, $staff))
            ->flatMap(fn (array $s) => $s['lessons'])
            ->filter(fn (array $l) => in_array($l['state'], ['available', 'completed'], true))
            ->map(fn (array $l): string => (string) $l['id'])
            ->all();

        try {
            $answer = $this->assistant->answer($courseModel, $lessonModel, array_values($open), $data['question'], array_values($data['history'] ?? []), $me);
        } catch (AiUnavailable $e) {
            return response()->json(['error' => $e->reason], 409);
        } catch (AiFailed) {
            return response()->json(['error' => 'failed'], 502);
        }

        $left = max(0, $this->ai->status()['student_daily_cap'] - $this->ai->questionsToday($me));

        return response()->json(['answer' => $answer, 'left' => $left]);
    }
}
