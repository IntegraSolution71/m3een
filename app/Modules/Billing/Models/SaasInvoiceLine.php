<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property string $kind
 * @property string|null $plan_id
 * @property string|null $addon_id
 * @property array<string, string> $description
 * @property int $quantity
 * @property int $unit_minor
 * @property int $amount_minor
 */
class SaasInvoiceLine extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['invoice_id', 'kind', 'plan_id', 'addon_id', 'description', 'quantity', 'unit_minor', 'amount_minor'];

    protected function casts(): array
    {
        return ['description' => 'array', 'quantity' => 'integer', 'unit_minor' => 'integer', 'amount_minor' => 'integer'];
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->description[$locale] ?? $this->description['en'] ?? (string) reset($this->description);
    }
}
