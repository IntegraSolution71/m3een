<?php

namespace App\Modules\Payments\Services;

use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\BundleEnrollment;
use App\Modules\Learning\Services\EnrollmentService;
use App\Modules\Marketing\Services\Coupons;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\OrderItem;
use App\Modules\Payments\Models\Refund;

/**
 * Gives the student what they paid for, and takes it back on a refund.
 * Runs inside the same transaction that records the payment, so a paid
 * order and its enrollments are saved together or not at all.
 */
class Fulfilment
{
    public function __construct(
        private readonly EnrollmentService $enrollments,
        private readonly BundleEnrollment $bundles,
    ) {}

    public function fulfil(Order $order): void
    {
        $student = $order->student()->firstOrFail();

        foreach ($order->items()->get() as $item) {
            /** @var OrderItem $item */
            if ($item->item_type === 'course') {
                $course = Course::query()->whereKey($item->course_id)->firstOrFail();
                $this->enrollments->enroll($course, $student, 'order', orderId: $order->id);
            } else {
                $bundle = Bundle::query()->whereKey($item->bundle_id)->firstOrFail();
                $this->bundles->enroll($bundle, $student, 'order', orderId: $order->id);
            }
        }

        // A coupon counts as used once its order is paid.
        app(Coupons::class)->recordPaid($order);

        $order->forceFill(['fulfilled_at' => now()])->save();
    }

    /** Ends the access this order gave; access from elsewhere stays. */
    public function revoke(Order $order): int
    {
        // Memberships lose the period this order paid for; earlier and
        // later periods were paid by other orders.
        $student = $order->student()->firstOrFail();
        $memberships = [];
        // Only the first refund that ends access takes the period back.
        $taken = Refund::query()->where('order_id', $order->id)->where('status', Refund::SUCCEEDED)->where('revoke_access', true)->count() > 1;
        foreach ($order->items()->where('item_type', 'bundle')->get() as $item) {
            /** @var OrderItem $item */
            $bundle = Bundle::query()->whereKey($item->bundle_id)->first();
            if ($bundle?->renews) {
                if (! $taken) {
                    $this->bundles->shorten($bundle, $student);
                }
                $memberships[] = $bundle->id;
            }
        }

        return count($memberships) + Enrollment::query()
            ->where('order_id', $order->id)
            ->where(fn ($q) => $q->whereNull('bundle_id')->orWhereNotIn('bundle_id', $memberships))
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])
            ->get()
            ->each(fn (Enrollment $e) => $this->enrollments->revoke($e))
            ->count();
    }
}
