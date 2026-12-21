<?php

namespace App\Modules\Ai\Providers;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Exceptions\AiFailed;

/**
 * For local work and tests: answers from a queue of canned replies (or
 * echoes the last message), and keeps every prompt it was given. Each
 * reply costs 1,000 input and 500 output tokens unless queued otherwise.
 */
class FakeAiProvider implements AiProvider
{
    /** @var list<AiReply|AiFailed> */
    private array $queue = [];

    /** @var list<AiPrompt> */
    public array $prompts = [];

    public function name(): string
    {
        return 'fake';
    }

    public function configured(): bool
    {
        return true;
    }

    public function queue(AiReply|AiFailed|string ...$replies): self
    {
        foreach ($replies as $reply) {
            $this->queue[] = is_string($reply) ? new AiReply($reply, 'claude-sonnet-5-5', 1000, 500) : $reply;
        }

        return $this;
    }

    public function complete(AiPrompt $prompt): AiReply
    {
        $this->prompts[] = $prompt;
        $next = array_shift($this->queue);
        if ($next instanceof AiFailed) {
            throw $next;
        }

        if ($next === null) {
            $last = $prompt->messages[array_key_last($prompt->messages)] ?? null;

            return new AiReply('Fake answer: '.($last['content'] ?? ''), $prompt->model(), 1000, 500);
        }

        return $next;
    }
}
