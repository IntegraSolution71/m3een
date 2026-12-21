<?php

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Data\AiReply;

/**
 * Turns a reply's token usage into credits: the model's US$ cost from
 * config('m3een.ai.prices'), divided by the value of one credit (US$0.01).
 *
 * Example, Sonnet 5.5, 1,000 input + 500 output tokens:
 * 1,000 x $2 / 1M + 500 x $10 / 1M = $0.002 + $0.005 = $0.007 = 0.7 credits.
 */
class AiCredits
{
    public function of(AiReply $reply): float
    {
        $prices = config("m3een.ai.prices.{$reply->model}")
            ?? config('m3een.ai.prices.'.config('m3een.ai.models.default'));
        if (! is_array($prices)) {
            return 0.0;
        }

        $usd = ($reply->inputTokens * (float) $prices['input']
            + $reply->outputTokens * (float) $prices['output']
            + $reply->cacheReadTokens * (float) $prices['cache_read']
            + $reply->cacheWriteTokens * (float) $prices['cache_write']) / 1_000_000;

        return round($usd / (float) config('m3een.ai.credit_usd', 0.01), 4);
    }
}
