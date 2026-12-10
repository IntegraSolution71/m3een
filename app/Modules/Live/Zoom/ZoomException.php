<?php

namespace App\Modules\Live\Zoom;

use RuntimeException;

/** A Zoom call failed; the message is safe to show to academy staff. */
class ZoomException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
