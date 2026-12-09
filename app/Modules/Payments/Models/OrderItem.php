<?php

namespace App\Modules\Payments\Models;

use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an order buys: one course or one bundle, with the title and price
 * copied at the time of purchase.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string $item_type
 * @property string|null $course_id
 * @property string|null $bundle_id
 * @property string $title
 * @property int $unit_price_minor
 * @property int $quantity
 * @property int $total_minor
 */
class OrderItem extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['order_id', 'item_type', 'course_id', 'bundle_id', 'title', 'unit_price_minor', 'quantity', 'total_minor'];

    protected function casts(): array
    {
        return ['unit_price_minor' => 'integer', 'quantity' => 'integer', 'total_minor' => 'integer'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Bundle, $this> */
    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }
}
