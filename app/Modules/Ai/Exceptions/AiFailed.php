<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;
use Throwable;

/**
 * The provider could not answer. Reasons: connection, rate_limited,
 * overloaded, auth (bad API key), invalid_request, server; and from
 * features: refused (the model declined), truncated, invalid_reply.
 */
class AiFailed extends RuntimeException
{
    public function __construct(public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct("AI request failed: {$reason}", 0, $previous);
    }
}
