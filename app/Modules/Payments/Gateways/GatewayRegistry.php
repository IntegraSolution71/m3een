<?php

namespace App\Modules\Payments\Gateways;

use InvalidArgumentException;

/**
 * The payment providers M3een supports. Adding a provider is one adapter
 * class implementing PaymentGateway and one line in config/m3een.php.
 */
class GatewayRegistry
{
    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    /** @return list<string> */
    public function providers(): array
    {
        return array_keys((array) config('m3een.payments.gateways'));
    }

    public function has(string $provider): bool
    {
        return array_key_exists($provider, (array) config('m3een.payments.gateways'));
    }

    public function get(string $provider): PaymentGateway
    {
        if (! $this->has($provider)) {
            throw new InvalidArgumentException("Unknown payment provider [{$provider}].");
        }

        return $this->resolved[$provider] ??= app((string) config("m3een.payments.gateways.{$provider}"));
    }
}
