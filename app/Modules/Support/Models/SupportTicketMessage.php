<?php

namespace App\Modules\Support\Models;

use App\Models\User;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message in a support ticket. Messages are never edited or deleted
 * (the app role has no UPDATE or DELETE on the table).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $ticket_id
 * @property string|null $author_id
 * @property string $side
 * @property string $body
 * @property bool $internal
 * @property Carbon $created_at
 */
class SupportTicketMessage extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['ticket_id', 'author_id', 'side', 'body', 'internal'];

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
