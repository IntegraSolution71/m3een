<?php

namespace App\Modules\Integrations\Services;

/**
 * Refuses webhook addresses that point inside M3een's own network: only
 * https, no credentials, no non-standard ports, and every address the
 * host resolves to must be public. Checked when saved and before every
 * delivery (the DNS answer may change).
 */
class SafeUrl
{
    /** @var (callable(string): list<string>)|null */
    public static $resolver = null;

    public function check(string $url): ?string
    {
        return $this->inspect($url)[0];
    }

    /**
     * Checks the address and returns [error, address to connect to]. The
     * caller pins its connection to that address, so a DNS answer that
     * changes between the check and the request (DNS rebinding) cannot
     * point the request somewhere else.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function inspect(string $url): array
    {
        $error = $this->validate($url, $ip);

        return [$error, $error === null ? $ip : null];
    }

    private function validate(string $url, ?string &$pinned): ?string
    {
        $pinned = null;
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            return __('Use an https:// address.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return __('The address may not contain a user name or password.');
        }
        if (isset($parts['port']) && ! in_array((int) $parts['port'], [443, 8443], true)) {
            return __('Use the standard https port.');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            return __('This address is not reachable from the internet.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
        if ($ips === []) {
            return __('This host name could not be found.');
        }

        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                return __('This address is not reachable from the internet.');
            }
        }

        $pinned = $ips[0];

        return null;
    }

    /**
     * True only for a globally routable unicast address. PHP's own
     * private/reserved flags miss IPv4 hidden inside IPv6 (::ffff:10.0.0.1,
     * NAT64, 6to4), carrier-grade NAT, benchmarking and multicast ranges.
     */
    public static function isPublic(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }

        if (strlen($bin) === 16) {
            $embedded = match (true) {
                // ::ffff:a.b.c.d (mapped) and ::a.b.c.d (compatible, deprecated)
                str_starts_with($bin, str_repeat("\0", 10)."\xff\xff"), str_starts_with($bin, str_repeat("\0", 12)) => substr($bin, 12, 4),
                // 64:ff9b::/96 NAT64 and 64:ff9b:1::/48 local NAT64
                str_starts_with($bin, "\x00\x64\xff\x9b") => substr($bin, 12, 4),
                // 2002::/16 6to4 carries the IPv4 address in bits 16-47
                str_starts_with($bin, "\x20\x02") => substr($bin, 2, 4),
                default => null,
            };
            if ($embedded !== null) {
                return self::isPublic((string) inet_ntop($embedded));
            }
            // ff00::/8 multicast, 2001:db8::/32 documentation, 100::/64 discard
            if ($bin[0] === "\xff" || str_starts_with($bin, "\x20\x01\x0d\xb8") || str_starts_with($bin, "\x01\x00".str_repeat("\0", 6))) {
                return false;
            }
        } else {
            foreach (['0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3'] as $range) {
                [$net, $bits] = explode('/', $range);
                $mask = -1 << (32 - (int) $bits);
                if ((ip2long($ip) & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /** @return list<string> */
    private function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }

        $ips = [];
        foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $r) {
            $ip = $r['ip'] ?? $r['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        return $ips;
    }
}
