<?php

namespace App\Modules\Ai\Services;

/**
 * Removes contact details from text before it goes into a prompt: e-mail
 * addresses, phone numbers (9+ digits, Arabic-Indic digits included, so dates and
 * years stay) and
 * web links with query strings. Names are kept out by the features
 * themselves, which never put them in a prompt.
 */
class PromptScrubber
{
    public static function clean(string $text): string
    {
        $text = (string) preg_replace('/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u', '[email]', $text);
        $text = (string) preg_replace('/https?:\/\/\S+\?\S+/u', '[link]', $text);

        return (string) preg_replace_callback(
            '/(?<![\p{N}])\+?[\d٠-٩][\d٠-٩ ()\-.]{6,}[\d٠-٩](?![\p{N}])/u',
            fn (array $m): string => preg_match_all('/[\d٠-٩]/u', $m[0]) >= 9 ? '[phone]' : $m[0],
            $text,
        );
    }
}
