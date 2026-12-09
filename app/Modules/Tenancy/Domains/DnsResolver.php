<?php

namespace App\Modules\Tenancy\Domains;

/**
 * DNS lookups used to verify custom domains. Swapped for a fake in tests.
 */
interface DnsResolver
{
    /** @return list<string> TXT record values for the name. */
    public function txt(string $name): array;

    /** @return list<string> CNAME targets for the name, lower case, no trailing dot. */
    public function cname(string $name): array;

    /** @return list<string> IPv4 addresses for the name. */
    public function a(string $name): array;
}
