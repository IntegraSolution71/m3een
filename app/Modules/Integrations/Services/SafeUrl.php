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
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return __('This address is not reachable from the internet.');
            }
        }

        return null;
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
