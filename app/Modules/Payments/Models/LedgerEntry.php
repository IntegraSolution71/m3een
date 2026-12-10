<?php

namespace App\Modules\Payments\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One row of the academy's own money ledger: sales, gateway fees, refunds,
 * optional commission and adjustments. Append-only: the database refuses
 * updates and deletes (trigger, and the app role has only SELECT and
 * INSERT). This is never Bedaya's subscription revenue, which has its own
 * platform ledger.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $entry_type
 * @property string|null $order_id
 * @property string|null $transaction_id
 * @property string|null $refund_id
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $provider
 * @property string|null $memo
 * @property string|null $created_by
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
class LedgerEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'academy_ledger_entries';

    protected $fillable = ['entry_type', 'order_id', 'transaction_id', 'refund_id', 'amount_minor', 'currency', 'provider', 'memo', 'created_by', 'occurred_at'];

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
