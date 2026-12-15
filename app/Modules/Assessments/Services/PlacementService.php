<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\PlacementBand;
use App\Modules\Assessments\Models\PlacementResult;
use App\Modules\Assessments\Models\QuestionOption;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Placement tests: the public question list, scoring a submission, and the
 * band (and so the suggested courses) a score falls into.
 *
 * Only automatically graded questions can be in a placement test, because
 * a visitor gets the result at once and nobody grades it by hand.
 */
class PlacementService
{
    /** Session key holding the ids of results taken in this browser. */
    public const string SESSION_KEY = 'placement_results';

    public function __construct(private readonly AnswerChecker $checker) {}

    /** Gives the test its public link code, once. */
    public function ensureCode(Assessment $assessment): string
    {
        if ($assessment->public_code === null) {
            do {
                $code = Str::lower(Str::random(10));
            } while (Assessment::query()->withTrashed()->where('public_code', $code)->exists());

            $assessment->forceFill(['public_code' => $code])->save();
        }

        return (string) $assessment->public_code;
    }

    /** May this test be opened from its public link now? */
    public function isAvailable(Assessment $assessment): bool
    {
        return $assessment->type === 'placement' && $assessment->isOpen();
    }

    /**
     * The questions as a visitor sees them: no right answers, no
     * explanations.
     *
     * @return list<array{id: string, type: string, body: string, options: list<array{id: string, text: string}>}>
     */
    public function publicQuestions(Assessment $assessment): array
    {
        $items = $this->items($assessment);

        if ($assessment->shuffle_questions) {
            $items = $items->shuffle();
        }

        return array_values($items->map(function (AssessmentQuestion $item) use ($assessment): array {
            $options = $item->question->options->map(fn (QuestionOption $o): array => ['id' => (string) $o->id, 'text' => (string) $o->text]);

            return [
                'id' => (string) $item->question_id,
                'type' => (string) $item->question->type,
                'body' => (string) $item->question->body,
                'options' => array_values(($assessment->shuffle_options ? $options->shuffle() : $options)->all()),
            ];
        })->all());
    }

    /**
     * Scores a submission and stores the result.
     *
     * @param  array<string, mixed>  $answers  question id => list of option ids, or text
     */
    public function submit(Assessment $assessment, array $answers, ?Membership $member): PlacementResult
    {
        $score = 0.0;
        $max = 0.0;
        $kept = [];

        foreach ($this->items($assessment) as $item) {
            $question = $item->question;
            $points = $item->effectivePoints();
            $given = $answers[$question->id] ?? null;
            $selected = $question->isChoice() ? array_values(array_map('strval', array_filter((array) $given, 'is_scalar'))) : [];
            $text = $question->isChoice() || ! is_scalar($given) ? null : Str::limit((string) $given, 500, '');

            $max += $points;
            $score += (float) $this->checker->score($question, $question->options, $points, $selected, $text);
            $kept[$question->id] = ['selected' => $selected, 'text' => $text];
        }

        $percent = $max > 0 ? (int) round($score / $max * 100) : 0;

        return PlacementResult::query()->create([
            'assessment_id' => $assessment->id,
            'membership_id' => $member?->id,
            'band_id' => $this->bandFor($assessment, $percent)?->id,
            'score' => round($score, 2),
            'max_score' => round($max, 2),
            'percent' => $percent,
            'answers' => $kept,
        ]);
    }

    /** The band with the highest starting score at or below the percent. */
    public function bandFor(Assessment $assessment, int $percent): ?PlacementBand
    {
        return PlacementBand::query()
            ->where('assessment_id', $assessment->id)
            ->where('min_percent', '<=', $percent)
            ->orderByDesc('min_percent')
            ->first();
    }

    /**
     * Published courses a band suggests, in its order.
     *
     * @return Collection<int, Course>
     */
    public function suggestedCourses(?PlacementBand $band): Collection
    {
        if ($band === null) {
            return new Collection;
        }

        return $band->courses()->where('status', 'published')->get()->values();
    }

    /**
     * Attaches results taken before signing in or up to the member.
     *
     * @param  list<string>  $resultIds
     */
    public function claim(array $resultIds, Membership $member): int
    {
        if ($resultIds === []) {
            return 0;
        }

        return PlacementResult::query()
            ->whereIn('id', $resultIds)
            ->whereNull('membership_id')
            ->update(['membership_id' => $member->id]);
    }

    /** Questions a placement test cannot hold (graded by hand). */
    public function hasManualQuestions(Assessment $assessment): bool
    {
        return $this->items($assessment)->contains(fn (AssessmentQuestion $i) => $i->question->isManual());
    }

    /** @return Collection<int, AssessmentQuestion> */
    private function items(Assessment $assessment): Collection
    {
        return $assessment->items()->with(['question' => fn ($q) => $q->withTrashed()->with('options')])->get();
    }
}
