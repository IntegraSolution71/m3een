<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Membership;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Notifications\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manual grading and releasing results.
 *
 * A grader scores essay and file answers and may override any automatic
 * score (a short answer spelled another way, say). Once every answer has a
 * score the attempt is graded; grading again later updates the total.
 * Every grading is written to the audit log.
 */
class Grader
{
    public function __construct(
        private readonly AttemptService $attempts,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param  array<string, array{score?: float|int|string|null, feedback?: string|null}>  $marks  by answer id
     */
    public function grade(Attempt $attempt, array $marks, Membership $grader): Attempt
    {
        if ($attempt->isOpen()) {
            throw ValidationException::withMessages(['marks' => __('The student has not handed this attempt in yet.')]);
        }

        return DB::transaction(function () use ($attempt, $marks, $grader) {
            $wasGraded = $attempt->status === Attempt::GRADED;
            $answers = $attempt->answers()->get()->keyBy('id');
            $changes = [];

            foreach ($marks as $answerId => $mark) {
                /** @var AttemptAnswer|null $answer */
                $answer = $answers->get($answerId);
                if ($answer === null) {
                    throw ValidationException::withMessages(['marks' => __('That answer is not part of this attempt.')]);
                }

                $score = $mark['score'] ?? null;
                if ($score !== null && $score !== '') {
                    $score = round((float) $score, 2);
                    if ($score < 0 || $score > $answer->points) {
                        throw ValidationException::withMessages(["marks.{$answerId}.score" => __('The score must be between 0 and :max.', ['max' => $answer->points])]);
                    }
                } else {
                    $score = null;
                }

                $answer->forceFill([
                    'manual_score' => $score,
                    'feedback' => isset($mark['feedback']) ? mb_substr(trim((string) $mark['feedback']), 0, 5000) ?: null : null,
                ]);

                if ($answer->isDirty()) {
                    $changes[$answer->question_id] = ['score' => $score];
                    $answer->forceFill(['graded_by' => $grader->id, 'graded_at' => now()])->save();
                }
            }

            $attempt->load('answers');
            if ($attempt->answers->every(fn (AttemptAnswer $a) => $a->score() !== null)) {
                $this->attempts->finalize($attempt, $grader->id);
            }

            if ($changes !== []) {
                $this->audit->record('attempts.graded', $attempt, after: ['answers' => $changes, 'score' => $attempt->score]);
            }

            // Tell the student once, when the marking is finished and they may see it.
            if (! $wasGraded && $attempt->status === Attempt::GRADED && $attempt->assessment->resultsReleased()) {
                $this->notifier->send([$attempt->student_membership_id], 'attempt_graded', [
                    'title' => $attempt->assessment->title,
                ], '/attempts/'.$attempt->id);
            }

            return $attempt;
        });
    }

    /** Lets students (and their parents) see the scores of a "manual" exam. */
    public function release(Assessment $assessment): void
    {
        if ($assessment->results_published_at !== null) {
            return;
        }

        $assessment->forceFill(['results_published_at' => now()])->save();
        app(Webhooks::class)->emit('results.released', [
            'assessment_id' => $assessment->id,
            'title' => $assessment->title,
            'course_id' => $assessment->course_id,
        ]);

        // Results held back until now: tell the students whose attempts are marked.
        if ($assessment->results_release !== 'immediate') {
            $students = $assessment->attempts()
                ->where('status', Attempt::GRADED)
                ->distinct()
                ->pluck('student_membership_id')
                ->map(fn ($id): string => (string) $id)
                ->all();

            $this->notifier->send(array_values($students), 'results_released', [
                'title' => $assessment->title,
            ], '/learn/'.$assessment->course->slug.'/exams/'.$assessment->id);
        }
    }

    /** Hides the scores again, for a mistake caught after release. */
    public function withdraw(Assessment $assessment): void
    {
        $assessment->forceFill(['results_published_at' => null])->save();
    }
}
