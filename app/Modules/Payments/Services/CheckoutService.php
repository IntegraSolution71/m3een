<?php

namespace App\Modules\Payments\Services;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Billing\Services\UsageMeter;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\BundleEnrollment;
use App\Modules\Learning\Services\EnrollmentService;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\MarketingLink;
use App\Modules\Marketing\Services\Coupons;
use App\Modules\Payments\Gateways\CheckoutRequest;
use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts a purchase: checks the student may buy the course or bundle,
 * creates the order at today's price, and opens a hosted checkout on the
 * academy's own gateway account. The order stays pending until the
 * gateway confirms the payment (PaymentRecorder).
 *
 * A coupon (phase 8) lowers the price; one that makes it free enrolls the
 * student at once, with no order and no gateway. The tracking link that
 * brought the buyer, if any, is kept on the order.
 */
class CheckoutService
{
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly EnrollmentService $enrollments,
        private readonly TenantContext $context,
        private readonly Coupons $coupons,
    ) {}

    /**
     * Active, enabled gateway accounts that can charge this currency.
     *
     * @return Collection<int, GatewayAccount>
     */
    public function accountsFor(string $currency): Collection
    {
        return GatewayAccount::query()
            ->where('status', 'active')
            ->where('is_enabled', true)
            ->orderBy('created_at')
            ->get()
            ->filter(fn (GatewayAccount $a) => $this->gateways->has($a->provider)
                && in_array($currency, $this->gateways->get($a->provider)->currencies($a), true))
            ->values();
    }

    /**
     * @return Order|null null when a coupon made the item free and the
     *                    student is already enrolled
     */
    public function start(Membership $student, Course|Bundle $item, ?string $provider, string $locale, ?string $couponCode = null, ?string $linkId = null, ?Membership $payer = null): ?Order
    {
        $this->assertPurchasable($student, $item);
        if (! app(UsageMeter::class)->isActiveStudent($student->id)) {
            app(Entitlements::class)->ensureRoom('max_active_students');
        }

        $coupon = $couponCode !== null && $couponCode !== '' ? $this->coupons->find($couponCode) : null;
        if ($coupon !== null) {
            $discount = $this->coupons->discountFor($coupon, $student, $item);
            if ($discount >= $item->price_minor) {
                $this->enrollFree($coupon, $student, $item);

                return null;
            }
        }

        $account = $this->chooseAccount($item->currency, $provider);
        $link = $linkId !== null ? MarketingLink::query()->whereKey($linkId)->first() : null;

        // The same checkout is reused while it is open, so two clicks never
        // create two payable orders for the same thing.
        $open = $this->openOrder($student, $item, $account, $coupon, $payer);
        if ($open !== null) {
            return $open;
        }

        $order = DB::transaction(function () use ($student, $item, $account, $locale, $coupon, $link, $payer) {
            $discount = 0;
            if ($coupon !== null) {
                // Checked again with the coupon locked: the last use cannot
                // go to two buyers.
                $discount = $this->coupons->discountFor($this->coupons->lock($coupon), $student, $item);
            }

            $order = Order::query()->create([
                'number' => $this->newNumber(),
                'student_membership_id' => $student->id,
                'payer_membership_id' => $payer?->id,
                'branch_id' => $item instanceof Course ? $item->branch_id : null,
                'subtotal_minor' => $item->price_minor,
                'discount_minor' => $discount,
                'total_minor' => $item->price_minor - $discount,
                'currency' => $item->currency,
                'coupon_id' => $coupon?->id,
                'marketing_link_id' => $link?->id,
                'gateway_account_id' => $account->id,
                'provider' => $account->provider,
                'mode' => $account->mode,
                'expires_at' => now()->addHours((int) config('m3een.payments.order_ttl_hours', 48)),
                'locale' => $locale,
            ]);

            $order->items()->create([
                'item_type' => $item instanceof Course ? 'course' : 'bundle',
                'course_id' => $item instanceof Course ? $item->id : null,
                'bundle_id' => $item instanceof Bundle ? $item->id : null,
                'title' => $item->title,
                'unit_price_minor' => $item->price_minor,
                'quantity' => 1,
                'total_minor' => $item->price_minor,
            ]);

            return $order;
        });

        $user = $student->user()->firstOrFail();
        $tenant = $this->context->require();

        try {
            $session = $this->gateways->get($account->provider)->createCheckout($account, $order, new CheckoutRequest(
                customerName: (string) $user->name,
                customerEmail: (string) $user->email,
                customerPhone: null,
                description: $item->title,
                returnUrl: $tenant->url('/orders/'.$order->id.'/return'),
                cancelUrl: $tenant->url('/orders/'.$order->id),
                webhookUrl: $account->webhookUrl(),
                locale: $locale,
            ));
        } catch (GatewayException $e) {
            $order->forceFill(['status' => Order::FAILED, 'failure_reason' => mb_substr($e->getMessage(), 0, 300)])->save();

            throw ValidationException::withMessages(['payment' => __('The payment page could not be opened: :reason', ['reason' => $e->getMessage()])]);
        }

        $order->forceFill([
            'gateway_ref' => $session->gatewayRef,
            'gateway_order_ref' => $session->gatewayOrderRef,
            'checkout_url' => $session->redirectUrl,
        ])->save();

        return $order;
    }

    public function cancel(Order $order): void
    {
        if ($order->isPending()) {
            $order->forceFill(['status' => Order::CANCELLED])->save();
        }
    }

    private function assertPurchasable(Membership $student, Course|Bundle $item): void
    {
        abort_unless($student->isActive(), 403);

        if ($item instanceof Course) {
            if (! $item->isOpenToVisitors()) {
                throw ValidationException::withMessages(['payment' => __('This course is not open for enrollment.')]);
            }

            $enrollment = Enrollment::query()->where('course_id', $item->id)->where('student_membership_id', $student->id)->first();
            if ($enrollment?->grantsAccess()) {
                throw ValidationException::withMessages(['payment' => __('You are already enrolled in this course.')]);
            }

            $missing = $this->enrollments->missingPrerequisites($item, $student);
            if ($missing !== []) {
                throw ValidationException::withMessages(['payment' => __('Complete these courses first: :courses', ['courses' => implode('، ', $missing)])]);
            }
        } else {
            if ($item->status !== 'published' || ! $item->courses()->exists()) {
                throw ValidationException::withMessages(['payment' => __('This bundle is not open for enrollment.')]);
            }

            if ($item->renews) {
                // A membership is renewed by paying for the next period,
                // in the last days of the current one.
                $memberships = app(BundleEnrollment::class);
                $until = $memberships->paidUntil($item, $student);
                if ($until !== null && ! $memberships->canRenew($item, $student)) {
                    throw ValidationException::withMessages(['payment' => __('Your membership is already paid until :date.', ['date' => $until->toDateString()])]);
                }
            } else {
                $owned = Enrollment::query()
                    ->where('bundle_id', $item->id)
                    ->where('student_membership_id', $student->id)
                    ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])
                    ->exists();
                if ($owned) {
                    throw ValidationException::withMessages(['payment' => __('You already have this bundle.')]);
                }
            }
        }

        if ($item->isFree()) {
            throw ValidationException::withMessages(['payment' => __('This is free; enroll directly.')]);
        }

        if ($item->price_minor > 0 && ! preg_match('/^[A-Z]{3}$/', $item->currency)) {
            throw ValidationException::withMessages(['payment' => __('This price cannot be paid online.')]);
        }
    }

    private function chooseAccount(string $currency, ?string $provider): GatewayAccount
    {
        $accounts = $this->accountsFor($currency);

        if ($provider !== null) {
            $account = $accounts->firstWhere('provider', $provider);
        } else {
            $account = $accounts->count() === 1 ? $accounts->first() : null;
        }

        if ($account === null) {
            throw ValidationException::withMessages(['payment' => $accounts->isEmpty()
                ? __('This academy does not accept online payments in :currency yet. Please contact them.', ['currency' => $currency])
                : __('Please choose how to pay.')]);
        }

        return $account;
    }

    private function openOrder(Membership $student, Course|Bundle $item, GatewayAccount $account, ?Coupon $coupon, ?Membership $payer = null): ?Order
    {
        return Order::query()
            ->where('student_membership_id', $student->id)
            ->where('payer_membership_id', $payer?->id)
            ->where('status', Order::PENDING)
            ->where('gateway_account_id', $account->id)
            ->where('subtotal_minor', $item->price_minor)
            ->where('coupon_id', $coupon?->id)
            ->where('currency', $item->currency)
            ->where('expires_at', '>', now()->addMinutes(30))
            // Some hosted checkouts (Stripe) close within a day.
            ->where('created_at', '>', now()->subHours(20))
            ->whereNotNull('checkout_url')
            ->whereHas('items', fn ($q) => $item instanceof Course ? $q->where('course_id', $item->id) : $q->where('bundle_id', $item->id))
            ->latest()
            ->first();
    }

    /** A coupon that covers the whole price: enroll now, no order. */
    private function enrollFree(Coupon $coupon, Membership $student, Course|Bundle $item): void
    {
        DB::transaction(function () use ($coupon, $student, $item) {
            $discount = $this->coupons->discountFor($this->coupons->lock($coupon), $student, $item);
            if ($item instanceof Course) {
                $this->enrollments->enroll($item, $student, 'coupon');
            } else {
                app(BundleEnrollment::class)->enroll($item, $student, 'coupon');
            }
            $this->coupons->recordFree($coupon, $student, $discount, $item->currency);
        });
    }

    private function newNumber(): string
    {
        do {
            $number = 'M';
            for ($i = 0; $i < 9; $i++) {
                $number .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Order::query()->where('number', $number)->exists());

        return $number;
    }
}
