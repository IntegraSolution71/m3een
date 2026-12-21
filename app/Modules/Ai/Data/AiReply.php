<?php

namespace App\Modules\Ai\Data;

/** The model's answer and what it used. */
final readonly class AiReply
{
    public function __construct(
        public string $text,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $cacheReadTokens = 0,
        public int $cacheWriteTokens = 0,
        // The model declined for policy reasons; text may be empty.
        public bool $refused = false,
        // Stopped at maxTokens: the text is cut short.
        public bool $truncated = false,
    ) {}
}
