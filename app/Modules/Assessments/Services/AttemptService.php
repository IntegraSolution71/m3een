<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\ExtraAttempt;
use App\Modules\Assessments\Models\Question;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantFileStore;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\Progression;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starting, answering and handing in an attempt.
 *
 * - Starting fixes the attempt's layout (question and option order,
 *   shuffled when the exam says so) and each question's points, so later
 *   edits to the exam do not change an attempt already under way.
 * - The deadline is the time limit after the start, or the exam's closing
 *   time if that comes first. Saves are accepted for GRACE_SECONDS after
 *   the deadline (a slow connection); after that the attempt is handed in
 *   with what was saved, the next time anyone opens it.
 * - Handing in grades what can be graded automatically. With no essay or
 *   file answer left to grade the attempt is graded at once.
 */
class AttemptService
{
    public const int GRACE_SECONDS = 30;

    public function __construct(
        private readonly AnswerChecker $checker,
        private readonly Progression $progression,
        private readonly TenantFileStore $files,
    ) {}

    public function attemptsUsed(Assessment $assessment, Membership $student): int
    {
        return Attempt::query()
            ->where('assessment_id', $assessment->id)
            ->where('student_membership_id', $student->id)
            ->count();
    }

    public function openAttempt(Assessment $assessment, Membership $student): ?Attempt
    {
        $attempt = Attempt::query()
            ->where('assessment_id', $assessment->id)
            ->where('student_membership_id', $student->id)
            ->where('status', Attempt::IN_PROGRESS)
            ->first();

        return $attempt === null ? null : $this->closeIfExpired($attempt);
    }

