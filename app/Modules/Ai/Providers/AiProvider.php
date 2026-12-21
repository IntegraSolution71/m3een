<?php

namespace App\Modules\Ai\Providers;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Exceptions\AiFailed;

/**
 * A language model behind M3een's AI features. Only AiGateway calls it,
 * after the academy's opt-in, plan and credits are checked.
 */
interface AiProvider
{
    public function name(): string;

    /** Whether the provider can be called (an API key is set, for example). */
    public function configured(): bool;

    /** @throws AiFailed */
    public function complete(AiPrompt $prompt): AiReply;
}
