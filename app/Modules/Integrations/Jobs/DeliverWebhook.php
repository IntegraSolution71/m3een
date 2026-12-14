<?php

namespace App\Modules\Integrations\Jobs;

use App\Modules\Integrations\Models\WebhookDelivery;
use App\Modules\Integrations\Models\WebhookEndpoint;
use App\Modules\Integrations\Services\SafeUrl;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Tenancy\Jobs\TenantJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends one webhook delivery, inside the academy's scope. Any 2xx answer
 * counts; redirects are not followed. On failure the next try is set from
 * m3een.webhooks.backoff_minutes (picked up by m3een:webhooks-retry), and
 * an endpoint failing too often in a row is switched off.
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable, TenantJob;

    public int $tries = 1;

    public function __construct(public string $deliveryId)
    {
        $this->captureTenant();
    }

    public function handle(SafeUrl $safe): void
    {
        $delivery = WebhookDelivery::query()->find($this->deliveryId);
        if ($delivery === null || $delivery->status !== WebhookDelivery::PENDING) {
            return;
        }

        $endpoint = WebhookEndpoint::query()->find($delivery->endpoint_id);
        if ($endpoint === null || ! $endpoint->is_active) {
            $delivery->forceFill(['status' => WebhookDelivery::FAILED, 'last_error' => 'Endpoint switched off.', 'next_attempt_at' => null])->save();

            return;
        }

        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = now()->getTimestamp();
        [$error, $ip] = $safe->inspect($endpoint->url);
        $code = null;

        if ($error === null) {
            try {
                $response = Http::timeout((int) config('m3een.webhooks.timeout_seconds', 10))
                    ->withoutRedirecting()
                    ->withOptions(['curl' => [CURLOPT_RESOLVE => [self::pin((string) $endpoint->url, (string) $ip)]]])
                    ->withHeaders([
                        'User-Agent' => 'M3een-Webhooks/1.0',
                        'X-M3een-Event' => $delivery->event,
                        'X-M3een-Delivery' => $delivery->id,
                        'X-M3een-Timestamp' => (string) $timestamp,
                        'X-M3een-Signature' => Webhooks::sign($endpoint->secret_enc, $timestamp, $body),
                    ])
                    ->withBody($body, 'application/json')
                    ->post($endpoint->url);
                $code = $response->status();
                $error = $response->successful() ? null : 'HTTP '.$code;
            } catch (Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 300);
            }
        }

        $attempts = $delivery->attempts + 1;

        if ($error === null) {
            $delivery->forceFill(['status' => WebhookDelivery::DELIVERED, 'attempts' => $attempts, 'response_code' => $code, 'last_error' => null, 'delivered_at' => now(), 'next_attempt_at' => null])->save();
            if ($endpoint->failures_in_row > 0) {
                $endpoint->forceFill(['failures_in_row' => 0])->saveQuietly();
            }

            return;
        }

        $backoff = (array) config('m3een.webhooks.backoff_minutes', []);
        $next = $backoff[$attempts - 1] ?? null;
        $delivery->forceFill([
            'status' => $next === null ? WebhookDelivery::FAILED : WebhookDelivery::PENDING,
            'attempts' => $attempts,
            'response_code' => $code,
            'last_error' => $error,
            'next_attempt_at' => $next === null ? null : now()->addMinutes((int) $next),
        ])->save();

        $failures = $endpoint->failures_in_row + 1;
        $off = $failures >= (int) config('m3een.webhooks.disable_after_failures', 20);
        $endpoint->forceFill([
            'failures_in_row' => $failures,
            'is_active' => $off ? false : $endpoint->is_active,
            'disabled_at' => $off ? now() : $endpoint->disabled_at,
        ])->save();
    }

    /** "host:port:address" for curl, so the request goes to the address that was checked. */
    public static function pin(string $url, string $ip): string
    {
        $parts = (array) parse_url($url);
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        $port = (int) ($parts['port'] ?? 443);
        $address = str_contains($ip, ':') ? '['.$ip.']' : $ip;
        $hostPart = str_contains($host, ':') ? '['.$host.']' : $host;

        return $hostPart.':'.$port.':'.$address;
    }
}
