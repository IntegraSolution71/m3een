<?php

namespace App\Modules\Tenancy\Domains;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connecting an academy's own domain.
 *
 * 1. The owner adds the host. It is stored as a pending claim with a random
 *    verification token; several academies may claim the same host, so no
 *    one can block a domain they do not control.
 * 2. The owner adds a TXT record (proves ownership) and a CNAME or A record
 *    (routes traffic to M3een).
 * 3. A check (button or scheduler) looks both up. When they match, the host
 *    is registered with the SSL provider.
 * 4. When the certificate is active the domain gets verified_at and starts
 *    serving. A verified host is unique across M3een (database index).
 *
 * Runs inside the academy's scope: row-level security covers every row.
 */
class CustomDomainService
{
    public function __construct(
        private readonly DnsResolver $dns,
        private readonly SslProvider $ssl,
    ) {}

    public function add(string $input): TenantDomain
    {
        $host = self::normalise($input);
        $root = strtolower((string) config('m3een.root_domain'));

        $fail = fn (string $message, array $replace = []) => throw ValidationException::withMessages(['host' => __($message, $replace)]);

        if ($host === null) {
            $fail('Enter a domain name such as academy.example.com.');
        }

        if ($host === $root || str_ends_with($host, '.'.$root)) {
            $fail('Addresses under :root are given by M3een, not connected.', ['root' => $root]);
        }

        // The plan (and add-ons) set how many; the config value is a hard
        // ceiling for plans without a limit.
        $allowed = app(Entitlements::class)->limit('custom_domains') ?? (int) config('m3een.domains.max_custom_per_academy');
        if (TenantDomain::query()->where('kind', TenantDomain::KIND_CUSTOM)->count() >= $allowed) {
            $fail($allowed === 0
                ? 'Custom domains are not included in your plan. Upgrade or add a custom domain on the plan page.'
                : 'This academy has reached its number of custom domains.');
        }

        if (TenantDomain::query()->where('host', $host)->exists()) {
            $fail('This domain is already added to your academy.');
        }

        if ((bool) DB::selectOne('SELECT m3een_host_in_use(?) AS used', [$host])->used) {
            $fail('This domain is already connected to another academy.');
        }

        return TenantDomain::query()->create([
            'host' => $host,
            'kind' => TenantDomain::KIND_CUSTOM,
            'dns_status' => 'pending',
            'cert_status' => 'pending',
            'is_primary' => false,
            'verification_token' => 'm3een-'.Str::lower(Str::random(32)),
        ]);
    }

    /**
     * Looks up the DNS records and, once they are right, the certificate.
     * Safe to run any number of times.
     */
    public function check(TenantDomain $domain): TenantDomain
    {
        if ($domain->kind !== TenantDomain::KIND_CUSTOM) {
            return $domain;
        }

        $domain->last_checked_at = now();
        $error = $this->dnsError($domain);

        if ($error !== null) {
            $domain->dns_status = $domain->verified_at === null ? 'pending' : 'failed';
            $domain->last_error = $error;
            $domain->save();

            return $domain;
        }

        $domain->dns_status = 'active';
        $domain->dns_verified_at ??= now();

        $ssl = $domain->provider_ref === null
            ? $this->ssl->register($domain->host)
            : $this->ssl->status($domain->host, $domain->provider_ref);

        $domain->provider_ref = $ssl->providerRef ?? $domain->provider_ref;
        $domain->cert_status = $ssl->status;
        $domain->last_error = $ssl->error;

        if ($ssl->isActive() && $domain->verified_at === null) {
            $domain->verified_at = now();
        }

        try {
            DB::transaction(fn () => $domain->save());
        } catch (UniqueConstraintViolationException) {
            // Another academy proved ownership first.
            $domain->refresh();
            $domain->forceFill([
                'dns_status' => 'failed',
                'last_error' => __('This domain is already connected to another academy.'),
                'last_checked_at' => now(),
            ])->save();
        }

        return $domain;
    }

    public function makePrimary(TenantDomain $domain): void
    {
        if ($domain->verified_at === null) {
            throw ValidationException::withMessages(['host' => __('Only a connected domain can be the main address.')]);
        }

        DB::transaction(function () use ($domain) {
            TenantDomain::query()->whereKeyNot($domain->id)->where('is_primary', true)->update(['is_primary' => false]);
            $domain->forceFill(['is_primary' => true])->save();
        });
    }

    public function remove(TenantDomain $domain): void
    {
        if ($domain->kind !== TenantDomain::KIND_CUSTOM) {
            throw ValidationException::withMessages(['host' => __('The M3een address of an academy cannot be removed.')]);
        }

        DB::transaction(function () use ($domain) {
            if ($domain->is_primary) {
                $domain->forceFill(['is_primary' => false])->save();
                TenantDomain::query()->where('kind', TenantDomain::KIND_SUBDOMAIN)->update(['is_primary' => true]);
            }

            $domain->delete();
        });

        $this->ssl->remove($domain->provider_ref);
    }

    /**
     * The DNS records the academy owner has to add.
     *
     * @return list<array{type: string, name: string, value: string, purpose: string}>
     */
    public function instructions(TenantDomain $domain): array
    {
        $records = [[
            'type' => 'TXT',
            'name' => config('m3een.domains.txt_prefix').'.'.$domain->host,
            'value' => (string) $domain->verification_token,
            'purpose' => 'ownership',
        ], [
            'type' => 'CNAME',
            'name' => $domain->host,
            'value' => (string) config('m3een.domains.custom_domain_target'),
            'purpose' => 'routing',
        ]];

        foreach (config('m3een.domains.custom_domain_ips') as $ip) {
            $records[] = ['type' => 'A', 'name' => $domain->host, 'value' => $ip, 'purpose' => 'routing_apex'];
        }

        return $records;
    }

    private function dnsError(TenantDomain $domain): ?string
    {
        $txtName = config('m3een.domains.txt_prefix').'.'.$domain->host;
        $token = (string) $domain->verification_token;

        if (! in_array($token, array_map('trim', $this->dns->txt($txtName)), true)) {
            return __('TXT record :name not found yet. DNS changes can take up to an hour.', ['name' => $txtName]);
        }

        $target = strtolower((string) config('m3een.domains.custom_domain_target'));
        $cnames = $this->dns->cname($domain->host);

        if (in_array($target, $cnames, true)) {
            return null;
        }

        $allowedIps = config('m3een.domains.custom_domain_ips');
        $ips = $this->dns->a($domain->host);

        if ($cnames === [] && $allowedIps !== [] && $ips !== [] && array_diff($ips, $allowedIps) === []) {
            return null;
        }

        return __(':host does not point to :target yet.', ['host' => $domain->host, 'target' => $target]);
    }

    /**
     * Lower-cases, strips a scheme, path, port and trailing dot, converts an
     * Arabic (IDN) name to its ASCII form, and checks the result is a valid
     * public host name. Returns null when it is not.
     */
    public static function normalise(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = (string) preg_replace('#[/?\#].*$#', '', $host);
        $host = (string) preg_replace('#:\d+$#', '', $host);
        $host = rtrim($host, '.');

        if ($host !== '' && preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $host = (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }

        $label = '(?!-)[a-z0-9-]{1,63}(?<!-)';

        if (strlen($host) > 253 || ! preg_match("/^(?:{$label}\\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/", $host)) {
            return null;
        }

        return $host;
    }
}
