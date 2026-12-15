<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\OrderItem;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;

/** Order data for pages. Never includes credentials or raw gateway payloads. */
class OrderPresenter
{
    /** @return array<string, mixed> */
    public static function summary(Order $order): array
    {
        $items = $order->relationLoaded('items') ? $order->items : $order->items()->get();

        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'total_minor' => $order->total_minor,
            'paid_minor' => $order->paid_minor,
            'refunded_minor' => $order->refunded_minor,
            'currency' => $order->currency,
            'provider' => $order->provider,
            'mode' => $order->mode,
            'created_at' => $order->created_at->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'expires_at' => $order->expires_at?->toIso8601String(),
            'failure_reason' => $order->failure_reason,
            'title' => $items->map(fn (OrderItem $i) => $i->title)->implode('، '),
            'items' => $items->map(fn (OrderItem $i) => [
                'type' => $i->item_type,
                'title' => $i->title,
                'total_minor' => $i->total_minor,
            ])->values(),
        ];
    }

    /** @return array<string, mixed> */
    public static function refund(Refund $refund): array
    {
        return [
            'id' => $refund->id,
            'amount_minor' => $refund->amount_minor,
            'currency' => $refund->currency,
            'reason' => $refund->reason,
            'status' => $refund->status,
            'revoke_access' => $refund->revoke_access,
            'decision_note' => $refund->decision_note,
            'failure_reason' => $refund->failure_reason,
            'created_at' => $refund->created_at->toIso8601String(),
            'completed_at' => $refund->completed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function transaction(PaymentTransaction $t): array
    {
        return [
            'id' => $t->id,
            'type' => $t->type,
            'status' => $t->status,
            'gateway_ref' => $t->gateway_ref,
            'amount_minor' => $t->amount_minor,
            'fee_minor' => $t->fee_minor,
            'currency' => $t->currency,
            'confirmed_by' => $t->confirmed_by,
            'payment_method' => $t->payment_method,
            'occurred_at' => $t->occurred_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function receipt(PaymentReceipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'order_id' => $receipt->order_id,
            'method' => $receipt->method,
            'sender_reference' => $receipt->sender_reference,
            'note' => $receipt->note,
            'status' => $receipt->status,
            'rejection_reason' => $receipt->rejection_reason,
            'has_file' => $receipt->file_id !== null,
            'created_at' => $receipt->created_at->toIso8601String(),
            'reviewed_at' => $receipt->reviewed_at?->toIso8601String(),
        ];
    }
}
