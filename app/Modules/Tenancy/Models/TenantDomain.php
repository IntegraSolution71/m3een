<?php

namespace App\Modules\Tenancy\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $host
 * @property string $kind
 * @property string $dns_status
 * @property string $cert_status
 * @property bool $is_primary
 * @property CarbonImmutable|null $verified_at
 * @property string|null $verification_token
 * @property string|null $provider_ref
 * @property CarbonImmutable|null $dns_verified_at
 * @property CarbonImmutable|null $last_checked_at
 * @property string|null $last_error
 */
class TenantDomain extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const string KIND_SUBDOMAIN = 'subdomain';

    public const string KIND_CUSTOM = 'custom';

    protected $fillable = ['host', 'kind', 'dns_status', 'cert_status', 'is_primary', 'verified_at', 'verification_token'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'dns_verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    protected function setHostAttribute(string $value): void
    {
        $this->attributes['host'] = strtolower(rtrim(trim($value), '.'));
    }
}
