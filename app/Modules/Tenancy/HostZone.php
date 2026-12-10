<?php

namespace App\Modules\Tenancy;

/**
 * Which part of M3een a host name belongs to.
 */
enum HostZone: string
{
    /** app.m3een.io (and the bare root domain): sign-up, "my academies". */
    case Central = 'central';

    /** admin.m3een.io: the Bedaya Super Admin. */
    case Admin = 'admin';

    /** name.m3een.io or a verified custom domain: one academy. */
    case Tenant = 'tenant';

    public static function forHost(string $host): self
    {
        $host = strtolower($host);
        $root = strtolower((string) config('m3een.root_domain'));

        return match ($host) {
            $root, config('m3een.central_subdomain').'.'.$root => self::Central,
            config('m3een.admin_subdomain').'.'.$root => self::Admin,
            default => self::Tenant,
        };
    }

    public static function current(): self
    {
        $zone = request()->attributes->get('m3een.zone');

        return $zone instanceof self ? $zone : self::forHost(request()->getHost());
    }
}
