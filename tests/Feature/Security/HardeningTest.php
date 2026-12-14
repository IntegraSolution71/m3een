<?php

namespace Tests\Feature\Security;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Database\QueryException;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 9 hardening found by the security review (docs/security-test-report.md).
 */
class HardeningTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    /** SEC-02: a missing or foreign record is a plain 404 that names no model class. */
    public function test_api_404s_do_not_name_the_model_or_echo_the_id(): void
    {
        config(['app.debug' => false]); // as in production
        $a = $this->academy('alpha');
        $token = $this->apiToken($a, $this->ownerOf($a));
        $id = '01900000-0000-7000-8000-000000000000';

        $response = $this->withToken($token)->getJson($this->host($a, "/api/v1/courses/{$id}"));

        $response->assertNotFound()->assertJsonPath('message', 'Not found.');
        $this->assertStringNotContainsString('App\\\\Modules', $response->getContent());
        $this->assertStringNotContainsString('No query results', $response->getContent());
    }

    /** SEC-03: browser security headers on every page. */
    public function test_pages_carry_security_headers(): void
    {
        $a = $this->academy('alpha');

        foreach ([$this->host($a), $this->central('/login'), $this->admin('/login')] as $url) {
            $response = $this->get($url);
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'), $url);
        }
    }

    public function test_hsts_covers_subdomains_only_on_m3eens_own_domain(): void
    {
        $a = $this->academy('alpha');
        $this->inTenant($a, fn () => TenantDomain::query()->create(['host' => 'learn.example.com', 'kind' => TenantDomain::KIND_CUSTOM, 'verified_at' => now()]));
        $this->app['env'] = 'production';

        $own = $this->get('https://alpha.'.config('m3een.root_domain').'/');
        $custom = $this->get('https://learn.example.com/');
        $plain = $this->get($this->host($a));

        $own->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $custom->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $plain->assertHeaderMissing('Strict-Transport-Security');
    }

    /** SEC-04: forwarded headers count only from the configured proxy. */
    public function test_forwarded_addresses_are_believed_only_from_the_trusted_proxy(): void
    {
        config(['trustedproxy.proxies' => '172.16.0.0/12']);

        $ip = function (string $remote): string {
            $request = Request::create('http://alpha.m3een.test/', 'GET', server: [
                'REMOTE_ADDR' => $remote,
                'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ]);
            $seen = null;
            (new TrustProxies)->handle($request, function (Request $r) use (&$seen) {
                $seen = $r->ip().($r->isSecure() ? ' https' : ' http');

                return response('');
            });

            return (string) $seen;
        };

        $this->assertSame('203.0.113.9 https', $ip('172.18.0.5'));
        $this->assertSame('198.51.100.7 http', $ip('198.51.100.7'));
    }

    /** SEC-05: no generic file route; files are streamed only by checked controllers. */
    public function test_there_is_no_generic_storage_route(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->assertNotContains('storage/{path}', collect(Route::getRoutes())->map->uri()->all());
    }

    /** SEC-06: the database refuses file keys that climb out of the academy's folder. */
    public function test_file_keys_cannot_climb_into_another_academys_folder(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        foreach (["tenants/{$a->id}/../{$b->id}/logo/x.png", "tenants/{$a->id}//x.png", "tenants/{$a->id}/a\\..\\x.png"] as $key) {
            try {
                $this->inTenant($a, fn () => StoredFile::query()->create(['disk' => 'local', 'storage_key' => $key, 'purpose' => 'logo', 'mime' => 'image/png', 'size_bytes' => 1]));
                $this->fail("The key {$key} was accepted.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('files_storage_key', $e->getMessage());
            }
        }

        $this->inTenant($a, fn () => StoredFile::query()->create(['disk' => 'local', 'storage_key' => "tenants/{$a->id}/logo/ok.png", 'purpose' => 'logo', 'mime' => 'image/png', 'size_bytes' => 1]));
        $this->assertSame(1, $this->inTenant($a, fn () => StoredFile::query()->count()));
    }
}
