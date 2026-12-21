<?php

namespace App\Modules\Ai\Features;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Services\PromptScrubber;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Identity\Models\Membership;
use Carbon\CarbonImmutable;

/**
 * A lesson summary from its text and video transcript (Phase 3, step 6).
 * Saved as a draft: staff read and edit it, and students see it only once
 * it is published.
 */
class LessonSummarizer
{
    public const int MIN_CHARS = 200;

    private const string SYSTEM = <<<'TXT'
        You summarise one lesson of an online course for its students, on a learning platform used mostly in Egypt and the Arab world.

        Rules:
        - Use only what the lesson material says. Do not add outside facts.
        - Write in the language of the material (Arabic or English). For Arabic, use clear Modern Standard Arabic.
        - Start with one sentence on what the lesson is about, then 3 to 8 short bullet points ("- ") with the key ideas, definitions, rules or steps, then one line starting "Remember:" (or "تذكّر:" in Arabic) with the single most important point.
        - Plain text only: no headings, no bold, no tables.
        - Never include personal names of students, e-mail addresses or phone numbers.
        TXT;

    public function __construct(private readonly AiGateway $ai) {}

    /** The lesson's text and transcript as one plain text. */
    public static function material(Lesson $lesson): string
    {
        return trim(QuestionGenerator::plain((string) $lesson->body)."\n\n".trim((string) $lesson->transcript));
    }

    /**
     * @throws AiUnavailable
     * @throws AiFailed
     */
    public function summarise(Lesson $lesson, string $courseTitle, ?Membership $by): string
    {
        $material = mb_substr(PromptScrubber::clean(self::material($lesson)), 0, QuestionGenerator::MAX_SOURCE_CHARS);

        $reply = $this->ai->run('lesson_summary', new AiPrompt(
            system: self::SYSTEM,
            messages: [['role' => 'user', 'content' => "Course: {$courseTitle}\nLesson: {$lesson->title}\n\n<material>\n{$material}\n</material>"]],
            maxTokens: 1500,
            effort: 'low',
        ), $by);

        if ($reply->refused || trim($reply->text) === '') {
            throw new AiFailed($reply->refused ? 'refused' : 'invalid_reply');
        }

        $summary = mb_substr(trim($reply->text), 0, 5000);
        $lesson->forceFill(['summary' => $summary, 'summary_published' => false, 'summary_updated_at' => CarbonImmutable::now()])->save();

        return $summary;
    }
}
