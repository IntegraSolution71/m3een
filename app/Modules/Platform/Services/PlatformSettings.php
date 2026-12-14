<?php

namespace App\Modules\Platform\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Platform\Models\PlatformSetting;

/**
 * Platform configuration, edited by Bedaya staff on admin.m3een.io
 * (platform.configure). Defaults live in config/m3een.php under
 * platform_settings; a saved value replaces its default.
 */
class PlatformSettings
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function __construct(private readonly AuditLogger $audit) {}

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->values === null) {
            $this->values = config('m3een.platform_settings');
            foreach (PlatformSetting::query()->whereIn('key', array_keys($this->values))->get() as $row) {
                $this->values[$row->key] = $row->value;
            }
        }

        return $this->values;
    }

    /** @param array<string, mixed> $values */
    public function save(array $values, string $staffUserId): void
    {
        $before = $this->all();
        $changed = [];

        foreach ($values as $key => $value) {
            if (! array_key_exists($key, config('m3een.platform_settings'))) {
                continue;
            }
            if ($before[$key] === $value) {
                continue;
            }
            PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $staffUserId]);
            $changed[$key] = $value;
        }

        $this->values = null;

        if ($changed !== []) {
            $this->audit->record('platform.settings_updated', 'platform_settings', before: array_intersect_key($before, $changed), after: $changed);
        }
    }

    public function flush(): void
    {
        $this->values = null;
    }
}
