<?php

namespace App\Modules\Ai\Providers;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Exceptions\AiFailed;

/** No AI configured: every feature shows as unavailable. */
class NoAiProvider implements AiProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function configured(): bool
    {
        return false;
    }

    public function complete(AiPrompt $prompt): AiReply
    {
        throw new AiFailed('auth');
    }
}
