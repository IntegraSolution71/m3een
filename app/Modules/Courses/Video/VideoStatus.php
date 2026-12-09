<?php

namespace App\Modules\Courses\Video;

use App\Modules\Courses\Models\MediaAsset;

final readonly class VideoStatus
{
    public function __construct(
        public string $status,
        public ?int $durationSeconds = null,
        public ?int $sizeBytes = null,
    ) {}

    public static function processing(): self
    {
        return new self(MediaAsset::STATUS_PROCESSING);
    }
}
