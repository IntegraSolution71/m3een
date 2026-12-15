<?php

namespace App\Modules\Learning\Models;

use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reply to a lesson question, by course staff or the person who asked.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $question_id
 * @property string $author_membership_id
 * @property string $body
 * @property bool $by_staff
 * @property CarbonImmutable $created_at
 */
class LessonAnswer extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['question_id', 'author_membership_id', 'body', 'by_staff'];

    protected function casts(): array
    {
        return ['by_staff' => 'boolean'];
    }

    /** @return BelongsTo<LessonQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(LessonQuestion::class, 'question_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_membership_id');
    }
}
