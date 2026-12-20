<?php

namespace App\Modules\Identity\Services;

use RuntimeException;

/** A Google sign-in that could not finish; reason is one of MESSAGES' keys. */
final class GoogleSignInFailed extends RuntimeException
{
    /** Shown on the sign-in page; only these keys travel in its address. */
    public const array MESSAGES = [
        'expired' => 'The Google sign-in expired. Please try again.',
        'cancelled' => 'Google sign-in was cancelled.',
        'failed' => 'Google did not accept the sign-in. Please try again.',
        'unreachable' => 'Google could not be reached. Please try again.',
        'unverified' => 'Your Google e-mail address is not verified.',
        'linked' => 'This e-mail address is linked to another Google account.',
    ];

    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason] ?? $reason);
    }

    public static function messageFor(mixed $reason): ?string
    {
        if (! is_string($reason) || ! isset(self::MESSAGES[$reason])) {
            return null;
        }
        $message = __(self::MESSAGES[$reason]);

        return is_string($message) ? $message : self::MESSAGES[$reason];
    }
}
