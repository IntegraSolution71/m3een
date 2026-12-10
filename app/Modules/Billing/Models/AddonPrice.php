<?php

namespace App\Modules\Billing\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $addon_id
 * @property string $currency
 * @property string $interval
 * @property int $amount_minor
 */
class AddonPrice extends Model
{
    use Auditable, HasUuids;

    protected $fillable = ['addon_id', 'currency', 'interval', 'amount_minor'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }
}
