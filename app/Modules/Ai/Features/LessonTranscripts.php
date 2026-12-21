<?php

namespace App\Modules\Ai\Features;

use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\MediaAsset;
use App\Modules\Courses\Services\MediaService;
use App\Modules\Identity\Models\Membership;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Lesson video transcripts (Phase 3, step 6). The video provider (Bunny
 * Transcribe AI) writes captions in the video's spoken language; when its
 * webhook says they are ready, the captions become the lesson's plain-text
 * transcript. Staff can also type or correct the transcript themselves.
 *
 * Transcription is an AI feature: the academy must have AI on and credits
 * left, and it costs config('m3een.ai.transcribe_credits_per_minute') per
 * started minute of video.
 */
class LessonTranscripts
{
    public const array LANGUAGES = ['ar', 'en', 'fr', 'de', 'es', 'tr'];

    public function __construct(
        private readonly AiGateway $ai,
        private readonly MediaService $media,
    ) {}

    /** Credits a transcript of this video costs. */
    public static function credits(MediaAsset $asset): float
    {
        $minutes = (int) max(1, ceil(($asset->duration_seconds ?? 60) / 60));

        return $minutes * (float) config('m3een.ai.transcribe_credits_per_minute', 10);
    }

    /**
     * @throws AiUnavailable
     * @throws AiFailed when the provider refused the request
     */
    public function request(Lesson $lesson, string $language, ?Membership $by): void
    {
        $asset = $lesson->media;
        if ($asset === null || ! $asset->isReady()) {
            throw new AiFailed('invalid_request');
        }

        $this->ai->ensureAvailable('transcription', $by);

        try {
            $this->media->provider()->requestTranscript($asset, $language);
        } catch (Throwable $e) {
            throw new AiFailed('server', $e);
        }

        $this->ai->charge('transcription', self::credits($asset), $this->media->provider()->name().'-transcribe', $by);
        $lesson->forceFill([
            'transcript_status' => 'requested',
            'transcript_language' => $language,
            'transcript_requested_at' => CarbonImmutable::now(),
        ])->save();
    }

    /** The provider's webhook: captions are ready (or failed) for this video. */
    public function captionsFinished(MediaAsset $asset, bool $ready): void
    {
        $lessons = Lesson::query()->where('media_asset_id', $asset->id)->where('transcript_status', 'requested')->get();
        foreach ($lessons as $lesson) {
            if ($ready) {
                $this->refresh($lesson);
            } else {
                $lesson->forceFill(['transcript_status' => 'failed'])->save();
            }
        }
    }

    /** Reads the captions now; true when the transcript was filled in. */
    public function refresh(Lesson $lesson): bool
    {
        $asset = $lesson->media;
        if ($asset === null || $lesson->transcript_language === null) {
            return false;
        }

        $vtt = $this->media->provider()->fetchCaptions($asset, $lesson->transcript_language);
        $text = $vtt === null ? '' : self::vttToText($vtt);
        if ($text === '') {
            return false;
        }

        $lesson->forceFill(['transcript' => mb_substr($text, 0, 200_000), 'transcript_status' => 'ready'])->save();

        return true;
    }

    /** WebVTT captions as plain paragraphs: no header, cue numbers, timings or tags. */
    public static function vttToText(string $vtt): string
    {
        $lines = [];
        foreach (preg_split('/\R/u', $vtt) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, 'WEBVTT') || str_starts_with($line, 'NOTE') || ctype_digit($line) || str_contains($line, '-->')) {
                continue;
            }
            $line = trim(strip_tags($line));
            // Captions often repeat the previous line while it scrolls.
            if ($line !== '' && end($lines) !== $line) {
                $lines[] = $line;
            }
        }

        return trim(implode(' ', $lines));
    }
}
