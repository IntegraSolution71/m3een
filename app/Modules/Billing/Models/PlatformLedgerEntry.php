<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One row of Bedaya's revenue ledger: what an academy paid for M3een, or
 * gave back. Append-only (database trigger, and the app role has only
 * SELECT and INSERT). Never an academy's own revenue.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $entry_type
 * @property string $revenue_type
 * @property string|null $invoice_id
 * @property string|null $payment_id
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $memo
 * @property string|null $created_by
 * @property CarbonImmutable $occurred_at
 */
class PlatformLedgerEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['entry_type', 'revenue_type', 'invoice_id', 'payment_id', 'amount_minor', 'currency', 'memo', 'created_by', 'occurred_at'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ledger entries are append-only.'));
        static::deleting(fn () => throw new LogicException('Ledger entries are append-only.'));
    }
}
