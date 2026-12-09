<?php

namespace App\Modules\Tenancy\Domains;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare for SaaS custom hostnames: Cloudflare validates the hostname
 * over HTTP once the CNAME points at M3een, then issues and renews a DV
 * certificate for it.
 *
 * API: POST/GET/DELETE /zones/{zone_id}/custom_hostnames[/{id}]
 * https://developers.cloudflare.com/api/resources/custom_hostnames/
 */
class CloudflareSslProvider implements SslProvider
{
    /** Certificate states that will not become active without action. */
    private const array FAILED = [
        'deleted', 'expired', 'initializing_timed_out', 'validation_timed_out',
        'issuance_timed_out', 'deployment_timed_out', 'deletion_timed_out', 'inactive',
    ];

    /** Hostname states that mean Cloudflare refused it. */
    private const array BLOCKED = ['blocked', 'pending_blocked', 'moved', 'deleted', 'test_blocked', 'test_failed'];

    public function register(string $host): SslStatus
    {
        $existing = $this->client()->get($this->path(), ['hostname' => $host]);

        if ($existing->successful() && ($found = $existing->json('result.0')) !== null) {
            return $this->toStatus($found);
        }

        $response = $this->client()->post($this->path(), [
            'hostname' => $host,
            'ssl' => ['method' => 'http', 'type' => 'dv'],
        ]);

        return $this->fromResponse($response);
    }

    public function status(string $host, ?string $providerRef): SslStatus
    {
        if ($providerRef === null) {
            return $this->register($host);
        }

        return $this->fromResponse($this->client()->get($this->path($providerRef)));
    }

    public function remove(?string $providerRef): void
    {
        if ($providerRef !== null) {
            $this->client()->delete($this->path($providerRef));
        }
    }

    private function fromResponse(Response $response): SslStatus
    {
        if (! $response->successful() || $response->json('success') === false) {
            $message = (string) ($response->json('errors.0.message') ?? 'HTTP '.$response->status());

            return new SslStatus('pending', null, 'Cloudflare: '.$message);
        }

        return $this->toStatus((array) $response->json('result'));
    }

    /** @param  array<string, mixed>  $result */
    private function toStatus(array $result): SslStatus
    {
        $hostname = (string) ($result['status'] ?? 'pending');
        $ssl = (string) data_get($result, 'ssl.status', 'initializing');
        $ref = isset($result['id']) ? (string) $result['id'] : null;

        if (in_array($hostname, self::BLOCKED, true)) {
            return new SslStatus('failed', $ref, "Cloudflare hostname status: {$hostname}");
        }

        if (in_array($ssl, self::FAILED, true)) {
            return new SslStatus('failed', $ref, "Certificate status: {$ssl}");
        }

        return new SslStatus($hostname === 'active' && $ssl === 'active' ? 'active' : 'pending', $ref);
    }

    private function path(?string $id = null): string
    {
        return '/zones/'.config('m3een.domains.cloudflare.zone_id').'/custom_hostnames'.($id === null ? '' : '/'.rawurlencode($id));
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl((string) config('m3een.domains.cloudflare.base_url'))
            ->withToken((string) config('m3een.domains.cloudflare.api_token'))
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 200, throw: false);
    }
}
