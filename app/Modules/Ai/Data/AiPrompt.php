<?php

namespace App\Modules\Ai\Data;

/**
 * One request to the model. The system text is the stable part (feature
 * instructions, course material) and is cached by the provider; the
 * messages carry what changes. Never put names, e-mail addresses or phone
 * numbers in either: see PromptScrubber.
 */
final readonly class AiPrompt
{
    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages
     * @param  'default'|'fast'  $tier  which configured model to use
     * @param  'low'|'medium'|'high'  $effort
     * @param  array<string, mixed>|null  $schema  a JSON schema the reply must follow (structured outputs)
     */
    public function __construct(
        public string $system,
        public array $messages,
        public string $tier = 'default',
        public int $maxTokens = 4096,
        public string $effort = 'medium',
        public ?array $schema = null,
    ) {}

    /** @param  'default'|'fast'  $tier */
    public static function ask(string $system, string $question, string $tier = 'default', int $maxTokens = 4096): self
    {
        return new self($system, [['role' => 'user', 'content' => $question]], $tier, $maxTokens);
    }

    public function model(): string
    {
        return (string) config("m3een.ai.models.{$this->tier}", config('m3een.ai.models.default'));
    }
}
