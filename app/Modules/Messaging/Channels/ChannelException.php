<?php

namespace App\Modules\Messaging\Channels;

use RuntimeException;

/** A provider refused or could not be reached. The message is safe to show staff. */
class ChannelException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $permanent = false)
    {
        parent::__construct($message);
    }
}
