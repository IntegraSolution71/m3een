<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionOption;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * After an exam: question analysis, regrading a faulty question and the
 * attempts as rows for a CSV download.
 *
 * Analysis counts handed-in attempts (submitted or graded). For each
 * question: how many answered it, how many got full marks (facility), the
 * average score, and, with at least 6 graded attempts, a discrimination
 * index: the share of the top 27% (by total score) who got it right minus
 * the share of the bottom 27%. A low or negative index often means a
 * faulty question or answer key.
 */
class ExamReview
{
    public function __construct(private readonly AttemptService $attempts) {}

    /** @return list<array<string, mixed>> */
    public function analysis(Assessment $assessment): array
    {
        $attempts = Attempt::query()
            ->where('assessment_id', $assessment->id)
            ->whereIn('status', [Attempt::SUBMITTED, Attempt::GRADED])
            ->get(['id', 'status', 'score', 'max_score']);

        $answers = AttemptAnswer::query()
            ->whereIn('attempt_id', $attempts->pluck('id'))
            ->get(['attempt_id', 'question_id', 'selected_option_ids', 'text', 'file_id', 'points', 'auto_score', 'manual_score'])
            ->groupBy('question_id');

        [$top, $bottom] = $this->extremes($attempts);

        $items = $assessment->items()->with(['question' => fn ($q) => $q->with('options')])->orderBy('position')->get();

        return array_values($items->map(function (AssessmentQuestion $item, int $i) use ($answers, $top, $bottom) {
            $question = $item->question;
            /** @var Collection<int, AttemptAnswer> $rows */
            $rows = $answers->get($item->question_id) ?? collect();
            $scored = $rows->filter(fn (AttemptAnswer $a) => $a->score() !== null);
            $right = fn (AttemptAnswer $a) => $a->score() !== null && $a->points > 0 && $a->score() >= $a->points;
            $blank = $rows->filter(fn (AttemptAnswer $a) => ($a->selected_option_ids ?? []) === [] && trim((string) $a->text) === '' && $a->file_id === null)->count();

            $discrimination = null;
            if ($top !== [] && $bottom !== []) {
                $share = fn (array $ids) => $rows->whereIn('attempt_id', $ids)->filter($right)->count() / count($ids);
                $discrimination = round($share($top) - $share($bottom), 2);
            }

            return [
                'item_id' => $item->id,
                'question_id' => $question->id,
                'number' => $i + 1,
                'type' => $question->type,
                'body' => $question->body,
                'points' => $item->effectivePoints(),
                'manual' => $question->isManual(),
                'award_full_marks' => $item->award_full_marks,
                'answered' => $rows->count() - $blank,
                'blank' => $blank,
                'scored' => $scored->count(),
                'correct' => $scored->filter($right)->count(),
                'facility' => $scored->isEmpty() ? null : (int) round(100 * $scored->filter($right)->count() / $scored->count()),
                'average' => $scored->isEmpty() ? null : round((float) $scored->avg(fn (AttemptAnswer $a): float => (float) $a->score()), 2),
                'discrimination' => $discrimination,
                'options' => $question->isChoice() ? $question->options->sortBy('position')->map(fn (QuestionOption $o) => [
                    'id' => $o->id,
                    'text' => $o->text,
                    'is_correct' => $o->is_correct,
                    'chosen' => $rows->filter(fn (AttemptAnswer $a) => in_array($o->id, $a->selected_option_ids ?? [], true))->count(),
                ])->values()->all() : [],
                'accepted_answers' => $question->type === 'short' ? ($question->accepted_answers ?? []) : null,
                // The most common short answers that scored nothing: candidates to accept.
                'wrong_answers' => $question->type === 'short' ? $rows
                    ->filter(fn (AttemptAnswer $a) => $a->score() === 0.0 && trim((string) $a->text) !== '')
                    ->countBy(fn (AttemptAnswer $a) => AnswerChecker::normalise((string) $a->text))
                    ->sortDesc()->take(5)
                    ->map(fn (int $count, string $text) => ['text' => $text, 'count' => $count])
                    ->values()->all() : null,
            ];
        })->all());
    }

