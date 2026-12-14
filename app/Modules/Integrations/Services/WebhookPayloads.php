<?php

namespace App\Modules\Integrations\Services;

use App\Modules\Identity\Models\Membership;
use App\Modules\Payments\Models\Order;

/**
 * The data sent with each event: ids and the fields an academy's own
 * systems (CRM, accounting, spreadsheets) need. Never gateway secrets.
 */
final class WebhookPayloads
{
    /** @return array<string, mixed> */
    public static function member(?Membership $member): array
    {
        $user = $member?->user()->first(['id', 'name', 'email']);

        return [
            'membership_id' => $member?->id,
            'name' => $user?->name,
            'email' => $user?->email,
        ];
    }

    /** @return array<string, mixed> */
    public static function order(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'currency' => $order->currency,
            'subtotal_minor' => $order->subtotal_minor,
            'discount_minor' => $order->discount_minor,
            'total_minor' => $order->total_minor,
            'paid_minor' => $order->paid_minor,
            'refunded_minor' => $order->refunded_minor,
            'provider' => $order->provider,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'coupon_id' => $order->coupon_id,
            'marketing_link_id' => $order->marketing_link_id,
            'items' => $order->items()->get(['item_type', 'course_id', 'bundle_id', 'title', 'total_minor'])->toArray(),
            'student' => self::member(Membership::query()->find($order->student_membership_id)),
        ];
    }
}
