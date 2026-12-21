<?php

namespace App\Modules\Ai\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One call to the AI model: what it was for, the tokens and the credits.
 * The prompt and the answer are never stored here. Append-only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $membership_id
 * @property string $feature
 * @property string $model
 * @property string $status ok, refused or error
 * @property string|null $error
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_read_tokens
 * @property int $cache_write_tokens
 * @property float $credits
 * @property int $duration_ms
 * @property CarbonImmutable $created_at
 */
class AiRequest extends Model
{
    use BelongsToTenant, HasUuids;

    public const ?string UPDATED_AT = null;

    /** Features that may call the model; each step of phase 3 adds its own. */
    public const array FEATURES = ['test', 'question_generation', 'essay_feedback', 'lesson_summary', 'transcription', 'study_assistant', 'parent_summary', 'course_suggestions'];

    protected $fillable = [
        'membership_id', 'feature', 'model', 'status', 'error', 'input_tokens', 'output_tokens',
        'cache_read_tokens', 'cache_write_tokens', 'credits', 'duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'credits' => 'float',
            'duration_ms' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
