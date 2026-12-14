<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Platform\Services\PlatformDirectory;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Tenancy\Jobs\CheckCustomDomain;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDomain;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * admin.m3een.io (phase 7): the academy directory, creating and suspending
 * academies, monitoring pages and platform settings, each behind its staff
 * permission. Academy owners are never staff.
 */
class SuperAdminConsoleTest extends TestCase
{
    use CreatesBilling, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo', Tenant::TYPE_INDIVIDUAL);
    }

    public function test_each_page_follows_the_staff_role(): void
    {
        $super = $this->staff('super_admin');
        $finance = $this->staff('finance');
        $support = $this->staff('support');
        $owner = $this->ownerOf($this->a);

        $pages = [
            // path => [super_admin, finance, support]
            '/dashboard' => [200, 200, 200],
            '/tenants' => [200, 200, 200],
            '/tenants/'.$this->a->id => [200, 200, 200],
            '/domains' => [200, 200, 200],
            '/usage' => [200, 200, 200],
            '/payments' => [200, 200, 200],
            '/tickets' => [200, 403, 200],
            '/audit' => [200, 403, 200],
            '/security' => [200, 403, 200],
            '/settings/platform' => [200, 403, 403],
        ];

        foreach ($pages as $path => [$s, $f, $p]) {
            $this->actingAs($super)->get($this->admin($path))->assertStatus($s);
            $this->actingAs($finance)->get($this->admin($path))->assertStatus($f);
            $this->actingAs($support)->get($this->admin($path))->assertStatus($p);
            $this->actingAs($owner)->get($this->admin($path))->assertForbidden();
        }
    }

    public function test_the_directory_lists_every_academy_with_counts_and_owner(): void
    {
        $this->member($this->a, 'student');
        $this->member($this->a, 'teacher');

        $this->actingAs($this->staff('support'))->get($this->admin('/tenants'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('admin/academies/index')
                ->has('academies', 2)
                ->where('canCreate', false)
                ->where('academies', fn ($rows) => collect($rows)->firstWhere('slug', 'alpha')['students'] === 1
                    && collect($rows)->firstWhere('slug', 'alpha')['owner']['email'] === $this->ownerOf($this->a)->email
                    && collect($rows)->firstWhere('slug', 'bravo')['type'] === Tenant::TYPE_INDIVIDUAL));

        $this->actingAs($this->staff('super_admin'))->get($this->admin('/tenants/'.$this->a->id))->assertOk()
            ->assertInertia(fn ($p) => $p->component('admin/academies/show')
                ->where('academy.slug', 'alpha')
                ->where('subscription.plan', 'trial')
                ->where('can.manage', true)
                ->has('usage'));

        $this->actingAs($this->staff('super_admin'))->get($this->admin('/tenants/'.fake()->uuid()))->assertNotFound();
    }

    public function test_the_super_admin_creates_an_academy_for_an_existing_customer(): void
    {
        $customer = User::factory()->create(['email' => 'customer@example.com']);
        $payload = ['owner_email' => 'CUSTOMER@example.com', 'name' => 'Charlie Academy', 'slug' => 'charlie', 'type' => 'institution', 'default_locale' => 'ar'];

        $this->actingAs($this->staff('support'))->post($this->admin('/tenants'), $payload)->assertForbidden();
        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants'), [...$payload, 'owner_email' => 'nobody@example.com'])
            ->assertSessionHasErrors('owner_email');
        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants'), [...$payload, 'slug' => 'alpha'])
            ->assertSessionHasErrors('slug');

        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants'), $payload)->assertRedirect();

        $tenant = $this->allMembershipsOf($customer)->firstWhere('tenant.slug', 'charlie')->tenant;
        $this->assertSame('ar', $tenant->default_locale);
        $this->assertSame(['owner'], $this->rolesIn($tenant, $customer));
        $this->assertSame(1, $this->platformEvents('platform.academy_created'));
    }

    public function test_suspending_locks_the_academy_and_reactivating_unlocks_it(): void
    {
        $student = $this->member($this->a, 'student');

        $this->actingAs($this->staff('support'))->post($this->admin('/tenants/'.$this->a->id.'/status'), ['suspended' => true, 'reason' => 'Abuse report'])->assertForbidden();
        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants/'.$this->a->id.'/status'), ['suspended' => true])->assertSessionHasErrors('reason');
        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants/'.$this->a->id.'/status'), ['suspended' => true, 'reason' => 'Abuse report'])->assertRedirect();

        $this->assertTrue($this->subscriptionOf($this->a)->isLocked());
        $this->assertSame('suspended', $this->tenantStatus($this->a));
        $this->assertSame('trial', $this->tenantStatus($this->b), 'Only the chosen academy is touched.');

        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants/'.$this->a->id.'/status'), ['suspended' => false])->assertRedirect();
        $this->assertFalse($this->subscriptionOf($this->a)->isLocked());
        $this->assertNotSame('suspended', $this->tenantStatus($this->a));
        $this->assertSame(Subscription::TRIALING, $this->subscriptionOf($this->a)->status);
        $this->assertNotNull($student);
    }

    public function test_domains_page_lists_custom_domains_and_staff_can_check_one_again(): void
    {
        Queue::fake();
        $domain = $this->inTenant($this->a, fn () => TenantDomain::query()->create([
            'host' => 'learn.alpha.test', 'kind' => 'custom', 'is_primary' => false, 'dns_status' => 'pending', 'cert_status' => 'pending',
        ]));

        $this->actingAs($this->staff('finance'))->get($this->admin('/domains'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('canManage', false)->where('domains', fn ($d) => collect($d)->contains('host', 'learn.alpha.test')));

        $path = '/tenants/'.$this->a->id.'/domains/'.$domain->id.'/check';
        $this->actingAs($this->staff('finance'))->post($this->admin($path))->assertForbidden();
        $this->actingAs($this->staff('support'))->post($this->admin($path))->assertRedirect();
        Queue::assertPushed(CheckCustomDomain::class);

        // The domain belongs to alpha: asked for under bravo, it is not found.
        $this->actingAs($this->staff('support'))->post($this->admin('/tenants/'.$this->b->id.'/domains/'.$domain->id.'/check'))->assertNotFound();
    }

    public function test_usage_and_payments_pages_read_every_academy(): void
    {
        $this->actingAs($this->staff('support'))->get($this->admin('/usage'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('academies', 2)->where('academies.0.usage', fn ($u) => collect($u)->contains('key', 'max_active_students')));

        $this->gatewayAccount($this->a);
        $this->actingAs($this->staff('finance'))->get($this->admin('/payments'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('gateways', fn ($g) => collect($g)->contains('slug', 'alpha') && ! collect($g)->contains('slug', 'bravo')))
            ->assertDontSee('sk_', false);
    }

    public function test_settings_close_signups_and_show_a_banner(): void
    {
        $super = $this->staff('super_admin');
        $this->actingAs($super)->put($this->admin('/settings/platform'), [
            'signups_open' => true,
            'signup_types' => ['individual'],
            'support_email' => 'help@m3een.io',
            'banner' => ['en' => 'Maintenance tonight', 'ar' => 'صيانة الليلة'],
            'support_access_max_hours' => 24,
        ])->assertSessionHasNoErrors();

        $settings = app(PlatformSettings::class);
        app()->forgetScopedInstances();
        $this->assertSame(['individual'], app(PlatformSettings::class)->get('signup_types'));
        $this->assertNotNull($settings);

        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user)->post($this->central('/academies'), ['name' => 'Delta', 'slug' => 'delta', 'type' => 'institution'])
            ->assertSessionHasErrors();
        $this->assertCount(0, $this->allMembershipsOf($user));

        $this->actingAs($user)->get($this->central('/dashboard'))->assertInertia(fn ($p) => $p->where('platformBanner', 'صيانة الليلة'));

        $this->actingAs($super)->put($this->admin('/settings/platform'), [
            'signups_open' => false,
            'support_email' => 'help@m3een.io',
            'support_access_max_hours' => 24,
        ])->assertSessionHasNoErrors();
        app()->forgetScopedInstances();
        $this->actingAs($user)->post($this->central('/academies'), ['name' => 'Echo', 'slug' => 'echo', 'type' => 'individual'])
            ->assertSessionHasErrors();
        $this->assertCount(0, $this->allMembershipsOf($user));

        $this->assertSame(2, $this->platformEvents('platform.settings_updated'));
    }

    public function test_the_audit_page_shows_platform_events_only(): void
    {
        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants/'.$this->a->id.'/status'), ['suspended' => true, 'reason' => 'Test']);
        $this->inTenant($this->a, fn () => app(AuditLogger::class)->record('academy.secret_event', 'tenants', $this->a->id));

        $this->actingAs($this->staff('support'))->get($this->admin('/audit'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('events', fn ($e) => ! collect($e)->contains('action', 'academy.secret_event')));
        $this->actingAs($this->staff('support'))->get($this->admin('/security'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('staff')->has('failures')->has('grants'));
    }

    private function platformEvents(string $action): int
    {
        return count(app(PlatformDirectory::class)->auditEvents(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay(), $action, 100));
    }
}
