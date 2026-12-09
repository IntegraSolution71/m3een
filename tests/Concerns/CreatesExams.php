<?php

namespace Tests\Concerns;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Assessments\Services\QuestionBuilder;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\Models\Tenant;

/**
 * Builds banks and exams inside an academy's scope. Needs CreatesTenants
 * and CreatesCourses.
 */
trait CreatesExams
{
    /**
     * A published exam with one question of each automatic type:
     * single (2 points), multiple, true_false and short (1 point each).
     * Right answers: "4", {"2","3"}, true, "القاهرة".
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $extraTypes  essay or file questions to add (3 points each)
     */
    protected function exam(Tenant $tenant, Course $course, array $attributes = [], array $extraTypes = []): Assessment
    {
        return $this->inTenant($tenant, function () use ($course, $attributes, $extraTypes) {
            $bank = QuestionBank::query()->create(['course_id' => $course->id, 'title' => 'Bank '.uniqid()]);
            $builder = app(QuestionBuilder::class);

            $questions = [
                $builder->create($bank, ['type' => 'single', 'body' => '2 + 2 = ?', 'points' => 2, 'options' => [
                    ['text' => '3'], ['text' => '4', 'is_correct' => true], ['text' => '5'],
                ]]),
                $builder->create($bank, ['type' => 'multiple', 'body' => 'Prime numbers', 'points' => 1, 'options' => [
                    ['text' => '2', 'is_correct' => true], ['text' => '3', 'is_correct' => true], ['text' => '4'],
                ]]),
                $builder->create($bank, ['type' => 'true_false', 'body' => 'The earth is round', 'points' => 1, 'correct' => 'true']),
                $builder->create($bank, ['type' => 'short', 'body' => 'عاصمة مصر؟', 'points' => 1, 'accepted_answers' => ['القاهرة', 'Cairo']]),
            ];

            foreach ($extraTypes as $type) {
                $questions[] = $builder->create($bank, ['type' => $type, 'body' => "Write ({$type})", 'points' => 3]);
            }

            $assessment = Assessment::query()->create([
                'course_id' => $course->id,
                'title' => 'Exam '.uniqid(),
                'status' => 'published',
                'attempts_allowed' => 2,
                ...$attributes,
            ]);

            foreach ($questions as $i => $question) {
                AssessmentQuestion::query()->create([
                    'course_id' => $course->id,
                    'assessment_id' => $assessment->id,
                    'question_id' => $question->id,
                    'position' => $i,
                ]);
            }

            return $assessment;
        });
    }

    /**
     * The right answers of exam(), keyed by question id, as the save
     * endpoint takes them.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function rightAnswers(Tenant $tenant, Assessment $assessment): array
    {
        return $this->inTenant($tenant, function () use ($assessment) {
            $answers = [];
            foreach ($assessment->items()->with('question.options')->get() as $item) {
                $q = $item->question;
                $answers[$q->id] = match ($q->type) {
                    'single', 'multiple', 'true_false' => ['option_ids' => $q->options->where('is_correct', true)->pluck('id')->values()->all()],
                    'short' => ['text' => '  القاهره '],
                    default => ['text' => 'My essay'],
                };
            }

            return $answers;
        });
    }

    protected function questionOfType(Tenant $tenant, Assessment $assessment, string $type): Question
    {
        return $this->inTenant($tenant, fn () => Question::query()
            ->whereIn('id', $assessment->items()->select('question_id'))
            ->where('type', $type)
            ->with('options')
            ->firstOrFail());
    }
}
