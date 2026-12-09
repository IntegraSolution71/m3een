<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionOption;
use Illuminate\Support\Collection;

/**
 * Automatic grading of one answer.
 *
 * - single and true_false: full points for the right option, else zero;
 * - multiple: full points only for exactly the set of right options
 *   (no partial credit, so guessing every option never pays);
 * - short: full points when the typed answer matches an accepted answer
 *   after normalising (see normalise());
 * - essay and file: null, a grader decides.
 */
class AnswerChecker
{
    /**
     * @param  Collection<int, QuestionOption>  $options
     * @param  list<string>|null  $selected
     */
    public function score(Question $question, Collection $options, float $points, ?array $selected, ?string $text): ?float
    {
        if ($question->isManual()) {
            return null;
        }

        if ($question->type === 'short') {
            $given = self::normalise((string) $text);
            $accepted = array_map(self::normalise(...), $question->accepted_answers ?? []);

            return $given !== '' && in_array($given, $accepted, true) ? $points : 0.0;
        }

        $right = $options->where('is_correct', true)->pluck('id')->map(fn ($id): string => (string) $id)->sort()->values()->all();
        $chosen = collect($selected ?? [])->map(fn ($id): string => (string) $id)->unique()->sort()->values()->all();

        if ($question->type !== 'multiple' && count($chosen) > 1) {
            return 0.0;
        }

        return $chosen !== [] && $chosen === $right ? $points : 0.0;
    }

    /**
     * Case, spacing, Arabic diacritics and letter variants do not matter:
     * "  Cairo " = "cairo", "القاهرة" = "القاهره", "إسلام" = "اسلام",
     * "مُعِين" = "معين", "على" = "علي". Arabic-Indic digits count as 0-9.
     */
    public static function normalise(string $value): string
    {
        $value = mb_strtolower(trim($value));
        // Diacritics (tashkeel), superscript alef and tatweel.
        $value = (string) preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value);
        $value = strtr($value, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        // Punctuation at the ends, and runs of spaces.
        $value = (string) preg_replace('/\s+/u', ' ', $value);

        return trim($value, " \t\n\r\0\x0B.,;:!?،؛؟");
    }
}
