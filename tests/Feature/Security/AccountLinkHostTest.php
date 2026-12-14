<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 9 finding SEC-01. M3een has one login for every academy, so a
 * password reset link is a key to the person's whole account, in every
 * academy. A custom domain's DNS belongs to the academy owner, who can
 * point it at their own server after it is verified. Reset links must
 * therefore never be built on a custom domain: they use the academy's
 * <slug>.<root> address (M3een's own DNS); M3een's hosts keep their host.
 *
 * The mail is really built (array mailer), because the link is made when
 * the notification is rendered, during the request.
 */
class AccountLinkHostTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
    }

    public function test_a_reset_link_asked_for_on_a_custom_domain_points_at_the_academys_m3een_address(): void
    {
        $this->customDomain($this->academy('alpha'), 'learn.example.com');
        $victim = User::factory()->create();

        $this->post('http://learn.example.com/forgot-password', ['email' => $victim->email])->assertRedirect();

        $this->assertSame('alpha.'.config('m3een.root_domain'), parse_url($this->resetLink($victim), PHP_URL_HOST));
    }

    public function test_reset_links_on_m3een_hosts_stay_on_that_host(): void
    {
        $academy = $this->academy('alpha');
        $first = User::factory()->create();
        $second = User::factory()->create();
        $root = config('m3een.root_domain');

        $this->post($this->host($academy, '/forgot-password'), ['email' => $first->email])->assertRedirect();
        $this->post($this->central('/forgot-password'), ['email' => $second->email])->assertRedirect();

        $this->assertSame("alpha.{$root}", parse_url($this->resetLink($first), PHP_URL_HOST));
        $this->assertSame("app.{$root}", parse_url($this->resetLink($second), PHP_URL_HOST));
    }

    public function test_the_moved_reset_link_still_resets_the_password(): void
    {
        $this->customDomain($this->academy('alpha'), 'learn.example.com');
        $user = User::factory()->create();
        $this->post('http://learn.example.com/forgot-password', ['email' => $user->email]);
        $link = $this->resetLink($user);

        $this->get($link)->assertOk();

        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $token = basename((string) parse_url($link, PHP_URL_PATH));
        $this->post('http://'.parse_url($link, PHP_URL_HOST).'/reset-password', [
            'token' => $token,
            'email' => $query['email'],
            'password' => 'a-new-Password-1!',
            'password_confirmation' => 'a-new-Password-1!',
        ])->assertSessionHasNoErrors();
    }

    private function customDomain(Tenant $academy, string $host): void
    {
        $this->inTenant($academy, fn () => TenantDomain::query()->create([
            'host' => $host,
            'kind' => TenantDomain::KIND_CUSTOM,
            'verified_at' => now(),
        ]));
    }

    private function resetLink(User $user): string
    {
        $messages = collect(Mail::mailer('array')->getSymfonyTransport()->messages())
            ->filter(fn ($m) => collect($m->getOriginalMessage()->getTo())->contains(fn ($a) => $a->getAddress() === $user->email));
        $this->assertCount(1, $messages, 'Expected one reset e-mail for the user.');

        preg_match('#https?://[^\s"<>]+/reset-password/[^\s"<>]+#', (string) $messages->first()->getOriginalMessage()->getHtmlBody(), $m);
        $this->assertNotEmpty($m, 'No reset link in the e-mail.');

        return html_entity_decode($m[0]);
    }
}
