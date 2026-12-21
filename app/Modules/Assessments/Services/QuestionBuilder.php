<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creating, editing and removing bank questions.
 *
 * Once any student has answered a question, only its wording and
 * explanation can change: its type, options, right answers and points stay
 * as they were, so earlier attempts keep meaning what they meant. Removing
 * an answered question hides it from the bank and from exams that have
 * not been taken yet; past attempts still show it.
 */
class QuestionBuilder
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function validate(array $input, ?Question $existing = null): array
    {
        $data = Validator::make($input, [
            'type' => [$existing === null ? 'required' : 'sometimes', Rule::in(Question::TYPES)],
            'body' => ['required', 'string', 'max:10000'],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'topic' => ['nullable', 'string', 'max:80'],
            'points' => ['required', 'numeric', 'min:0.25', 'max:1000'],
            'options' => ['nullable', 'array', 'max:10'],
            'options.*.text' => ['required', 'string', 'max:2000'],
            'options.*.is_correct' => ['nullable', 'boolean'],
            'correct' => ['nullable', Rule::in(['true', 'false'])],
            'accepted_answers' => ['nullable', 'array', 'max:20'],
            'accepted_answers.*' => ['nullable', 'string', 'max:300'],
        ])->validate();

        $type = $data['type'] ?? $existing?->type;
        $options = array_values($data['options'] ?? []);
        $right = count(array_filter($options, fn ($o) => (bool) ($o['is_correct'] ?? false)));

        $error = match ($type) {
            'single' => count($options) < 2 ? 'options' : ($right !== 1 ? 'one_right' : null),
            'multiple' => count($options) < 2 ? 'options' : ($right < 1 ? 'some_right' : null),
            'true_false' => ! isset($data['correct']) ? 'true_false' : null,
            'short' => array_filter($data['accepted_answers'] ?? [], fn ($a) => trim((string) $a) !== '') === [] ? 'accepted' : null,
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages([match ($error) {
                'options', 'one_right', 'some_right' => 'options',
                'true_false' => 'correct',
                default => 'accepted_answers',
            } => match ($error) {
                'options' => __('Add at least two options.'),
                'one_right' => __('Mark exactly one option as the right answer.'),
                'some_right' => __('Mark at least one option as right.'),
                'true_false' => __('Choose whether the statement is true or false.'),
                default => __('Add at least one accepted answer.'),
            }]);
        }

        $data['type'] = $type;

        return $data;
    }

    /** @param array<string, mixed> $input */
    public function create(QuestionBank $bank, array $input): Question
    {
        $data = $this->validate($input);

        return DB::transaction(function () use ($bank, $data) {
            $question = Question::query()->create([
                'course_id' => $bank->course_id,
                'bank_id' => $bank->id,
                'type' => $data['type'],
                'body' => $data['body'],
                'explanation' => $data['explanation'] ?? null,
                'topic' => self::topic($data['topic'] ?? null),
                'points' => $data['points'],
                'accepted_answers' => $this->accepted($data),
                'position' => (int) Question::query()->where('bank_id', $bank->id)->max('position') + 1,
            ]);
            $this->writeOptions($question, $data);

            return $question;
        });
    }

    /** @param array<string, mixed> $input */
    public function update(Question $question, array $input): Question
    {
        if ($this->isAnswered($question)) {
            $data = Validator::make($input, [
                'body' => ['required', 'string', 'max:10000'],
                'explanation' => ['nullable', 'string', 'max:5000'],
                'topic' => ['nullable', 'string', 'max:80'],
            ])->validate();
            // The topic is a label for reports, so it may change after answers too.
            $question->update(['body' => $data['body'], 'explanation' => $data['explanation'] ?? null, 'topic' => self::topic($data['topic'] ?? null)]);

            return $question;
        }

        $data = $this->validate($input, $question);

        return DB::transaction(function () use ($question, $data) {
            $question->update([
                'type' => $data['type'],
                'body' => $data['body'],
                'explanation' => $data['explanation'] ?? null,
                'topic' => self::topic($data['topic'] ?? null),
                'points' => $data['points'],
                'accepted_answers' => $this->accepted($data),
            ]);
            $question->options()->delete();
            $this->writeOptions($question, $data);

            return $question;
        });
    }

    public function delete(Question $question): void
    {
        DB::transaction(function () use ($question) {
            if ($this->isAnswered($question)) {
                // Leave exams already taken alone; drop it from the others.
                AssessmentQuestion::query()
                    ->where('question_id', $question->id)
                    ->whereNotIn('assessment_id', DB::table('attempts')->select('assessment_id'))
                    ->delete();
                $question->delete();

                return;
            }

            AssessmentQuestion::query()->where('question_id', $question->id)->delete();
            $question->forceDelete();
        });
    }

    /** Topics are compared as typed, after trimming and collapsing spaces. */
    public static function topic(mixed $value): ?string
    {
        $topic = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $topic === '' ? null : $topic;
    }

    public function isAnswered(Question $question): bool
    {
        return AttemptAnswer::query()->where('question_id', $question->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>|null
     */
    private function accepted(array $data): ?array
    {
        if ($data['type'] !== 'short') {
            return null;
        }

        return array_values(array_unique(array_filter(array_map(fn ($a) => trim((string) $a), $data['accepted_answers'] ?? []), fn ($a) => $a !== '')));
    }

    /** @param array<string, mixed> $data */
    private function writeOptions(Question $question, array $data): void
    {
        $options = match ($data['type']) {
            'single', 'multiple' => array_map(fn ($o) => ['text' => trim($o['text']), 'is_correct' => (bool) ($o['is_correct'] ?? false)], array_values($data['options'] ?? [])),
            'true_false' => [
                ['text' => 'true', 'is_correct' => $data['correct'] === 'true'],
                ['text' => 'false', 'is_correct' => $data['correct'] === 'false'],
            ],
            default => [],
        };

        foreach ($options as $i => $option) {
            $question->options()->create([...$option, 'position' => $i]);
        }
    }
}
