<?php

namespace App\Modules\Messaging\Channels;

/**
 * One message to one person. SMS sends text; WhatsApp sends the academy's
 * approved template with params (academy name, title, link).
 */
final readonly class OutgoingMessage
{
    /** @param list<string> $params */
    public function __construct(
        public string $to,
        public string $text,
        public array $params,
        public string $locale,
        public ?string $statusCallbackUrl = null,
    ) {}
}
