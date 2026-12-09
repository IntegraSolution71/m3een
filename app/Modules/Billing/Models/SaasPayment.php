<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Money an academy paid Bedaya, confirmed by Bedaya's gateway or recorded
 * by Bedaya staff (bank transfer). A fact: never changed or deleted.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property string $method
 * @property string|null $provider
 * @property string $reference
 * @property int $amount_minor
 * @property string $currency
 * @property string $confirmed_by
 * @property string|null $recorded_by
 * @property array<string, mixed>|null $raw
 * @property CarbonImmutable $occurred_at
 */
class SaasPayment extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['invoice_id', 'method', 'provider', 'reference', 'amount_minor', 'currency', 'confirmed_by', 'recorded_by', 'raw', 'occurred_at'];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'raw' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Payments are never changed.'));
        static::deleting(fn () => throw new LogicException('Payments are never deleted.'));
    }
}
