<?php

namespace Tests\Feature\Billing;

use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionEvent;
use App\Modules\Courses\Models\Course;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Project instructions §9 lifecycle: registration, trial, activation,
 * billing, renewal, failed payment, grace period, suspension,
 * cancellation, reactivation; and expiry never deletes data.
 */
class SubscriptionLifecycleTest extends TestCase
{
    use CreatesBilling, CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->startOfDay()->addHours(10));
    }

    public function test_a_new_academy_starts_a_14_day_free_trial(): void
    {
        $a = $this->academy('alpha');

        $s = $this->subscriptionOf($a);
        $this->assertSame(Subscription::TRIALING, $s->status);
        $this->assertSame('trial', $s->plan->code);
        $this->assertSame(14, (int) round(now()->diffInDays($s->trial_ends_at)));
        $this->assertContains($this->tenantStatus($a), Tenant::USABLE_STATUSES);
        $this->inTenant($a, fn () => $this->assertSame(['trial_started'], SubscriptionEvent::query()->pluck('type')->all()));

        $this->actingAs($this->ownerOf($a))->get($this->host($a, '/manage/billing'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/billing/index')
                ->where('subscription.status', 'trialing')
                ->where('subscription.plan.code', 'trial')
                ->has('plans', 4)
                ->where('plans.3.code', 'enterprise')
                ->where('plans.3.custom', true)
                ->where('usage.0.key', 'max_active_students'));
    }

    public function test_choosing_a_plan_issues_an_invoice_and_paying_it_activates_the_academy(): void
    {
        $a = $this->academy('alpha');

        $this->choosePlan($a, 'basic')->assertRedirect();
        $invoice = $this->latestInvoice($a);
        $this->assertSame([SaasInvoice::NEW_PERIOD, 'open', 69900, 'EGP'], [$invoice->purpose, $invoice->status, $invoice->total_minor, $invoice->currency]);
        $this->assertMatchesRegularExpression('/^M3-\d{4}-\d{6}$/', $invoice->number);
        // Still on the trial until it is paid.
        $this->assertSame(Subscription::TRIALING, $this->subscriptionOf($a)->status);

        $this->payByTransfer($a, $invoice);

        $s = $this->subscriptionOf($a);
        $this->assertSame([Subscription::ACTIVE, 'basic', 'month'], [$s->status, $s->plan->code, $s->interval]);
        $this->assertTrue($s->current_period_end->equalTo(now()->addMonthNoOverflow()));
        $this->assertSame('paid', $this->latestInvoice($a)->status);
        $this->inTenant($a, function () {
            $this->assertContains('activated', SubscriptionEvent::query()->pluck('type')->all());
            $this->assertSame(['billing_payment'], Notification::query()->pluck('type')->unique()->values()->all());
        });
    }

    public function test_yearly_billing_costs_ten_months_and_runs_a_year(): void
    {
        $a = $this->academy('alpha');
        $this->choosePlan($a, 'professional', 'year');
        $invoice = $this->latestInvoice($a);
        $this->assertSame(1799000, $invoice->total_minor);

        $this->payByTransfer($a, $invoice);
        $this->assertTrue($this->subscriptionOf($a)->current_period_end->equalTo(now()->addYear()));
    }

    public function test_a_trial_that_ends_unpaid_becomes_read_only_then_suspended_and_nothing_is_deleted(): void
    {
        $a = $this->academy('alpha');
        $this->course($a, ['slug' => 'algebra']);

        $this->travel(15)->days();
        $this->runBilling();

        $s = $this->subscriptionOf($a);
        $this->assertSame(Subscription::READ_ONLY, $s->status);
        $this->assertSame('read_only', $this->tenantStatus($a));

        // Read-only: pages open, changes refused, billing still works.
        $owner = $this->ownerOf($a);
        $this->actingAs($owner)->get($this->host($a, '/manage/courses'))->assertOk();
        $this->actingAs($owner)->post($this->host($a, '/manage/courses'), ['title' => 'New'])->assertStatus(423);
        $this->actingAs($owner)->get($this->host($a, '/manage/billing'))->assertOk();

        $this->travel(31)->days();
        $this->runBilling();
        $this->assertSame(Subscription::SUSPENDED, $this->subscriptionOf($a)->status);
        $this->assertSame('suspended', $this->tenantStatus($a));

        // Suspended: a notice page with a way to the plan page; data is kept.
        $this->actingAs($owner)->get($this->host($a, '/dashboard'))
            ->assertStatus(423)
            ->assertInertia(fn ($p) => $p->component('academy/unavailable')->where('canManageBilling', true));
        $this->actingAs($owner)->get($this->host($a, '/manage/billing'))->assertOk();
        $this->assertSame(1, $this->inTenant($a, fn () => Course::query()->count()));

        // Running again changes nothing more; there is no "deleted" state.
        $this->travel(365)->days();
        $this->runBilling();
        $this->assertSame(Subscription::SUSPENDED, $this->subscriptionOf($a)->status);
        $this->assertSame(1, $this->inTenant($a, fn () => Course::query()->count()));
    }

    public function test_a_suspended_academy_comes_back_when_a_plan_is_paid(): void
    {
        $a = $this->academy('alpha');
        $this->travel(15)->days();
        $this->runBilling();
        $this->travel(31)->days();
        $this->runBilling();
        $this->assertSame(Subscription::SUSPENDED, $this->subscriptionOf($a)->status);

        $this->choosePlan($a, 'basic')->assertRedirect();
        $this->payByTransfer($a, $this->latestInvoice($a));

        $s = $this->subscriptionOf($a);
        $this->assertSame(Subscription::ACTIVE, $s->status);
        $this->assertNull($s->suspended_at);
        $this->assertContains($this->tenantStatus($a), Tenant::USABLE_STATUSES);
        $this->inTenant($a, fn () => $this->assertContains('reactivated', SubscriptionEvent::query()->pluck('type')->all()));
    }

    public function test_renewal_is_invoiced_before_the_period_ends_and_paying_it_extends_the_period(): void
    {
        $a = $this->paidAcademy('alpha', 'basic');
        $end = $this->subscriptionOf($a)->current_period_end;

        $this->travelTo($end->subDays(8));
        $this->runBilling();
        $this->assertSame(1, $this->inTenant($a, fn () => SaasInvoice::query()->count()));

        $this->travelTo($end->subDays(6));
        $this->runBilling();
        $this->runBilling(); // twice: still one renewal invoice
        $renewal = $this->latestInvoice($a);
        $this->assertSame([SaasInvoice::RENEWAL, 'open', 69900], [$renewal->purpose, $renewal->status, $renewal->total_minor]);
        $this->assertTrue($renewal->period_start->equalTo($end));
        $this->assertSame(2, $this->inTenant($a, fn () => SaasInvoice::query()->count()));

        $this->payByTransfer($a, $renewal);
        $s = $this->subscriptionOf($a);
        $this->assertSame(Subscription::ACTIVE, $s->status);
        // Continues from the old end, not from the payment date.
        $this->assertTrue($s->current_period_start->equalTo($end));
        $this->assertTrue($s->current_period_end->equalTo($end->addMonthNoOverflow()));
    }

    public function test_an_unpaid_renewal_gives_a_grace_period_then_read_only_and_paying_late_restores_it(): void
    {
        $a = $this->paidAcademy('alpha', 'basic');
        $end = $this->subscriptionOf($a)->current_period_end;

        $this->travelTo($end->addHour());
        $this->runBilling();
        $s = $this->subscriptionOf($a);
        $this->assertSame(Subscription::PAST_DUE, $s->status);
        $this->assertTrue($s->grace_ends_at->equalTo($end->addDays(7)));
        // Grace: the academy keeps working.
        $this->assertContains($this->tenantStatus($a), Tenant::USABLE_STATUSES);
        $this->inTenant($a, fn () => $this->assertTrue(Notification::query()->where('type', 'billing_past_due')->exists()));

        $this->travelTo($end->addDays(8));
        $this->runBilling();
        $this->assertSame(Subscription::READ_ONLY, $this->subscriptionOf($a)->status);

        // The renewal invoice is still open and paying it reactivates.
        $renewal = $this->inTenant($a, fn () => SaasInvoice::query()->where('purpose', SaasInvoice::RENEWAL)->sole());
        $this->payByTransfer($a, $renewal);
        $s = $this->subscriptionOf($a);
        $this->assertSame(Subscription::ACTIVE, $s->status);
        $this->assertTrue($s->current_period_end->equalTo(now()->addMonthNoOverflow()));
    }

    public function test_cancelling_keeps_the_paid_period_then_closes_without_deleting(): void
    {
        $a = $this->paidAcademy('alpha', 'basic');
        $this->course($a, ['slug' => 'algebra']);
        $owner = $this->ownerOf($a);
        $end = $this->subscriptionOf($a)->current_period_end;

        // Cancelling asks for the password again.
        $this->actingAs($owner)->post($this->host($a, '/manage/billing/cancel'))->assertRedirect();
        $this->assertFalse($this->subscriptionOf($a)->cancel_at_period_end);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->unix()])
            ->post($this->host($a, '/manage/billing/cancel'), ['reason' => 'Summer break'])->assertRedirect();
        $s = $this->subscriptionOf($a);
        $this->assertSame([Subscription::ACTIVE, true], [$s->status, $s->cancel_at_period_end]);

        // No renewal invoice while it is set to end.
        $this->travelTo($end->subDays(3));
        $this->runBilling();
        $this->assertSame(1, $this->inTenant($a, fn () => SaasInvoice::query()->count()));

        // Resume and cancel again.
        $this->actingAs($owner)->post($this->host($a, '/manage/billing/resume'))->assertRedirect();
        $this->assertFalse($this->subscriptionOf($a)->cancel_at_period_end);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->unix()])
            ->post($this->host($a, '/manage/billing/cancel'))->assertRedirect();

        $this->travelTo($end->addMinute());
        $this->runBilling();
        $this->assertSame(Subscription::CANCELLED, $this->subscriptionOf($a)->status);
        $this->assertSame('cancelled', $this->tenantStatus($a));
        $this->assertSame(1, $this->inTenant($a, fn () => Course::query()->count()));
        $this->inTenant($a, fn () => $this->assertSame(0, SaasInvoice::query()->where('status', 'open')->count()));
    }

    public function test_only_the_owner_changes_the_plan_and_accountants_can_only_look(): void
    {
        $a = $this->academy('alpha');
        $accountant = $this->member($a, 'accountant');
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($accountant)->get($this->host($a, '/manage/billing'))
            ->assertOk()->assertInertia(fn ($p) => $p->where('canManage', false));
        $this->actingAs($accountant)->post($this->host($a, '/manage/billing/plan'), ['plan_id' => $this->planId('basic'), 'interval' => 'month'])->assertForbidden();
        $this->actingAs($teacher)->get($this->host($a, '/manage/billing'))->assertForbidden();
        $this->assertSame(0, $this->inTenant($a, fn () => SaasInvoice::query()->count()));
    }

    public function test_a_hidden_or_trial_plan_cannot_be_chosen(): void
    {
        $a = $this->academy('alpha');

        $this->choosePlan($a, 'trial')->assertSessionHasErrors('billing');
        $this->choosePlan($a, 'enterprise')->assertSessionHasErrors('billing');
        $this->assertSame(0, $this->inTenant($a, fn () => SaasInvoice::query()->count()));
    }

    private function paidAcademy(string $slug, string $plan): Tenant
    {
        $a = $this->academy($slug);
        $this->choosePlan($a, $plan);
        $this->payByTransfer($a, $this->latestInvoice($a));

        return $a;
    }
}
