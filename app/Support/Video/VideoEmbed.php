<?php

namespace App\Support\Video;

/**
 * Turns a YouTube or Vimeo address into the player address to embed, or
 * null when the address is not one of theirs. YouTube plays from
 * youtube-nocookie.com (no tracking cookies until the visitor presses play).
 */
final class VideoEmbed
{
    public static function from(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', (string) ($parts['host'] ?? '')) ?? '');
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);

        $youtube = match (true) {
            $host === 'youtu.be' => ltrim($path, '/'),
            in_array($host, ['youtube.com', 'youtube-nocookie.com'], true) && $path === '/watch' => is_string($query['v'] ?? null) ? $query['v'] : '',
            in_array($host, ['youtube.com', 'youtube-nocookie.com'], true) && preg_match('#^/(embed|shorts|live)/([^/]+)#', $path, $m) === 1 => $m[2],
            default => null,
        };
        if ($youtube !== null) {
            return preg_match('/^[A-Za-z0-9_-]{11}$/', $youtube) === 1
                ? 'https://www.youtube-nocookie.com/embed/'.$youtube.'?rel=0'
                : null;
        }

        if ($host === 'vimeo.com' && preg_match('#^/(\d{5,12})(?:/([0-9a-f]{6,20}))?/?$#', $path, $m) === 1) {
            return 'https://player.vimeo.com/video/'.$m[1].(isset($m[2]) ? '?h='.$m[2] : '');
        }
        if ($host === 'player.vimeo.com' && preg_match('#^/video/(\d{5,12})/?$#', $path, $m) === 1) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }
}
