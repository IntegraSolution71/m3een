<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\BillingSetting;

/**
 * Billing rules that Bedaya staff edit (billing_settings). The defaults
 * below only apply when a row is missing.
 */
class BillingSettings
{
    public const array DEFAULTS = [
        'trial_days' => 14,
        'grace_days' => 7,
        'read_only_days' => 30,
        'renewal_notice_days' => 7,
        'invoice_due_days' => 7,
        'limit_warning_percent' => 80,
        'currency' => 'EGP',
    ];

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values ??= [
            ...self::DEFAULTS,
            ...BillingSetting::query()->pluck('value', 'key')->all(),
        ];
    }

    public function int(string $key): int
    {
        return (int) ($this->all()[$key] ?? self::DEFAULTS[$key] ?? 0);
    }

    public function currency(): string
    {
        return (string) $this->all()['currency'];
    }

    public function set(string $key, mixed $value, ?string $userId): void
    {
        BillingSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
        $this->values = null;
    }
}
