<?php

namespace App\Modules\Tenancy\Domains;

/**
 * Uses the server's own resolver through PHP's dns_get_record().
 */
class NativeDnsResolver implements DnsResolver
{
    public function txt(string $name): array
    {
        return array_map(
            fn (array $r) => (string) ($r['txt'] ?? implode('', $r['entries'] ?? [])),
            $this->lookup($name, DNS_TXT),
        );
    }

    public function cname(string $name): array
    {
        return array_map(
            fn (array $r) => strtolower(rtrim((string) ($r['target'] ?? ''), '.')),
            $this->lookup($name, DNS_CNAME),
        );
    }

    public function a(string $name): array
    {
        return array_map(fn (array $r) => (string) ($r['ip'] ?? ''), $this->lookup($name, DNS_A));
    }

    /** @return list<array<string, mixed>> */
    private function lookup(string $name, int $type): array
    {
        $records = @dns_get_record($name, $type);

        return is_array($records) ? $records : [];
    }
}
