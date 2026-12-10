<?php

namespace Tests\Feature\Academy;

use App\Models\User;
use App\Modules\Tenancy\Domains\CloudflareSslProvider;
use App\Modules\Tenancy\Domains\CustomDomainService;
use App\Modules\Tenancy\Domains\DnsResolver;
use App\Modules\Tenancy\Domains\SslProvider;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\Fakes\FakeDnsResolver;
use Tests\TestCase;

/**
 * Connecting an academy's own domain: DNS ownership proof, routing, SSL,
 * the main address, and protection against domain squatting.
 */
class CustomDomainTest extends TestCase
{
    use CreatesTenants, RefreshDatabase {
        CreatesTenants::academy as newAcademy;
    }

    private FakeDnsResolver $dns;

    /** Custom domains come with the Business plan (three of them). */
    protected function academy(string $slug, string $type = Tenant::TYPE_INSTITUTION, ?User $owner = null): Tenant
    {
        return $this->onPlan($this->newAcademy($slug, $type, $owner), 'business');
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'm3een.domains.custom_domain_target' => 'customers.m3een.test',
            'm3een.domains.ssl_provider' => null,
        ]);
        $this->dns = new FakeDnsResolver;
        $this->app->instance(DnsResolver::class, $this->dns);
    }

    public function test_the_owner_adds_a_domain_and_sees_the_dns_records_to_create(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, '/manage/domains'), ['host' => 'https://Learn.Example.com/some/path'])
            ->assertSessionHasNoErrors();

        $domain = $this->domain($a, 'learn.example.com');
        $this->assertSame('custom', $domain->kind);
        $this->assertNull($domain->verified_at);
        $this->assertStringStartsWith('m3een-', (string) $domain->verification_token);

        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, '/manage/domains'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('manage/domains')
                ->has('domains', 2)
                ->where('domains.1.host', 'learn.example.com')
                ->where('domains.1.records.0', [
                    'type' => 'TXT',
                    'name' => '_m3een-verify.learn.example.com',
                    'value' => $domain->verification_token,
                    'purpose' => 'ownership',
                ])
                ->where('domains.1.records.1.value', 'customers.m3een.test'));

        // Pending: the host serves nothing yet.
        $this->get('http://learn.example.com/')->assertNotFound();
    }

    public function test_bad_hosts_are_refused(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        foreach (['not a domain', 'localhost', '127.0.0.1', 'evil.m3een.test', 'm3een.test', '-bad-.example.com'] as $host) {
            $this->actingAs($owner)
                ->from($this->host($a, '/manage/domains'))
                ->post($this->host($a, '/manage/domains'), ['host' => $host])
                ->assertSessionHasErrors('host');
        }
    }

    public function test_arabic_domain_names_are_stored_in_their_ascii_form(): void
    {
        $this->assertSame('xn--mgbh0fb.xn--ngbrx', CustomDomainService::normalise('مثال.عرب'));
    }

    public function test_the_domain_connects_only_after_ownership_and_routing_are_proven(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $domain = $this->addDomain($a, 'learn.example.com');

        // Nothing in DNS yet.
        $this->actingAs($owner)->post($this->host($a, "/manage/domains/{$domain->id}/check"));
        $domain = $this->domain($a, 'learn.example.com');
        $this->assertSame('pending', $domain->dns_status);
        $this->assertStringContainsString('_m3een-verify.learn.example.com', (string) $domain->last_error);

        // Pointing the CNAME is not enough: ownership needs the TXT token.
        $this->dns->set('CNAME', 'learn.example.com', 'customers.m3een.test');
        $this->actingAs($owner)->post($this->host($a, "/manage/domains/{$domain->id}/check"));
        $this->assertNull($this->domain($a, 'learn.example.com')->verified_at);

        $this->dns->set('TXT', '_m3een-verify.learn.example.com', (string) $domain->verification_token);
        $this->actingAs($owner)
            ->post($this->host($a, "/manage/domains/{$domain->id}/check"))
            ->assertSessionHas('status', 'domain-connected');

        $domain = $this->domain($a, 'learn.example.com');
        $this->assertNotNull($domain->verified_at);
        $this->assertSame('active', $domain->dns_status);
        $this->assertSame('active', $domain->cert_status);

        $this->get('http://learn.example.com/')->assertOk()->assertSee('Alpha Academy');
    }

    public function test_an_apex_domain_may_point_a_records_at_m3een(): void
    {
        config(['m3een.domains.custom_domain_ips' => ['203.0.113.10']]);
        $a = $this->academy('alpha');
        $domain = $this->addDomain($a, 'alpha-school.com');

        $this->dns->set('TXT', '_m3een-verify.alpha-school.com', (string) $domain->verification_token);
        $this->dns->set('A', 'alpha-school.com', '198.51.100.7');
        $this->check($a, $domain);
        $this->assertNull($this->domain($a, 'alpha-school.com')->verified_at, 'A record to a foreign IP must not connect.');

        $this->dns->set('A', 'alpha-school.com', '203.0.113.10');
        $this->check($a, $domain);
        $this->assertNotNull($this->domain($a, 'alpha-school.com')->verified_at);
    }

    public function test_an_academy_cannot_squat_a_domain_it_does_not_control(): void
    {
        $owner = $this->academy('owner-academy');
        $squatter = $this->academy('squatter');

        // The squatter claims the host first.
        $claim = $this->addDomain($squatter, 'learn.example.com');

        // The real owner can still add it, and proves it with its own token.
        $real = $this->addDomain($owner, 'learn.example.com');
        $this->dns->set('CNAME', 'learn.example.com', 'customers.m3een.test');
        $this->dns->set('TXT', '_m3een-verify.learn.example.com', (string) $real->verification_token);

        $this->check($squatter, $claim);
        $this->assertNull($this->domain($squatter, 'learn.example.com')->verified_at);

        $this->check($owner, $real);
        $this->assertNotNull($this->domain($owner, 'learn.example.com')->verified_at);

        $this->get('http://learn.example.com/')->assertOk()->assertSee('Owner-academy Academy');

        // Once connected, nobody else can even add it.
        $other = $this->academy('third');
        $this->actingAs($this->ownerOf($other))
            ->from($this->host($other, '/manage/domains'))
            ->post($this->host($other, '/manage/domains'), ['host' => 'learn.example.com'])
            ->assertSessionHasErrors('host');
    }

    public function test_a_connected_domain_can_become_the_main_address_and_be_removed(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $domain = $this->connect($a, 'learn.example.com');

        $this->actingAs($owner)->post($this->host($a, "/manage/domains/{$domain->id}/primary"))->assertSessionHasNoErrors();

        // Links the academy builds for itself now use its own domain.
        $this->assertSame('http://learn.example.com/x', $this->inTenant($a, fn () => $this->freshTenant($a)->url('/x')));
        $this->assertSame(['learn.example.com'], $this->inTenant($a, fn () => TenantDomain::query()->where('is_primary', true)->pluck('host')->all()));

        $this->actingAs($owner)->delete($this->host($a, "/manage/domains/{$domain->id}"))->assertSessionHasNoErrors();

        $this->assertSame(['alpha.m3een.test'], $this->inTenant($a, fn () => TenantDomain::query()->where('is_primary', true)->pluck('host')->all()));
        $this->get('http://learn.example.com/')->assertNotFound();
    }

    public function test_a_pending_domain_cannot_be_the_main_address_and_the_m3een_address_cannot_be_removed(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $pending = $this->addDomain($a, 'learn.example.com');
        $sub = $this->domain($a, 'alpha.m3een.test');

        $this->actingAs($owner)->post($this->host($a, "/manage/domains/{$pending->id}/primary"))->assertSessionHasErrors('host');
        $this->actingAs($owner)->delete($this->host($a, "/manage/domains/{$sub->id}"))->assertSessionHasErrors('host');
    }

    public function test_an_academy_cannot_touch_another_academys_domain(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $bDomain = $this->addDomain($b, 'bravo.example.com');

        $this->actingAs($this->ownerOf($a))->post($this->host($a, "/manage/domains/{$bDomain->id}/check"))->assertNotFound();
        $this->actingAs($this->ownerOf($a))->delete($this->host($a, "/manage/domains/{$bDomain->id}"))->assertNotFound();

        $this->assertNotNull($this->domain($b, 'bravo.example.com'));
    }

    public function test_staff_without_the_domain_permission_cannot_manage_domains(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $admin = $this->member($a, 'academy_admin');

        $this->actingAs($teacher)->get($this->host($a, '/manage/domains'))->assertForbidden();
        $this->actingAs($teacher)->post($this->host($a, '/manage/domains'), ['host' => 'x.example.com'])->assertForbidden();

        // An academy admin may look but not change.
        $this->actingAs($admin)->get($this->host($a, '/manage/domains'))->assertOk();
        $this->actingAs($admin)->post($this->host($a, '/manage/domains'), ['host' => 'x.example.com'])->assertForbidden();
    }

    public function test_the_scheduler_checks_pending_domains_inside_each_academys_scope(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $da = $this->addDomain($a, 'a.example.com');
        $db = $this->addDomain($b, 'b.example.com');

        foreach ([[$da, 'a.example.com'], [$db, 'b.example.com']] as [$d, $host]) {
            $this->dns->set('CNAME', $host, 'customers.m3een.test');
            $this->dns->set('TXT', "_m3een-verify.{$host}", (string) $d->verification_token);
        }

        $this->artisan('m3een:domains-check')->expectsOutputToContain('2 custom domain(s) queued')->assertSuccessful();

        $this->assertNotNull($this->domain($a, 'a.example.com')->verified_at);
        $this->assertNotNull($this->domain($b, 'b.example.com')->verified_at);
    }

    public function test_cloudflare_for_saas_issues_the_certificate_before_the_domain_goes_live(): void
    {
        config([
            'm3een.domains.ssl_provider' => 'cloudflare',
            'm3een.domains.cloudflare.zone_id' => 'zone123',
            'm3een.domains.cloudflare.api_token' => 'cf-token',
            'm3een.domains.cloudflare.base_url' => 'https://api.cloudflare.test/client/v4',
        ]);
        $this->assertInstanceOf(CloudflareSslProvider::class, app(SslProvider::class));

        $sslStatus = 'pending_validation';
        Http::fake(function (Request $request) use (&$sslStatus) {
            if ($request->method() === 'GET' && str_contains($request->url(), 'hostname=')) {
                return Http::response(['success' => true, 'result' => []]);
            }

            return Http::response(['success' => true, 'result' => [
                'id' => 'cf-host-1',
                'status' => $sslStatus === 'active' ? 'active' : 'pending',
                'ssl' => ['status' => $sslStatus],
            ]]);
        });

        $a = $this->academy('alpha');
        $domain = $this->addDomain($a, 'learn.example.com');
        $this->dns->set('CNAME', 'learn.example.com', 'customers.m3een.test');
        $this->dns->set('TXT', '_m3een-verify.learn.example.com', (string) $domain->verification_token);

        $this->check($a, $domain);
        $domain = $this->domain($a, 'learn.example.com');
        $this->assertSame('active', $domain->dns_status);
        $this->assertSame('pending', $domain->cert_status);
        $this->assertSame('cf-host-1', $domain->provider_ref);
        $this->assertNull($domain->verified_at, 'No traffic before the certificate is active.');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'https://api.cloudflare.test/client/v4/zones/zone123/custom_hostnames'
            && $r['hostname'] === 'learn.example.com'
            && $r['ssl'] === ['method' => 'http', 'type' => 'dv']
            && $r->hasHeader('Authorization', 'Bearer cf-token'));

        $sslStatus = 'active';
        $this->check($a, $domain);
        $domain = $this->domain($a, 'learn.example.com');
        $this->assertSame('active', $domain->cert_status);
        $this->assertNotNull($domain->verified_at);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_ends_with($r->url(), '/custom_hostnames/cf-host-1'));
    }

    public function test_a_blocked_cloudflare_hostname_is_reported_as_failed(): void
    {
        config(['m3een.domains.cloudflare.base_url' => 'https://api.cloudflare.test/client/v4']);
        Http::fake(fn () => Http::response(['success' => true, 'result' => [
            'id' => 'cf-host-2', 'status' => 'blocked', 'ssl' => ['status' => 'pending_validation'],
        ]]));

        $status = (new CloudflareSslProvider)->status('x.example.com', 'cf-host-2');

        $this->assertSame('failed', $status->status);
        $this->assertStringContainsString('blocked', (string) $status->error);
    }

    private function addDomain(Tenant $tenant, string $host): TenantDomain
    {
        return $this->inTenant($tenant, fn () => app(CustomDomainService::class)->add($host));
    }

    private function check(Tenant $tenant, TenantDomain $domain): void
    {
        $this->inTenant($tenant, fn () => app(CustomDomainService::class)->check(TenantDomain::query()->findOrFail($domain->id)));
    }

    private function connect(Tenant $tenant, string $host): TenantDomain
    {
        $domain = $this->addDomain($tenant, $host);
        $this->dns->set('CNAME', $host, 'customers.m3een.test');
        $this->dns->set('TXT', "_m3een-verify.{$host}", (string) $domain->verification_token);
        $this->check($tenant, $domain);

        return $this->domain($tenant, $host);
    }

    private function domain(Tenant $tenant, string $host): TenantDomain
    {
        return $this->inTenant($tenant, fn () => TenantDomain::query()->where('host', $host)->firstOrFail());
    }

    private function freshTenant(Tenant $tenant): Tenant
    {
        return Tenant::query()->findOrFail($tenant->id);
    }
}
