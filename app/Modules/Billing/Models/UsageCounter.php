<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $metric
 * @property CarbonImmutable $period
 * @property int $value
 */
class UsageCounter extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['metric', 'period', 'value'];

    protected function casts(): array
    {
        return ['period' => 'date', 'value' => 'integer'];
    }
}
