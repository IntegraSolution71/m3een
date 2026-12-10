<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's email choices in one academy. No row means "email me".
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $membership_id
 * @property bool $email_enabled
 * @property list<string> $email_muted_types
 */
class NotificationPreference extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['membership_id', 'email_enabled', 'email_muted_types'];

    protected $attributes = ['email_enabled' => true, 'email_muted_types' => '[]'];

    protected function casts(): array
    {
        return ['email_enabled' => 'boolean', 'email_muted_types' => 'array'];
    }

    public function wantsEmail(string $type): bool
    {
        return $this->email_enabled && ! in_array($type, $this->email_muted_types, true);
    }
}
