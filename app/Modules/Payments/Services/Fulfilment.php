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
        return Enrollment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])
            ->get()
            ->each(fn (Enrollment $e) => $this->enrollments->revoke($e))
            ->count();
    }
}
