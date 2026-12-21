<?php

namespace App\Modules\Ai\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A student's weekly AI summary for their parents (Phase 3, step 8).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $student_membership_id
 * @property CarbonImmutable $week_start
 * @property string $summary
 * @property CarbonImmutable $created_at
 */
class WeeklySummary extends Model
{
    use BelongsToTenant, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['student_membership_id', 'week_start', 'summary'];

    protected function casts(): array
    {
        return ['week_start' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }
}
