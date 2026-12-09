<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Membership;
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

            return $attempt;
        });
    }

    /** Lets students (and their parents) see the scores of a "manual" exam. */
    public function release(Assessment $assessment): void
    {
        if ($assessment->results_published_at === null) {
            $assessment->forceFill(['results_published_at' => now()])->save();
        }
    }

    /** Hides the scores again, for a mistake caught after release. */
    public function withdraw(Assessment $assessment): void
    {
        $assessment->forceFill(['results_published_at' => null])->save();
    }
}
