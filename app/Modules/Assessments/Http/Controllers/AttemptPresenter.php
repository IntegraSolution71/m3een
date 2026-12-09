<?php

namespace App\Modules\Assessments\Http\Controllers;

use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionOption;

/**
 * Shapes an attempt for the screens. The answer key (which options are
 * right, accepted answers, explanations) is included only when asked for:
 * for graders, and for students once results with answers are released.
 */
final class AttemptPresenter
{
    /** @return array<string, mixed> */
    public static function summary(Attempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'number' => $attempt->number,
            'status' => $attempt->status,
            'started_at' => $attempt->started_at->toIso8601String(),
            'deadline_at' => $attempt->deadline_at?->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'auto_submitted' => $attempt->auto_submitted,
            'score' => $attempt->score,
            'max_score' => $attempt->max_score,
            'percent' => $attempt->percent(),
            'passed' => $attempt->passed,
        ];
    }

    /**
     * The questions in the order the student saw them, with their answers.
     *
     * @return list<array<string, mixed>>
     */
    public static function questions(Attempt $attempt, bool $withKey, bool $withScores = true): array
    {
        $answers = $attempt->answers()->with(['question.options', 'file'])->get()->keyBy('question_id');

        return array_values(collect($attempt->layout)->map(function (array $slot) use ($answers, $withKey, $withScores) {
            /** @var AttemptAnswer|null $answer */
            $answer = $answers->get($slot['question_id']);
            if ($answer === null) {
                return null;
            }

            /** @var Question $question */
            $question = $answer->question;
            $options = $question->options->keyBy('id');

            return [
                'id' => $question->id,
                'answer_id' => $answer->id,
                'type' => $question->type,
                'body' => $question->body,
                'points' => $answer->points,
                'options' => collect($slot['option_ids'])
                    ->map(fn (string $id) => $options->get($id))
                    ->filter()
                    ->map(fn (QuestionOption $o) => [
                        'id' => $o->id,
                        'text' => $o->text,
                        ...($withKey ? ['is_correct' => $o->is_correct] : []),
                    ])->values(),
                'answer' => [
                    'option_ids' => $answer->selected_option_ids ?? [],
                    'text' => $answer->text,
                    'file' => $answer->file === null ? null : [
                        'name' => $answer->file->original_name,
                        'size_bytes' => $answer->file->size_bytes,
                        'url' => route('attempts.answers.file', $answer->id, false),
                    ],
                ],
                ...($withScores ? [
                    'auto_score' => $answer->auto_score,
                    'manual_score' => $answer->manual_score,
                    'score' => $answer->score(),
                    'feedback' => $answer->feedback,
                ] : []),
                ...($withKey ? [
                    'explanation' => $question->explanation,
                    'accepted_answers' => $question->accepted_answers ?? [],
                ] : []),
            ];
        })->filter()->all());
    }
}
