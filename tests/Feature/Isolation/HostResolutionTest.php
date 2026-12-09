<?php

namespace Tests\Feature\Isolation;

use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolation test 10 (architecture doc): a domain verified for A cannot be
 * verified by B, and an unverified or unknown host serves nothing.
 */
class HostResolutionTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_unknown_hosts_get_a_plain_404(): void
    {
        $this->academy('alpha');

        $this->get('http://nope.m3een.test/')->assertNotFound();
        $this->get('http://evil.example.com/login')->assertNotFound();
    }

    public function test_each_academy_host_serves_its_own_academy(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->get($this->host($a))->assertOk()->assertSee('Alpha Academy');
        $this->get($this->host($b))->assertOk()->assertSee('Bravo Academy')->assertDontSee('Alpha Academy');
    }

    public function test_an_unverified_custom_domain_serves_nothing(): void
    {
        $a = $this->academy('alpha');

        $this->inTenant($a, fn () => TenantDomain::query()->create([
            'host' => 'learn.example.com',
            'kind' => TenantDomain::KIND_CUSTOM,
        ]));

        $this->get('http://learn.example.com/')->assertNotFound();

        $this->inTenant($a, fn () => TenantDomain::query()->where('host', 'learn.example.com')->update(['verified_at' => now()]));

        $this->get('http://learn.example.com/')->assertOk()->assertSee('Alpha Academy');
    }

    public function test_a_domain_already_used_by_one_academy_cannot_be_verified_by_another(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->inTenant($a, fn () => TenantDomain::query()->create([
            'host' => 'learn.example.com',
            'kind' => TenantDomain::KIND_CUSTOM,
            'verified_at' => now(),
        ]));

        // Since phase 3 a pending claim is allowed (so nobody can squat a
        // domain), but it can never become live while A holds the host.
        $claim = $this->inTenant($b, fn () => TenantDomain::query()->create([
            'host' => 'LEARN.example.com',
            'kind' => TenantDomain::KIND_CUSTOM,
        ]));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->inTenant($b, fn () => $claim->forceFill(['verified_at' => now()])->save());
    }

    public function test_an_academy_cannot_see_another_academys_domains(): void
    {
        $a = $this->academy('alpha');
        $this->academy('bravo');

        $hosts = $this->inTenant($a, fn () => TenantDomain::withoutTenantScope()->pluck('host')->all());

        $this->assertSame(['alpha.m3een.test'], $hosts);
    }
}
