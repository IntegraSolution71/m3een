<?php

namespace App\Modules\Assessments\Models;

use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One taking of a placement test, by a visitor (membership_id null until
 * they sign up) or a member.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $assessment_id
 * @property string|null $membership_id
 * @property string|null $band_id
 * @property string $score
 * @property string $max_score
 * @property int $percent
 * @property array<string, array{selected: list<string>, text: string|null}> $answers
 * @property CarbonImmutable $created_at
 */
class PlacementResult extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['assessment_id', 'membership_id', 'band_id', 'score', 'max_score', 'percent', 'answers'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'percent' => 'integer'];
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class)->withTrashed();
    }

    /** @return BelongsTo<PlacementBand, $this> */
    public function band(): BelongsTo
    {
        return $this->belongsTo(PlacementBand::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
