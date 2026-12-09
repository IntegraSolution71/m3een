<?php

namespace Tests\Feature\Billing;

use App\Modules\Billing\Models\Addon;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\SubscriptionAddon;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Upgrade, downgrade and add-ons: a change that costs more starts when it
 * is paid with a credit for the unused period; one that costs less waits
 * for the end of the paid period.
 */
class PlanChangeTest extends TestCase
{
    use CreatesBilling, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->startOfDay()->addHours(10));
        $this->a = $this->academy('alpha');
        $this->choosePlan($this->a, 'basic');
        $this->payByTransfer($this->a, $this->latestInvoice($this->a));
    }

    public function test_an_upgrade_mid_period_is_invoiced_with_a_credit_and_starts_when_paid(): void
    {
        $start = $this->subscriptionOf($this->a)->current_period_start;
        $end = $this->subscriptionOf($this->a)->current_period_end;
        $this->travelTo($start->addSeconds((int) (($end->getTimestamp() - $start->getTimestamp()) / 2)));

        $this->choosePlan($this->a, 'professional')->assertRedirect();
        $invoice = $this->latestInvoice($this->a);

        $this->assertSame(SaasInvoice::NEW_PERIOD, $invoice->purpose);
        $this->assertSame(179900, $invoice->subtotal_minor);
        // Half of the 699 EGP basic month is left: about 349.50 EGP of credit.
        $this->assertEqualsWithDelta(34950, $invoice->credit_minor, 2);
        $this->assertSame($invoice->subtotal_minor - $invoice->credit_minor, $invoice->total_minor);
        // Not upgraded before payment.
        $this->assertSame('basic', $this->subscriptionOf($this->a)->plan->code);

        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, '/manage/billing/invoices/'.$invoice->id))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/billing/invoice')
                ->where('invoice.credit', $invoice->credit_minor)
                ->where('invoice.total', $invoice->total_minor)
                ->where('canPay', true));

        $this->payByTransfer($this->a, $invoice);
        $s = $this->subscriptionOf($this->a);
        $this->assertSame('professional', $s->plan->code);
        $this->assertTrue($s->current_period_start->equalTo(now()));
        $this->assertTrue($s->current_period_end->equalTo(now()->addMonth()));
        $this->assertSame(1, $this->inTenant($this->a, fn () => app(Entitlements::class)->limit('custom_domains')));
    }

    public function test_a_downgrade_waits_for_the_end_of_the_paid_period(): void
    {
        $this->choosePlan($this->a, 'professional');
        $this->payByTransfer($this->a, $this->latestInvoice($this->a));
        $end = $this->subscriptionOf($this->a)->current_period_end;

        $this->choosePlan($this->a, 'basic')->assertRedirect()->assertSessionHasNoErrors();
        $s = $this->subscriptionOf($this->a);
        $this->assertSame(['professional', 'basic'], [$s->plan->code, $s->scheduledPlan->code]);

        // The renewal is for the cheaper plan, from the old end.
        $this->travelTo($end->subDays(5));
        $this->runBilling();
        $renewal = $this->latestInvoice($this->a);
        $this->assertSame([SaasInvoice::RENEWAL, 69900], [$renewal->purpose, $renewal->total_minor]);
        $this->assertSame('professional', $this->subscriptionOf($this->a)->plan->code);

        $this->payByTransfer($this->a, $renewal);
        $s = $this->subscriptionOf($this->a);
        $this->assertSame('basic', $s->plan->code);
        $this->assertNull($s->scheduled_plan_id);
        $this->assertTrue($s->current_period_start->equalTo($end));
    }

    public function test_choosing_the_current_plan_again_withdraws_a_scheduled_downgrade(): void
    {
        $this->choosePlan($this->a, 'professional');
        $this->payByTransfer($this->a, $this->latestInvoice($this->a));
        $this->choosePlan($this->a, 'basic');
        $this->assertNotNull($this->subscriptionOf($this->a)->scheduled_plan_id);

        $this->choosePlan($this->a, 'professional');
        $this->assertNull($this->subscriptionOf($this->a)->scheduled_plan_id);
    }

    public function test_monthly_to_yearly_is_an_upgrade_and_yearly_to_monthly_waits(): void
    {
        $this->choosePlan($this->a, 'basic', 'year');
        $invoice = $this->latestInvoice($this->a);
        $this->assertSame(699000, $invoice->subtotal_minor);
        $this->assertGreaterThan(0, $invoice->credit_minor);
        $this->payByTransfer($this->a, $invoice);
        $this->assertSame('year', $this->subscriptionOf($this->a)->interval);

        $this->choosePlan($this->a, 'basic', 'month');
        $s = $this->subscriptionOf($this->a);
        $this->assertSame(['year', 'month'], [$s->interval, $s->scheduled_interval]);
    }

    public function test_adding_add_on_units_bills_the_rest_of_the_period_and_raises_the_limit(): void
    {
        $domain = Addon::query()->where('code', 'custom_domain')->sole();
        $this->assertSame(0, $this->inTenant($this->a, fn () => app(Entitlements::class)->limit('custom_domains')));

        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, '/manage/billing/addons/'.$domain->id), ['quantity' => 1])
            ->assertRedirect();
        $invoice = $this->latestInvoice($this->a);
        $this->assertSame(SaasInvoice::ADDON, $invoice->purpose);
        $this->assertEqualsWithDelta(15000, $invoice->total_minor, 1); // a full month left

        $this->payByTransfer($this->a, $invoice);
        $this->assertSame(1, $this->inTenant($this->a, fn () => app(Entitlements::class)->limit('custom_domains')));

        // The renewal carries the add-on.
        $end = $this->subscriptionOf($this->a)->current_period_end;
        $this->travelTo($end->subDays(3));
        $this->runBilling();
        $this->assertSame(69900 + 15000, $this->latestInvoice($this->a)->total_minor);
    }

    public function test_removing_add_on_units_takes_effect_at_renewal(): void
    {
        $domain = Addon::query()->where('code', 'custom_domain')->sole();
        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->post($this->host($this->a, '/manage/billing/addons/'.$domain->id), ['quantity' => 1]);
        $this->payByTransfer($this->a, $this->latestInvoice($this->a));

        $this->actingAs($owner)->post($this->host($this->a, '/manage/billing/addons/'.$domain->id), ['quantity' => 0])->assertRedirect();
        $row = $this->inTenant($this->a, fn () => SubscriptionAddon::query()->sole());
        $this->assertSame([1, 0], [$row->quantity, $row->scheduled_quantity]);
        $this->assertSame(1, $this->inTenant($this->a, fn () => app(Entitlements::class)->limit('custom_domains')));

        $end = $this->subscriptionOf($this->a)->current_period_end;
        $this->travelTo($end->subDays(3));
        $this->runBilling();
        $renewal = $this->latestInvoice($this->a);
        $this->assertSame(69900, $renewal->total_minor);
        $this->payByTransfer($this->a, $renewal);
        $this->assertSame(0, $this->inTenant($this->a, fn () => app(Entitlements::class)->limit('custom_domains')));
    }

    public function test_an_add_on_not_offered_on_the_plan_or_above_its_maximum_is_refused(): void
    {
        $owner = $this->ownerOf($this->a);
        $seat = Addon::query()->where('code', 'teacher_seat')->sole(); // professional and business only
        $domain = Addon::query()->where('code', 'custom_domain')->sole(); // max 1

        $this->actingAs($owner)->post($this->host($this->a, '/manage/billing/addons/'.$seat->id), ['quantity' => 1])->assertSessionHasErrors('billing');
        $this->actingAs($owner)->post($this->host($this->a, '/manage/billing/addons/'.$domain->id), ['quantity' => 2])->assertSessionHasErrors('billing');
        $this->assertSame(1, $this->inTenant($this->a, fn () => SaasInvoice::query()->count()));
    }

    public function test_add_ons_need_an_active_paid_plan(): void
    {
        $b = $this->academy('bravo');
        $storage = Addon::query()->where('code', 'storage_100gb')->sole();

        $this->actingAs($this->ownerOf($b))->post($this->host($b, '/manage/billing/addons/'.$storage->id), ['quantity' => 1])
            ->assertSessionHasErrors('billing');
    }
}
