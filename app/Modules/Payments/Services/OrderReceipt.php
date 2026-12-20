<?php

namespace App\Modules\Payments\Services;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\OrderItem;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;
use App\Modules\Tenancy\Models\Tenant;

/**
 * A printable payment receipt for one paid order: the academy's details,
 * who paid, the lines, the amounts paid and refunded, and how it was paid.
 * It is a receipt, not a tax invoice (no tax id or e-invoice number).
 */
final class OrderReceipt
{
    /** Orders that took money at some point. */
    public static function available(Order $order): bool
    {
        return $order->paid_at !== null && $order->paid_minor > 0;
    }

    /** @return array<string, mixed> */
    public static function for(Order $order, Tenant $tenant): array
    {
        $order->loadMissing(['items', 'student.user:id,name,email', 'payer.user:id,name,email']);
        $settings = AcademySettings::query()->first();
        $charge = PaymentTransaction::query()->where('order_id', $order->id)->where('type', 'charge')
            ->where('status', 'succeeded')->latest('occurred_at')->first();
        $payer = $order->payer_membership_id !== null && $order->payer_membership_id !== $order->student_membership_id
            ? $order->payer?->user?->name : null;

        return [
            'number' => $order->number,
            'status' => $order->status,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'academy' => [
                'name' => $tenant->name,
                'url' => $tenant->url(),
                'email' => $settings?->contact_email,
                'phone' => $settings?->contact_phone,
                'address' => $settings?->contact_address,
            ],
            'student' => $order->student?->user?->only(['name', 'email']),
            'paid_by' => $payer,
            'items' => $order->items->map(fn (OrderItem $i) => [
                'title' => $i->title,
                'type' => $i->item_type,
                'quantity' => $i->quantity,
                'unit_price_minor' => $i->unit_price_minor,
                'total_minor' => $i->total_minor,
            ])->values(),
            'subtotal_minor' => $order->subtotal_minor,
            'discount_minor' => $order->discount_minor,
            'total_minor' => $order->total_minor,
            'paid_minor' => $order->paid_minor,
            'refunded_minor' => $order->refunded_minor,
            'currency' => $order->currency,
            'provider' => $order->provider,
            'payment_method' => $charge?->payment_method,
            'reference' => ($charge !== null ? $charge->gateway_ref : null) ?? $order->gateway_ref,
            'refunds' => Refund::query()->where('order_id', $order->id)->where('status', Refund::SUCCEEDED)
                ->orderBy('completed_at')->get()
                ->map(fn (Refund $r) => ['amount_minor' => $r->amount_minor, 'completed_at' => $r->completed_at?->toIso8601String()])
                ->values(),
        ];
    }
}
