<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A tracking link, /go/{slug} on the academy's host: counts clicks, sends
 * the visitor on with the UTM values, and remembers itself on the
 * visitor's next order (cookie, 30 days).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $slug
 * @property string $name
 * @property string $target
 * @property string|null $course_id
 * @property string|null $bundle_id
 * @property string|null $utm_source
 * @property string|null $utm_medium
 * @property string|null $utm_campaign
 * @property int $clicks
 * @property bool $is_active
 * @property string|null $created_by
 */
class MarketingLink extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string COOKIE = 'm3een_ref';

    protected $fillable = ['slug', 'name', 'target', 'course_id', 'bundle_id', 'utm_source', 'utm_medium', 'utm_campaign', 'is_active', 'created_by'];

    protected $attributes = ['target' => 'home', 'is_active' => true, 'clicks' => 0];

    protected function casts(): array
    {
        return ['clicks' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return array<string, string> */
    public function utm(): array
    {
        return array_filter([
            'utm_source' => $this->utm_source,
            'utm_medium' => $this->utm_medium,
            'utm_campaign' => $this->utm_campaign,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
