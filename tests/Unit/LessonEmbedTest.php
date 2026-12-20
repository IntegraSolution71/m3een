<?php

namespace Tests\Unit;

use App\Support\Embed\LessonEmbed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LessonEmbedTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string|null}> */
    public static function links(): array
    {
        $id = '1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789';

        return [
            'youtube' => ['https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0'],
            'google doc' => ["https://docs.google.com/document/d/{$id}/edit?usp=sharing", "https://docs.google.com/document/d/{$id}/preview"],
            'google slides' => ["https://docs.google.com/presentation/d/{$id}/edit#slide=id.p", "https://docs.google.com/presentation/d/{$id}/embed"],
            'google sheet' => ["https://docs.google.com/spreadsheets/d/{$id}/edit", "https://docs.google.com/spreadsheets/d/{$id}/preview"],
            'google form' => ["https://docs.google.com/forms/d/e/{$id}/viewform?usp=sf_link", "https://docs.google.com/forms/d/e/{$id}/viewform?embedded=true"],
            'drive file' => ["https://drive.google.com/file/d/{$id}/view?usp=sharing", "https://drive.google.com/file/d/{$id}/preview"],
            'ms forms short' => ['https://forms.office.com/r/AbC123xyZ9', 'https://forms.office.com/r/AbC123xyZ9?embed=true'],
            'canva' => ['https://www.canva.com/design/DAFabc12345/xYz98765abc/view?utm_content=x', 'https://www.canva.com/design/DAFabc12345/xYz98765abc/view?embed'],
            'genially' => ['https://view.genial.ly/64f0c2a1b2c3d4e5f6a7b8c9/presentation-lesson-1', 'https://view.genial.ly/64f0c2a1b2c3d4e5f6a7b8c9'],
            'plain http google' => ["http://docs.google.com/document/d/{$id}/edit", null],
            'other site' => ['https://evil.example.com/login', null],
            'look-alike host' => ["https://docs.google.com.evil.io/document/d/{$id}/edit", null],
            'user info' => ["https://x@docs.google.com/document/d/{$id}/edit", null],
            'javascript' => ['javascript:alert(1)', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('links')]
    public function test_only_allowed_services_become_embeds(string $url, ?string $expected): void
    {
        $this->assertSame($expected, LessonEmbed::from($url));
    }
}
