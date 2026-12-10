<?php

namespace App\Modules\Tenancy\Domains;

/**
 * Issues and renews TLS certificates for academy custom domains. In
 * production this is Cloudflare for SaaS; locally certificates are handled
 * outside the app.
 */
interface SslProvider
{
    /** Registers the host and returns the provider's reference and status. */
    public function register(string $host): SslStatus;

    /** Current certificate status for a registered host. */
    public function status(string $host, ?string $providerRef): SslStatus;

    public function remove(?string $providerRef): void;
}
