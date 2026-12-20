<?php

namespace Tests\Unit;

use App\Support\Video\VideoEmbed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VideoEmbedTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string|null}> */
    public static function addresses(): array
    {
        $yt = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0';

        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10', $yt],
            'short link' => ['https://youtu.be/dQw4w9WgXcQ', $yt],
            'mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', $yt],
            'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ', $yt],
            'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', $yt],
            'vimeo' => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871'],
            'vimeo unlisted' => ['https://vimeo.com/76979871/abcdef1234', 'https://player.vimeo.com/video/76979871?h=abcdef1234'],
            'vimeo player' => ['https://player.vimeo.com/video/76979871', 'https://player.vimeo.com/video/76979871'],
            'bad youtube id' => ['https://www.youtube.com/watch?v=<script>', null],
            'look-alike host' => ['https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ', null],
            'javascript' => ['javascript:alert(1)//youtu.be/dQw4w9WgXcQ', null],
            'other site' => ['https://example.com/video.mp4', null],
        ];
    }

    #[DataProvider('addresses')]
    public function test_it_builds_the_player_address(string $url, ?string $expected): void
    {
        $this->assertSame($expected, VideoEmbed::from($url));
    }
}
