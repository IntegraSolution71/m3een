<?php

namespace App\Support\Embed;

use App\Support\Video\VideoEmbed;

/**
 * Turns a share link from an allowed service into the address to show in
 * an embed lesson, or null when the link is not from one of them. Only
 * these services are allowed, so a lesson can never frame an arbitrary
 * page (phishing, look-alike sign-in forms).
 */
final class LessonEmbed
{
    /** Names for the editor's help text. */
    public const array SERVICES = ['YouTube', 'Vimeo', 'Google Docs, Slides, Sheets, Forms and Drive', 'Microsoft Forms', 'Canva', 'Genially'];

    public static function from(?string $url): ?string
    {
        if ($url === null || trim($url) === '' || mb_strlen($url) > 500) {
            return null;
        }

        $video = VideoEmbed::from($url);
        if ($video !== null) {
            return $video;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port'])) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);
        $id = '([A-Za-z0-9_-]{10,100})';

        return match (true) {
            $host === 'docs.google.com' && preg_match("#^/document/d/{$id}#", $path, $m) === 1 => "https://docs.google.com/document/d/{$m[1]}/preview",
            $host === 'docs.google.com' && preg_match("#^/presentation/d/{$id}#", $path, $m) === 1 => "https://docs.google.com/presentation/d/{$m[1]}/embed",
            $host === 'docs.google.com' && preg_match("#^/spreadsheets/d/{$id}#", $path, $m) === 1 => "https://docs.google.com/spreadsheets/d/{$m[1]}/preview",
            $host === 'docs.google.com' && preg_match("#^/forms/d/e/{$id}#", $path, $m) === 1 => "https://docs.google.com/forms/d/e/{$m[1]}/viewform?embedded=true",
            $host === 'drive.google.com' && preg_match("#^/file/d/{$id}#", $path, $m) === 1 => "https://drive.google.com/file/d/{$m[1]}/preview",
            $host === 'forms.office.com' && preg_match('#^/r/([A-Za-z0-9]{6,40})/?$#', $path, $m) === 1 => "https://forms.office.com/r/{$m[1]}?embed=true",
            $host === 'forms.office.com' && $path === '/Pages/ResponsePage.aspx' && is_string($query['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{10,300}$/', $query['id']) === 1 => 'https://forms.office.com/Pages/ResponsePage.aspx?'.http_build_query(['id' => $query['id'], 'embed' => 'true']),
            in_array($host, ['www.canva.com', 'canva.com'], true) && preg_match('#^/design/([A-Za-z0-9_-]{6,40})/(?:([A-Za-z0-9_-]{6,40})/)?(?:view|watch)#', $path, $m) === 1 => 'https://www.canva.com/design/'.$m[1].'/'.(($m[2] ?? '') !== '' ? $m[2].'/' : '').'view?embed',
            in_array($host, ['view.genial.ly', 'view.genially.com'], true) && preg_match('#^/([0-9a-f]{24})(?:/[A-Za-z0-9-]*)?/?$#', $path, $m) === 1 => "https://view.genial.ly/{$m[1]}",
            default => null,
        };
    }
}
