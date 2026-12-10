<?php

namespace App\Modules\Billing\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $plan_id
 * @property string $currency
 * @property string $interval
 * @property int $amount_minor
 * @property bool $is_active
 */
class PlanPrice extends Model
{
    use Auditable, HasUuids;

    protected $fillable = ['plan_id', 'currency', 'interval', 'amount_minor', 'is_active'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'is_active' => 'boolean'];
    }
}
