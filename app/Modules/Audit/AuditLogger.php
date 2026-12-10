<?php

namespace App\Modules\Audit;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes audit entries. The academy is always the one in scope: an entry
 * written on an academy's host belongs to that academy, an entry written
 * with no academy in scope is a platform event.
 */
class AuditLogger
{
    /** Attributes never copied into before/after. */
    private const array REDACTED = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'token', 'credentials_enc', 'webhook_secret_enc',
    ];

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        Model|string|null $entity = null,
        ?string $entityId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $actorUserId = null,
    ): AuditLog {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $entityType = $entity instanceof Model ? $entity->getTable() : $entity;
        $entityId ??= $entity instanceof Model ? (string) $entity->getKey() : null;

        return AuditLog::query()->create([
            'tenant_id' => $this->context->id(),
            'actor_user_id' => $actorUserId ?? (Auth::hasUser() ? Auth::id() : null),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before' => $this->clean($before),
            'after' => $this->clean($after),
            'ip' => $request instanceof Request ? $request->ip() : null,
            'user_agent' => $request instanceof Request ? Str::limit((string) $request->userAgent(), 500, '') : null,
            'request_id' => $request instanceof Request ? $request->headers->get('X-Request-Id') : null,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function clean(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach (self::REDACTED as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = '[redacted]';
            }
        }

        unset($values['created_at'], $values['updated_at']);

        return $values === [] ? null : $values;
    }
}
