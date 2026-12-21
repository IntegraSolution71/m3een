<?php

namespace App\Modules\Ai\Features;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Services\PromptScrubber;
use App\Modules\Assessments\Services\QuestionBuilder;
use App\Modules\Identity\Models\Membership;
use Illuminate\Validation\ValidationException;

/**
 * Draft exam questions from course material (Phase 3, step 4). The model
 * only proposes: drafts go back to the teacher, who adds each one to the
 * bank or drops it. Nothing is saved here.
 *
 * Only the material and the teacher's choices are sent (no names; contact
 * details scrubbed). The reply follows a JSON schema; drafts that fail the
 * question bank's own rules are dropped.
 */
class QuestionGenerator
{
    public const array TYPES = ['single', 'multiple', 'true_false', 'short'];

    public const array LEVELS = ['easy', 'medium', 'hard'];

    public const int MAX_SOURCE_CHARS = 40_000;

    public const int MAX_COUNT = 10;

    private const string SYSTEM = <<<'TXT'
        You write exam questions for teachers on an online learning platform used mostly in Egypt and the Arab world.

        Rules:
        - Use only facts stated in the course material the teacher gives. Do not add outside facts.
        - Write every question, option, answer and explanation in the language the teacher asks for. For Arabic, use clear Modern Standard Arabic suitable for school and university students.
        - Each question tests one idea, is unambiguous, and has a correct answer that the material supports.
        - single: 3 to 5 options, exactly one correct. multiple: 3 to 6 options, at least two correct. Wrong options must be plausible, not silly.
        - true_false: "correct" is "true" or "false"; options is empty.
        - short: a one-to-three-word answer; list every accepted spelling in accepted_answers (for Arabic, with and without "ال" when both are right); options is empty.
        - For single and multiple, "correct" is an empty string; for true_false and single/multiple, accepted_answers is empty.
        - explanation: one or two sentences saying why the answer is right, citing the material.
        - Do not repeat the same question. Vary what is tested across the material.
        - Never include personal names of real students, e-mail addresses or phone numbers.
        TXT;

    public function __construct(private readonly AiGateway $ai) {}

    /**
     * @param  array{count: int, types: list<string>, language: 'ar'|'en', level: string, topic?: string|null}  $options
     * @return list<array<string, mixed>> drafts in the shape QuestionBuilder::create() takes
     *
     * @throws AiUnavailable
     * @throws AiFailed
     */
    public function generate(string $courseTitle, string $material, array $options, ?Membership $by): array
    {
        $material = mb_substr(PromptScrubber::clean(self::plain($material)), 0, self::MAX_SOURCE_CHARS);
        $count = max(1, min(self::MAX_COUNT, $options['count']));
        $types = array_values(array_intersect(self::TYPES, $options['types'])) ?: ['single'];
        $language = $options['language'] === 'en' ? 'English' : 'Arabic';

        $request = implode("\n", [
            "Course: {$courseTitle}",
            "Write {$count} questions.",
            'Question types to use (mix them): '.implode(', ', $types).'.',
            "Language: {$language}.",
            "Difficulty: {$options['level']}.",
            '',
            '<material>',
            $material,
            '</material>',
        ]);

        $reply = $this->ai->run('question_generation', new AiPrompt(
            system: self::SYSTEM,
            messages: [['role' => 'user', 'content' => $request]],
            maxTokens: 1200 * $count + 1000,
            effort: 'medium',
            schema: self::schema($types),
        ), $by);

        if ($reply->refused || $reply->truncated) {
            throw new AiFailed($reply->refused ? 'refused' : 'truncated');
        }

        $data = json_decode($reply->text, true);
        $drafts = [];
        foreach (is_array($data) && is_array($data['questions'] ?? null) ? $data['questions'] : [] as $raw) {
            $draft = self::draft($raw, $options['topic'] ?? null);
            if ($draft !== null && in_array($draft['type'], $types, true)) {
                $drafts[] = $draft;
            }
        }

        return array_slice($drafts, 0, $count);
    }

    /** Lesson HTML or pasted text, as plain text. */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace('/<(br|\/p|\/li|\/h[1-6]|\/div)\b[^>]*>/i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text)));
    }

    /**
     * One model question as QuestionBuilder input, or null when it breaks the bank's rules.
     *
     * @return array<string, mixed>|null
     */
    private static function draft(mixed $raw, ?string $topic): ?array
    {
        if (! is_array($raw) || ! in_array($raw['type'] ?? null, self::TYPES, true)) {
            return null;
        }

        $type = $raw['type'];
        $draft = [
            'type' => $type,
            'body' => trim((string) ($raw['body'] ?? '')),
            'explanation' => trim((string) ($raw['explanation'] ?? '')) ?: null,
            'points' => 1,
            'topic' => QuestionBuilder::topic($topic),
        ];
        if (in_array($type, ['single', 'multiple'], true)) {
            $draft['options'] = array_values(array_map(
                fn ($o) => ['text' => trim((string) ($o['text'] ?? '')), 'is_correct' => (bool) ($o['is_correct'] ?? false)],
                array_filter((array) ($raw['options'] ?? []), 'is_array'),
            ));
        } elseif ($type === 'true_false') {
            $draft['correct'] = ($raw['correct'] ?? '') === 'false' ? 'false' : (($raw['correct'] ?? '') === 'true' ? 'true' : null);
        } else {
            $draft['accepted_answers'] = array_values(array_filter(array_map(fn ($a) => trim((string) $a), (array) ($raw['accepted_answers'] ?? []))));
        }

        try {
            app(QuestionBuilder::class)->validate($draft);
        } catch (ValidationException) {
            return null;
        }

        return $draft;
    }

    /**
     * @param  list<string>  $types
     * @return array<string, mixed>
     */
    private static function schema(array $types): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['questions'],
            'properties' => [
                'questions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['type', 'body', 'options', 'correct', 'accepted_answers', 'explanation'],
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => $types],
                            'body' => ['type' => 'string'],
                            'options' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'required' => ['text', 'is_correct'],
                                    'properties' => ['text' => ['type' => 'string'], 'is_correct' => ['type' => 'boolean']],
                                ],
                            ],
                            'correct' => ['type' => 'string', 'enum' => ['true', 'false', '']],
                            'accepted_answers' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'explanation' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
