<?php

namespace App\Modules\Courses\Video;

use App\Modules\Courses\Models\MediaAsset;

/**
 * A video host. M3een never receives the video bytes: it creates the video
 * at the provider, hands the browser a short-lived upload ticket, and signs
 * a playback link per view.
 */
interface VideoProvider
{
    public function name(): string;

    /**
     * Creates an empty video at the provider.
     *
     * @return array{library_id: string|null, asset_id: string}
     */
    public function create(string $title): array;

    /**
     * What the browser needs to upload the file itself (TUS endpoint and
     * headers). Valid for a few hours.
     *
     * @return array{endpoint: string, headers: array<string, string>, expires_at: int}
     */
    public function uploadTicket(MediaAsset $asset): array;

    /** An embed URL for one viewer that stops working after $ttlSeconds. */
    public function playbackUrl(MediaAsset $asset, int $ttlSeconds): string;

    /** Asks the provider for the current state of a video. */
    public function fetchStatus(MediaAsset $asset): VideoStatus;

    /**
     * Checks a webhook's signature against the raw body.
     *
     * @param  array<string, string|null>  $headers
     */
    public function verifyWebhook(string $rawBody, array $headers): bool;

    /**
     * Reads a verified webhook body.
     *
     * @param  array<string, mixed>  $payload
     * @return array{asset_id: string, status: VideoStatus|null, captions?: 'ready'|'failed'}|null null when the event is not about the video or its captions
     */
    public function parseWebhook(array $payload): ?array;

    /**
     * Asks the provider to transcribe the video into captions in its spoken
     * language (ISO 639-1). The result arrives later by webhook.
     */
    public function requestTranscript(MediaAsset $asset, string $language): void;

    /** The captions in that language as WebVTT, or null when not ready. */
    public function fetchCaptions(MediaAsset $asset, string $language): ?string;

    public function delete(MediaAsset $asset): void;
}
