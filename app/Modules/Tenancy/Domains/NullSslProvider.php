<?php

namespace App\Modules\Tenancy\Domains;

/**
 * For local and staging setups where TLS is terminated by something else
 * (a reverse proxy, or plain HTTP). Reports every certificate as active.
 */
class NullSslProvider implements SslProvider
{
    public function register(string $host): SslStatus
    {
        return new SslStatus('active');
    }

    public function status(string $host, ?string $providerRef): SslStatus
    {
        return new SslStatus('active', $providerRef);
    }

    public function remove(?string $providerRef): void {}
}
