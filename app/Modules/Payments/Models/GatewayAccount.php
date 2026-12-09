<?php

namespace App\Modules\Payments\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An academy's own merchant account at a payment gateway. Students pay
 * into it directly; M3een never holds the money. Credentials and the
 * webhook secret are encrypted with the app key and never sent to the
 * browser or the audit log.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $provider
 * @property string $mode
 * @property string $status
 * @property array<string, string> $credentials_enc
 * @property string|null $webhook_secret_enc
 * @property bool $is_enabled
 * @property string|null $label
 * @property string|null $last_error
 * @property CarbonImmutable|null $verified_at
 * @property string|null $connected_by
 */
class GatewayAccount extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'payment_gateway_accounts';

    protected $fillable = ['provider', 'mode', 'status', 'credentials_enc', 'webhook_secret_enc', 'is_enabled', 'label', 'last_error', 'verified_at', 'connected_by'];

    protected $hidden = ['credentials_enc', 'webhook_secret_enc'];

    protected $attributes = ['status' => 'pending', 'mode' => 'test', 'is_enabled' => true];

    protected function casts(): array
    {
        return [
            'credentials_enc' => 'encrypted:array',
            'webhook_secret_enc' => 'encrypted',
            'is_enabled' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public static function forProvider(string $provider): ?self
    {
        return self::query()->where('provider', $provider)->first();
    }

    /** Whether students can pay through it now. */
    public function isUsable(): bool
    {
        return $this->status === 'active' && $this->is_enabled;
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    public function credential(string $key): string
    {
        return (string) ($this->credentials_enc[$key] ?? '');
    }

    /** The address to paste into the gateway's webhook settings. */
    public function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/webhooks/payments/'.$this->provider.'/'.$this->id;
    }
}
