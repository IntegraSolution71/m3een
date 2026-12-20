<?php

namespace App\Modules\HelpDesk\Models;

use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message in a help request. Internal notes are seen by staff only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $help_request_id
 * @property string|null $author_membership_id
 * @property bool $by_staff
 * @property bool $internal
 * @property string $body
 * @property CarbonImmutable $created_at
 */
class HelpRequestMessage extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['help_request_id', 'author_membership_id', 'by_staff', 'internal', 'body'];

    protected function casts(): array
    {
        return ['by_staff' => 'boolean', 'internal' => 'boolean'];
    }

    /** @return BelongsTo<HelpRequest, $this> */
    public function helpRequest(): BelongsTo
    {
        return $this->belongsTo(HelpRequest::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_membership_id');
    }
}
