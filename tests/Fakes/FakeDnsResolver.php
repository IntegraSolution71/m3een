<?php

namespace Tests\Fakes;

use App\Modules\Tenancy\Domains\DnsResolver;

/** DNS records set by the test instead of looked up. */
class FakeDnsResolver implements DnsResolver
{
    /** @var array<string, array<string, list<string>>> */
    public array $records = ['TXT' => [], 'CNAME' => [], 'A' => []];

    public function set(string $type, string $name, string ...$values): self
    {
        $this->records[$type][strtolower($name)] = array_values($values);

        return $this;
    }

    public function txt(string $name): array
    {
        return $this->records['TXT'][strtolower($name)] ?? [];
    }

    public function cname(string $name): array
    {
        return $this->records['CNAME'][strtolower($name)] ?? [];
    }

    public function a(string $name): array
    {
        return $this->records['A'][strtolower($name)] ?? [];
    }
}
