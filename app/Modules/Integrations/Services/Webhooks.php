<?php

namespace App\Modules\Integrations\Services;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Integrations\Jobs\DeliverWebhook;
use App\Modules\Integrations\Models\WebhookDelivery;
use App\Modules\Integrations\Models\WebhookEndpoint;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emits an event of the academy in scope to its subscribed endpoints. One
 * delivery row per endpoint, sent by a queued job after the transaction
 * commits (so a rolled-back change is never announced). Needs API access
 * on the plan. Emitting never breaks the action that caused it.
 */
class Webhooks
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param array<string, mixed> $data */
    public function emit(string $event, array $data): int
    {
        if ($this->context->tenant() === null) {
            return 0;
        }

        try {
            // A savepoint: a failure here cannot spoil the caller's transaction.
            return DB::transaction(fn () => $this->emitNow($event, $data));
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** @param array<string, mixed> $data */
    private function emitNow(string $event, array $data): int
    {
        $endpoints = WebhookEndpoint::query()->where('is_active', true)->get()->filter(fn (WebhookEndpoint $e) => $e->wants($event));
        if ($endpoints->isEmpty() || ! app(Entitlements::class)->allows('api_access')) {
            return 0;
        }

        foreach ($endpoints as $endpoint) {
            $this->queue($endpoint, $event, $data);
        }

        return $endpoints->count();
    }

    /** @param array<string, mixed> $data */
    public function queue(WebhookEndpoint $endpoint, string $event, array $data): WebhookDelivery
    {
        $tenant = $this->context->require();
        $id = (string) Str::uuid7();

        $delivery = WebhookDelivery::query()->create([
            'id' => $id,
            'endpoint_id' => $endpoint->id,
            'event' => $event,
            'payload' => [
                'id' => $id,
                'event' => $event,
                'created_at' => now()->toIso8601String(),
                'academy' => ['id' => $tenant->id, 'slug' => $tenant->slug],
                'data' => $data,
            ],
            'next_attempt_at' => null,
        ]);

        DeliverWebhook::dispatch($delivery->id)->afterCommit();

        return $delivery;
    }

    /** The signature header for a body: sha256 HMAC of "timestamp.body". */
    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function newSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }
}
