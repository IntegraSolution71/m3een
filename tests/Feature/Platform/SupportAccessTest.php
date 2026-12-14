<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Support\Models\SupportAccessGrant;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Safe support access (phase 7): M3een staff read an academy's data only
 * while the academy's owner allows it, for a limited time, read-only, and
 * every page they open is written to the academy's own audit log.
 */
class SupportAccessTest extends TestCase
{
    use CreatesBilling, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');
    }

    public function test_staff_cannot_read_academy_data_without_a_grant(): void
    {
        $support = $this->staff('support');

        foreach (['members', 'courses', 'orders', 'gateways', 'audit'] as $section) {
            $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/'.$section))->assertForbidden();
        }
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/secrets'))->assertNotFound();
        // The super admin is no exception.
        $this->actingAs($this->staff('super_admin'))->get($this->admin('/tenants/'.$this->a->id.'/support-view/members'))->assertForbidden();
    }

    public function test_request_approve_view_and_revoke(): void
    {
        $support = $this->staff('support');
        $owner = $this->ownerOf($this->a);
        $admin = $this->member($this->a, 'academy_admin', User::factory()->withTwoFactor()->create());

        $this->actingAs($support)->post($this->admin('/tenants/'.$this->a->id.'/support-access'), ['reason' => 'Ticket about a failed payment', 'hours' => 4])
            ->assertSessionHasNoErrors();
        // Only one open request at a time.
        $this->actingAs($support)->post($this->admin('/tenants/'.$this->a->id.'/support-access'), ['reason' => 'Another reason here', 'hours' => 4])
            ->assertSessionHasErrors('reason');

        $grant = $this->inTenant($this->a, fn () => SupportAccessGrant::query()->sole());
        $this->assertSame(SupportAccessGrant::REQUESTED, $grant->status);
        $this->assertTrue($this->inTenant($this->a, fn () => Notification::query()->where('type', 'support_access_requested')->where('membership_id', $this->membershipOf($this->a, $owner)->id)->exists()));

        // Still no access before the owner answers.
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/members'))->assertForbidden();

        // An academy admin cannot answer; the owner can, for fewer hours.
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->post($this->host($this->a, '/manage/support-access/'.$grant->id.'/approve'))->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($this->host($this->a, '/manage/support-access/'.$grant->id.'/approve'), ['hours' => 2])->assertSessionHasNoErrors();

        $grant = $this->inTenant($this->a, fn () => $grant->fresh());
        $this->assertSame(SupportAccessGrant::ACTIVE, $grant->status);
        $this->assertSame(2, $grant->hours);

        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/members'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('admin/academies/support-view')->where('rows', fn ($rows) => collect($rows)->contains('email', $owner->email)));
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/gateways'))->assertOk();

        // The grant is for alpha only.
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->b->id.'/support-view/members'))->assertForbidden();

        // Each page opened is in the academy's own log, and on its page.
        $views = $this->inTenant($this->a, fn () => AuditLog::query()->where('action', 'support.viewed')->get());
        $this->assertCount(2, $views);
        $this->assertSame($support->id, $views->first()->actor_user_id);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get($this->host($this->a, '/manage/support-access'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('views', 2)->where('grants.0.status', 'active'));

        // The owner ends it; the very next page is refused.
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support-access/'.$grant->id.'/revoke'))->assertRedirect();
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/members'))->assertForbidden();
    }

    public function test_access_ends_by_itself(): void
    {
        $support = $this->staff('finance');
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($this->host($this->a, '/manage/support-access'), ['hours' => 1, 'reason' => 'Look at our orders'])->assertSessionHasNoErrors();
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/orders'))->assertOk();

        $this->travel(61)->minutes();
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/orders'))->assertForbidden();
        $this->assertSame('expired', $this->inTenant($this->a, fn () => SupportAccessGrant::query()->sole()->displayStatus()));
    }

    public function test_hours_are_capped_by_the_platform_setting(): void
    {
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($this->host($this->a, '/manage/support-access'), ['hours' => 100, 'reason' => 'Too long'])->assertSessionHasErrors('hours');
        $this->actingAs($this->staff('support'))->post($this->admin('/tenants/'.$this->a->id.'/support-access'), ['reason' => 'Ticket about a payment', 'hours' => 0])
            ->assertSessionHasErrors('hours');
    }

    public function test_declined_and_withdrawn_requests_give_no_access(): void
    {
        $support = $this->staff('support');
        $owner = $this->ownerOf($this->a);

        $this->actingAs($support)->post($this->admin('/tenants/'.$this->a->id.'/support-access'), ['reason' => 'Ticket about a failed payment', 'hours' => 4]);
        $grant = $this->inTenant($this->a, fn () => SupportAccessGrant::query()->sole());
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support-access/'.$grant->id.'/decline'))->assertRedirect();
        // A decided request cannot be approved later.
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($this->host($this->a, '/manage/support-access/'.$grant->id.'/approve'))->assertSessionHasErrors('grant');
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/support-view/members'))->assertForbidden();

        $this->actingAs($support)->post($this->admin('/tenants/'.$this->a->id.'/support-access'), ['reason' => 'Second try at this', 'hours' => 4])->assertSessionHasNoErrors();
        $second = $this->inTenant($this->a, fn () => SupportAccessGrant::query()->where('status', 'requested')->sole());
        // Another staff member cannot withdraw it.
        $this->actingAs($this->staff('finance'))->post($this->admin('/tenants/'.$this->a->id.'/support-access/'.$second->id.'/withdraw'))->assertNotFound();
        $this->actingAs($support)->post($this->admin('/tenants/'.$this->a->id.'/support-access/'.$second->id.'/withdraw'))->assertRedirect();
        $this->assertSame('withdrawn', $this->inTenant($this->a, fn () => $second->fresh()->status));
    }

    public function test_the_support_access_page_needs_the_owner_and_a_recent_password(): void
    {
        $teacher = $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create());

        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, '/manage/support-access'))->assertRedirect();
        $this->actingAs($teacher)->withSession(['auth.password_confirmed_at' => time()])
            ->get($this->host($this->a, '/manage/support-access'))->assertForbidden();
    }
}
