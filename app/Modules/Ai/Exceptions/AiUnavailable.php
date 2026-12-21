<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

/**
 * An AI feature cannot run for this academy or person now. Reasons:
 * not_configured (no provider), not_in_plan, turned_off (the academy has
 * not opted in), no_credits (monthly credits used up), daily_cap (a
 * student reached the academy's daily limit).
 */
class AiUnavailable extends RuntimeException
{
    public const array REASONS = ['not_configured', 'not_in_plan', 'turned_off', 'no_credits', 'daily_cap'];

    public function __construct(public readonly string $reason)
    {
        parent::__construct("AI unavailable: {$reason}");
    }
}
