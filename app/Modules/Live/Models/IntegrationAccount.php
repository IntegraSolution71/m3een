<?php

namespace App\Modules\Live\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An academy's connection to an outside service it owns: Zoom, and (phase
 * 8) Twilio for SMS and the WhatsApp Cloud API.
 * Credentials and the webhook secret are encrypted with the app key and
 * never sent to the browser or the audit log.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $provider
 * @property string $status
 * @property array<string, string> $credentials_enc
 * @property array<string, string|null> $settings
 * @property bool $is_enabled
 * @property string|null $webhook_secret_enc
 * @property string|null $external_account_email
 * @property string|null $last_error
 * @property CarbonImmutable|null $verified_at
 * @property string|null $connected_by
 */
class IntegrationAccount extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['provider', 'status', 'credentials_enc', 'webhook_secret_enc', 'external_account_email', 'last_error', 'verified_at', 'connected_by', 'settings', 'is_enabled'];

    protected $hidden = ['credentials_enc', 'webhook_secret_enc'];

    protected $attributes = ['status' => 'pending', 'settings' => '{}', 'is_enabled' => true];

    protected function casts(): array
    {
        return [
            'credentials_enc' => 'encrypted:array',
            'webhook_secret_enc' => 'encrypted',
            'verified_at' => 'datetime',
            'settings' => 'array',
            'is_enabled' => 'boolean',
        ];
    }

    public static function zoom(): ?self
    {
        return self::query()->where('provider', 'zoom')->first();
    }

    public static function forProvider(string $provider): ?self
    {
        return self::query()->where('provider', $provider)->first();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** The address to paste into the Zoom app's event subscription. */
    public function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/webhooks/zoom/'.$this->id;
    }

    /** Where Twilio or Meta send delivery statuses for this account. */
    public function messagingWebhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/webhooks/messaging/'.$this->provider.'/'.$this->id;
    }
}