    /**
     * Starts an attempt. Access was checked by the caller; this re-checks
     * the attempt count under a lock, so two clicks make one attempt.
     */
    public function start(Assessment $assessment, Membership $student): Attempt
    {
        return DB::transaction(function () use ($assessment, $student) {
            Membership::query()->whereKey($student->id)->lockForUpdate()->first();

            $open = Attempt::query()
                ->where('assessment_id', $assessment->id)
                ->where('student_membership_id', $student->id)
                ->where('status', Attempt::IN_PROGRESS)
                ->first();
            if ($open !== null) {
                return $open;
            }

            $used = $this->attemptsUsed($assessment, $student);
            $allowed = $this->allowedFor($assessment, $student);
            if ($allowed !== null && $used >= $allowed) {
                throw ValidationException::withMessages(['attempt' => __('You have used every attempt for this exam.')]);
            }

            $items = $assessment->items()->with(['question' => fn ($q) => $q->withoutTrashed()->with('options')])->get()
                ->filter(fn (AssessmentQuestion $item) => $item->question !== null && ! $item->question->trashed());

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['attempt' => __('This exam has no questions yet.')]);
            }

            if ($assessment->shuffle_questions) {
                $items = $items->shuffle();
            }

            $layout = $items->map(fn (AssessmentQuestion $item) => [
                'question_id' => $item->question_id,
                'option_ids' => $item->question->options
                    ->when($assessment->shuffle_options && $item->question->type !== 'true_false', fn ($o) => $o->shuffle())
                    ->pluck('id')->map(fn ($id): string => (string) $id)->values()->all(),
            ])->values()->all();

            $now = now();
            $deadline = $assessment->time_limit_minutes === null ? null : $now->addMinutes($assessment->time_limit_minutes);
            if ($assessment->closes_at !== null && ($deadline === null || $assessment->closes_at->lessThan($deadline))) {
                $deadline = $assessment->closes_at;
            }

            $attempt = Attempt::query()->create([
                'assessment_id' => $assessment->id,
                'student_membership_id' => $student->id,
                'number' => $used + 1,
                'started_at' => $now,
                'deadline_at' => $deadline,
                'layout' => $layout,
                'max_score' => $items->sum(fn (AssessmentQuestion $item) => $item->effectivePoints()),
            ]);

            foreach ($items as $item) {
                AttemptAnswer::query()->create([
                    'attempt_id' => $attempt->id,
                    'question_id' => $item->question_id,
                    'points' => $item->effectivePoints(),
                ]);
            }

            return $attempt;
        });
    }

    /**
     * Saves answers while the attempt is open. Unknown questions or options
     * are refused rather than ignored.
     *
     * @param  array<string, array{option_ids?: list<string>|null, text?: string|null}>  $answers
     */
    public function save(Attempt $attempt, array $answers): Attempt
    {
        $this->ensureWritable($attempt);
        $layout = collect($attempt->layout)->keyBy('question_id');
        $questions = Question::withTrashed()->whereIn('id', $layout->keys())->get()->keyBy('id');

        DB::transaction(function () use ($attempt, $answers, $layout, $questions) {
            foreach ($answers as $questionId => $answer) {
                $question = $questions->get($questionId);
                if ($question === null || ! $layout->has($questionId)) {
                    throw ValidationException::withMessages(['answers' => __('That question is not part of this attempt.')]);
                }

                $values = [];
                if ($question->isChoice()) {
                    $chosen = array_values(array_unique(array_map('strval', $answer['option_ids'] ?? [])));
                    if (array_diff($chosen, $layout[$questionId]['option_ids']) !== []
                        || ($question->type !== 'multiple' && count($chosen) > 1)) {
                        throw ValidationException::withMessages(['answers' => __('That option is not part of this question.')]);
                    }
                    $values['selected_option_ids'] = $chosen;
                } elseif ($question->type !== 'file') {
                    $values['text'] = isset($answer['text']) ? mb_substr((string) $answer['text'], 0, 20000) : null;
                }

                AttemptAnswer::query()
                    ->where('attempt_id', $attempt->id)
                    ->where('question_id', $questionId)
                    ->update($values);
            }
        });

        return $attempt;
    }

    /** Attaches a file answer, replacing an earlier one. */
    public function attachFile(Attempt $attempt, Question $question, UploadedFile $upload, string $userId): AttemptAnswer
    {
        $this->ensureWritable($attempt);
        abort_unless($question->type === 'file', 422);

        $answer = AttemptAnswer::query()->where('attempt_id', $attempt->id)->where('question_id', $question->id)->firstOrFail();

        return DB::transaction(function () use ($answer, $upload, $userId) {
            $previous = $answer->file;
            $file = $this->files->store($upload, 'answer_file', $userId);
            $answer->forceFill(['file_id' => $file->id])->save();
            $this->files->delete($previous);

            return $answer;
        });
    }

    /** Hands the attempt in. Idempotent: an attempt already handed in is returned as it is. */
    public function submit(Attempt $attempt, bool $byClock = false): Attempt
    {
        return DB::transaction(function () use ($attempt, $byClock) {
            /** @var Attempt $locked */
            $locked = Attempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                return $locked;
            }

            $answers = $locked->answers()->with(['question' => fn ($q) => $q->with('options')])->get();
            $fullMarks = $this->fullMarksQuestions($locked->assessment_id);
            foreach ($answers as $answer) {
                $this->mark($answer, in_array($answer->question_id, $fullMarks, true));
            }

            $locked->forceFill([
                'status' => Attempt::SUBMITTED,
                'submitted_at' => $byClock && $locked->deadline_at !== null ? $locked->deadline_at : now(),
                'auto_submitted' => $byClock,
            ])->save();

            if ($answers->every(fn (AttemptAnswer $a) => $a->score() !== null)) {
                $this->finalize($locked);
            }

            return $locked;
        });
    }

    /**
     * Sets the automatic score of one answer. A question the staff gave
     * everyone full marks for (after a regrade) scores its full points.
     */
    public function mark(AttemptAnswer $answer, bool $fullMarks = false): void
    {
        $question = $answer->question;
        $score = $fullMarks && ! $question->isManual()
            ? $answer->points
            : $this->checker->score($question, $question->options, $answer->points, $answer->selected_option_ids, $answer->text);

        // An essay or file question left blank needs no grader.
        if ($score === null && $question->isManual() && trim((string) $answer->text) === '' && $answer->file_id === null) {
            $score = 0.0;
        }

        $answer->forceFill(['auto_score' => $score])->save();
    }

    /** @return list<string> question ids the staff gave everyone full marks for in this exam */
    public function fullMarksQuestions(string $assessmentId): array
    {
        return array_values(AssessmentQuestion::query()
            ->where('assessment_id', $assessmentId)
            ->where('award_full_marks', true)
            ->pluck('question_id')
            ->map(fn ($id): string => (string) $id)
            ->all());
    }

    /** Extra attempts staff gave this student at this exam. */
    public function extraAttempts(Assessment $assessment, Membership $student): int
    {
        return ExtraAttempt::query()
            ->where('assessment_id', $assessment->id)
            ->where('student_membership_id', $student->id)
            ->count();
    }

    /** How many attempts this student may make in all; null means no limit. */
    public function allowedFor(Assessment $assessment, ?Membership $student): ?int
    {
        if ($assessment->attempts_allowed === null) {
            return null;
        }

        return $assessment->attempts_allowed + ($student === null ? 0 : $this->extraAttempts($assessment, $student));
    }

    /** Hands in an attempt whose time is up. */
    public function closeIfExpired(Attempt $attempt): Attempt
    {
        if ($attempt->isOpen() && $attempt->timeIsUp(self::GRACE_SECONDS)) {
            return $this->submit($attempt, byClock: true);
        }

        return $attempt;
    }

    /**
     * Totals the scores and marks the attempt graded. Passing (or finishing,
     * with no pass mark) completes the exam's quiz lesson.
     */
    public function finalize(Attempt $attempt, ?string $gradedBy = null): Attempt
    {
        $answers = $attempt->answers()->get();
        $score = round($answers->sum(fn (AttemptAnswer $a) => $a->score() ?? 0.0), 2);
        $assessment = $attempt->assessment;
        $percent = $attempt->max_score > 0 ? $score * 100 / $attempt->max_score : 0;

        $attempt->forceFill([
            'status' => Attempt::GRADED,
            'score' => $score,
            'passed' => $assessment->pass_percent === null ? null : $percent >= $assessment->pass_percent,
            'graded_at' => now(),
            'graded_by' => $gradedBy ?? $attempt->graded_by,
        ])->save();

        if ($attempt->passed !== false && $assessment->lesson_id !== null && $assessment->lesson !== null) {
            $enrollment = Enrollment::query()
                ->where('course_id', $assessment->course_id)
                ->where('student_membership_id', $attempt->student_membership_id)
                ->first();

            if ($enrollment?->grantsAccess()) {
                $this->progression->complete($enrollment, $assessment->lesson);
            }
        }

        return $attempt;
    }

    private function ensureWritable(Attempt $attempt): void
    {
        $this->closeIfExpired($attempt);

        if (! $attempt->refresh()->isOpen()) {
            throw ValidationException::withMessages(['attempt' => __('This attempt has been handed in.')]);
        }
    }

    /** The stored file of an answer, if any. */
    public function fileOf(AttemptAnswer $answer): ?StoredFile
    {
        return $answer->file;
    }
}
