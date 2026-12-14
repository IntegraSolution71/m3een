<?php

namespace App\Modules\Marketing\Services;

use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\CouponRedemption;
use App\Modules\Payments\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checks and records coupons for the academy in scope.
 *
 * A coupon's uses are its redemptions (paid orders and free enrollments)
 * plus the open, unexpired orders that carry it, so an unpaid checkout
 * holds its place until it expires. Checking and creating the order happen
 * with the coupon row locked, so two buyers cannot take the last use.
 */
class Coupons
{
    /** The coupon for a code, or an error under "coupon". */
    public function find(string $code): Coupon
    {
        $coupon = Coupon::query()->where('code', Coupon::normalize($code))->first();

        if ($coupon === null) {
            throw ValidationException::withMessages(['coupon' => __('This coupon code is not valid.')]);
        }

        return $coupon;
    }

    /**
     * The discount this coupon gives this student on this item. Call inside
     * a transaction with the coupon locked (lock()) when an order follows.
     *
     * @throws ValidationException
     */
    public function discountFor(Coupon $coupon, Membership $student, Course|Bundle $item): int
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['coupon' => $message]);

        if (! $coupon->isCurrent()) {
            $fail(__('This coupon has expired or is not active.'));
        }

        $fits = match ($coupon->applies_to) {
            'course' => $item instanceof Course && $item->id === $coupon->course_id,
            'bundle' => $item instanceof Bundle && $item->id === $coupon->bundle_id,
            default => true,
        };
        if (! $fits) {
            $fail(__('This coupon is not for this item.'));
        }

        if ($coupon->kind === Coupon::FIXED && $coupon->currency !== $item->currency) {
            $fail(__('This coupon is in another currency.'));
        }

        if ($this->usedBy($coupon, $student)) {
            $fail(__('You have already used this coupon.'));
        }

        if ($coupon->max_uses !== null && $this->uses($coupon, $student) >= $coupon->max_uses) {
            $fail(__('This coupon has been fully used.'));
        }

        $discount = $coupon->discountOn((int) $item->price_minor);
        if ($discount <= 0) {
            $fail(__('This coupon gives no discount on this item.'));
        }

        return $discount;
    }

    public function lock(Coupon $coupon): Coupon
    {
        return Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();
    }

    /** Uses so far, not counting this student's own open checkout. */
    public function uses(Coupon $coupon, ?Membership $except = null): int
    {
        $redeemed = CouponRedemption::query()->where('coupon_id', $coupon->id)->count();
        $held = Order::query()
            ->where('coupon_id', $coupon->id)
            ->where('status', Order::PENDING)
            ->where('expires_at', '>', now())
            ->when($except !== null, fn ($q) => $q->where('student_membership_id', '<>', $except->id))
            ->count();

        return $redeemed + $held;
    }

    public function usedBy(Coupon $coupon, Membership $student): bool
    {
        return CouponRedemption::query()->where('coupon_id', $coupon->id)->where('membership_id', $student->id)->exists();
    }

    /**
     * Called when an order carrying a coupon is paid (inside the payment
     * transaction). Never fails the payment: the money is in.
     */
    public function recordPaid(Order $order): void
    {
        if ($order->coupon_id === null) {
            return;
        }

        DB::table('coupon_redemptions')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $order->tenant_id,
            'coupon_id' => $order->coupon_id,
            'membership_id' => $order->student_membership_id,
            'order_id' => $order->id,
            'discount_minor' => $order->discount_minor,
            'currency' => $order->currency,
            'created_at' => now(),
        ]);
    }

    public function recordFree(Coupon $coupon, Membership $student, int $discount, string $currency): void
    {
        CouponRedemption::query()->create([
            'coupon_id' => $coupon->id,
            'membership_id' => $student->id,
            'order_id' => null,
            'discount_minor' => $discount,
            'currency' => $currency,
        ]);
    }
}
