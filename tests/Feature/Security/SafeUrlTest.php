<?php

namespace Tests\Feature\Security;

use App\Modules\Integrations\Jobs\DeliverWebhook;
use App\Modules\Integrations\Services\SafeUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Phase 9 review of phase 8 webhooks: SSRF through disguised internal addresses. */
class SafeUrlTest extends TestCase
{
    protected function tearDown(): void
    {
        SafeUrl::$resolver = null;
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function internal(): array
    {
        return array_map(fn ($ip) => [$ip], [
            'loopback' => '127.0.0.1',
            'metadata' => '169.254.169.254',
            'private' => '10.1.2.3',
            'mapped loopback' => '::ffff:127.0.0.1',
            'mapped private' => '::ffff:10.0.0.1',
            'mapped metadata' => '::ffff:169.254.169.254',
            'compatible' => '::127.0.0.1',
            'nat64' => '64:ff9b::a00:1',
            '6to4 loopback' => '2002:7f00:1::1',
            'carrier nat' => '100.64.1.1',
            'ietf' => '192.0.0.1',
            'benchmark' => '198.18.0.1',
            'multicast' => '224.0.0.1',
            'reserved' => '240.0.0.1',
            'broadcast' => '255.255.255.255',
            'this network' => '0.0.0.0',
            'v6 loopback' => '::1',
            'v6 unique local' => 'fd00::1',
            'v6 link local' => 'fe80::1',
            'v6 multicast' => 'ff02::1',
            'v6 documentation' => '2001:db8::1',
        ]);
    }

    #[DataProvider('internal')]
    public function test_internal_addresses_are_refused(string $ip): void
    {
        $this->assertFalse(SafeUrl::isPublic($ip));

        SafeUrl::$resolver = fn () => [$ip];
        $this->assertNotNull((new SafeUrl)->check('https://hooks.example.com/x'));
    }

    public function test_one_internal_answer_among_public_ones_is_refused(): void
    {
        SafeUrl::$resolver = fn () => ['93.184.216.34', '::ffff:127.0.0.1'];

        $this->assertNotNull((new SafeUrl)->check('https://hooks.example.com/x'));
    }

    public function test_public_addresses_pass_and_are_pinned(): void
    {
        foreach (['8.8.8.8', '2606:4700::1111', '::ffff:8.8.8.8'] as $ip) {
            $this->assertTrue(SafeUrl::isPublic($ip), $ip);
        }

        SafeUrl::$resolver = fn () => ['93.184.216.34'];
        $this->assertSame([null, '93.184.216.34'], (new SafeUrl)->inspect('https://hooks.example.com/x'));
        $this->assertSame('hooks.example.com:443:93.184.216.34', DeliverWebhook::pin('https://hooks.example.com/x', '93.184.216.34'));
        $this->assertSame('hooks.example.com:8443:[2606:4700::1111]', DeliverWebhook::pin('https://hooks.example.com:8443/x', '2606:4700::1111'));
    }
}
