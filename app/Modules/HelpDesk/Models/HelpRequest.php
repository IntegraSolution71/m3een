<?php

namespace App\Modules\HelpDesk\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A message sent through the academy's contact form, and the conversation
 * that follows it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $reference
 * @property string|null $membership_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $category
 * @property string $subject
 * @property string $status
 * @property string|null $assigned_to
 * @property string $token_hashes
 * @property CarbonImmutable $last_message_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 */
class HelpRequest extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string OPEN = 'open';

    public const string ANSWERED = 'answered';

    public const string CLOSED = 'closed';

    public const array STATUSES = [self::OPEN, self::ANSWERED, self::CLOSED];

    public const array CATEGORIES = ['enrollment', 'payment', 'technical', 'other'];

    protected $fillable = [
        'reference', 'membership_id', 'name', 'email', 'phone', 'category', 'subject',
        'status', 'assigned_to', 'token_hashes', 'last_message_at', 'closed_at',
    ];

    protected $hidden = ['token_hashes'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'assigned_to');
    }

    /** @return HasMany<HelpRequestMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(HelpRequestMessage::class)->orderBy('created_at');
    }

    public function tokenMatches(string $token): bool
    {
        $hash = hash('sha256', $token);
        $match = false;
        foreach (explode(' ', $this->token_hashes) as $known) {
            $match = hash_equals($known, $hash) || $match;
        }

        return $match;
    }
}
