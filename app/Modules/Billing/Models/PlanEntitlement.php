<?php

namespace App\Modules\Billing\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One limit or feature of a plan. value NULL: unlimited.
 *
 * @property string $id
 * @property string $plan_id
 * @property string $key
 * @property int|null $value
 */
class PlanEntitlement extends Model
{
    use Auditable, HasUuids;

    protected $fillable = ['plan_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }
}
