<?php

namespace App\Modules\Payments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A transfer receipt a student uploaded for a manual-transfer order
 * (InstaPay, mobile wallet, bank). Staff approve or reject it.
 *
 * submitted -> approved | rejected
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string|null $file_id
 * @property string $method
 * @property string|null $sender_reference
 * @property string|null $note
 * @property string $status
 * @property string|null $submitted_by
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $rejection_reason
 * @property CarbonImmutable $created_at
 */
class PaymentReceipt extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string SUBMITTED = 'submitted';

    public const string APPROVED = 'approved';

    public const string REJECTED = 'rejected';

    public const array STATUSES = [self::SUBMITTED, self::APPROVED, self::REJECTED];

    public const array METHODS = ['instapay', 'wallet', 'bank', 'other'];

    protected $fillable = ['order_id', 'file_id', 'method', 'sender_reference', 'note', 'status', 'submitted_by', 'reviewed_by', 'reviewed_at', 'rejection_reason'];

    protected $attributes = ['status' => self::SUBMITTED];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'reviewed_by');
    }

    public function isOpen(): bool
    {
        return $this->status === self::SUBMITTED;
    }

    /** The reference the payment is recorded under (payment_transactions.gateway_ref). */
    public function transactionRef(): string
    {
        return 'receipt:'.$this->id;
    }
}
