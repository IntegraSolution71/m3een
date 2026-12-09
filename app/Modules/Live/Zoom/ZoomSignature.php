<?php

namespace App\Modules\Live\Zoom;

/**
 * Zoom webhook signatures: "v0=" + hex HMAC-SHA256 of
 * "v0:{x-zm-request-timestamp}:{raw body}", keyed with the app's secret
 * token. URL validation answers with the plain token and its HMAC.
 */
final class ZoomSignature
{
    /** Requests older than this are refused, so a captured one cannot be replayed later. */
    public const int MAX_AGE_SECONDS = 300;

    public static function sign(string $secret, string $timestamp, string $raw): string
    {
        return 'v0='.hash_hmac('sha256', "v0:{$timestamp}:{$raw}", $secret);
    }

    public static function valid(string $secret, ?string $timestamp, ?string $signature, string $raw): bool
    {
        if ($secret === '' || $timestamp === null || $signature === null || ! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return false;
        }

        return hash_equals(self::sign($secret, $timestamp, $raw), $signature);
    }

    /** @return array{plainToken: string, encryptedToken: string} */
    public static function validationResponse(string $secret, string $plainToken): array
    {
        return [
            'plainToken' => $plainToken,
            'encryptedToken' => hash_hmac('sha256', $plainToken, $secret),
        ];
    }
}