    /**
     * Changes a question's answer key or gives everyone full marks for it,
     * then marks every handed-in answer again. A new key applies wherever
     * the question is used in this course's exams; full marks apply to this
     * exam only. Grader-marked questions (essay, file) are graded by hand.
     *
     * @param  array{correct_option_ids?: list<string>|null, accepted_answers?: list<string>|null, award_full_marks?: bool|null}  $change
     * @return int attempts re-marked
     */
    public function regrade(AssessmentQuestion $item, array $change): int
    {
        $question = $item->question()->with('options')->firstOrFail();
        if ($question->isManual()) {
            throw ValidationException::withMessages(['regrade' => __('Essay and file questions are graded by hand.')]);
        }

        return DB::transaction(function () use ($item, $question, $change) {
            $keyChanged = false;

            if (($ids = $change['correct_option_ids'] ?? null) !== null) {
                $this->changeOptions($question, $ids);
                $keyChanged = true;
            }

            if (($accepted = $change['accepted_answers'] ?? null) !== null) {
                if ($question->type !== 'short') {
                    throw ValidationException::withMessages(['accepted_answers' => __('Only short-answer questions have accepted answers.')]);
                }
                $question->forceFill(['accepted_answers' => $accepted])->save();
                $keyChanged = true;
            }

            if (array_key_exists('award_full_marks', $change) && $change['award_full_marks'] !== null) {
                $item->forceFill(['award_full_marks' => (bool) $change['award_full_marks']])->save();
            }

            $question->load('options');
            $answers = AttemptAnswer::query()
                ->where('question_id', $question->id)
                ->whereHas('attempt', fn ($q) => $q
                    ->whereIn('status', [Attempt::SUBMITTED, Attempt::GRADED])
                    ->when(! $keyChanged, fn ($w) => $w->where('assessment_id', $item->assessment_id)))
                ->with('attempt')
                ->get();

            $fullMarks = [];
            foreach ($answers as $answer) {
                $assessmentId = $answer->attempt->assessment_id;
                $fullMarks[$assessmentId] ??= $this->attempts->fullMarksQuestions($assessmentId);
                $answer->setRelation('question', $question);
                $this->attempts->mark($answer, in_array($question->id, $fullMarks[$assessmentId], true));
            }

            $attempts = $answers->pluck('attempt')->unique('id');
            foreach ($attempts as $attempt) {
                /** @var Attempt $attempt */
                $all = $attempt->answers()->get();
                if ($attempt->status === Attempt::GRADED || $all->every(fn (AttemptAnswer $a) => $a->score() !== null)) {
                    $this->attempts->finalize($attempt);
                }
            }

            return $attempts->count();
        });
    }

    /** @return list<list<string|int|float|null>> */
    public function csvRows(Assessment $assessment): array
    {
        $rows = [['student', 'email', 'attempt', 'status', 'started_at', 'submitted_at', 'score', 'max_score', 'percent', 'passed']];

        Attempt::query()
            ->where('assessment_id', $assessment->id)
            ->with('student.user:id,name,email')
            ->orderBy('started_at')
            ->get()
            ->each(function (Attempt $a) use (&$rows) {
                $rows[] = [
                    self::cell($a->student?->user->name),
                    self::cell($a->student?->user->email),
                    $a->number,
                    $a->status,
                    $a->started_at->toIso8601String(),
                    $a->submitted_at?->toIso8601String(),
                    $a->score,
                    $a->max_score,
                    $a->percent(),
                    $a->passed === null ? null : ($a->passed ? 'yes' : 'no'),
                ];
            });

        return $rows;
    }

    /** A cell that a spreadsheet will not run as a formula. */
    private static function cell(?string $value): ?string
    {
        return $value === null ? null : (string) preg_replace('/^[=+\-@\t\r]/', "'$0", $value);
    }

    /** @param list<string> $ids */
    private function changeOptions(Question $question, array $ids): void
    {
        if (! $question->isChoice()) {
            throw ValidationException::withMessages(['correct_option_ids' => __('Only choice questions have options.')]);
        }

        $known = $question->options->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $ids = array_values(array_unique($ids));
        if ($ids === [] || array_diff($ids, $known) !== [] || ($question->type !== 'multiple' && count($ids) !== 1)) {
            throw ValidationException::withMessages(['correct_option_ids' => $question->type === 'multiple'
                ? __('Choose at least one right option.')
                : __('Choose exactly one right option.')]);
        }

        foreach ($question->options as $option) {
            $option->forceFill(['is_correct' => in_array((string) $option->id, $ids, true)])->save();
        }
    }

    /**
     * The top and bottom 27% of graded attempts by score, when there are
     * at least 6 of them.
     *
     * @param  Collection<int, Attempt>  $attempts
     * @return array{0: list<string>, 1: list<string>}
     */
    private function extremes(Collection $attempts): array
    {
        $graded = $attempts->where('status', Attempt::GRADED)->sortByDesc(fn (Attempt $a) => $a->max_score > 0 ? $a->score / $a->max_score : 0)->values();
        if ($graded->count() < 6) {
            return [[], []];
        }

        $k = max(1, (int) round($graded->count() * 0.27));

        return [
            array_values($graded->take($k)->pluck('id')->map(fn ($id): string => (string) $id)->all()),
            array_values($graded->slice(-$k)->pluck('id')->map(fn ($id): string => (string) $id)->all()),
        ];
    }
}
