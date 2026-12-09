<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;

/**
 * Writes the academy's own ledger. Rows are only ever added: a sale, the
 * gateway's fee when it tells us, an optional commission, a refund, or a
 * manual adjustment. Unique keys stop a transaction being booked twice.
 */
class Ledger
{
    public function sale(Order $order, PaymentTransaction $charge): void
    {
        $this->add('sale', $order, $charge, $charge->amount_minor, $charge->currency);

        if (($charge->fee_minor ?? 0) > 0) {
            $this->add('gateway_fee', $order, $charge, -$charge->fee_minor, $charge->currency);
        }

        if ($order->commission_minor > 0) {
            $this->add('commission', $order, $charge, -$order->commission_minor, $charge->currency, 'Platform commission (agreement)');
        }
    }

    public function refund(Order $order, Refund $refund, PaymentTransaction $transaction): void
    {
        LedgerEntry::query()->create([
            'entry_type' => 'refund',
            'order_id' => $order->id,
            'transaction_id' => $transaction->id,
            'refund_id' => $refund->id,
            'amount_minor' => -$refund->amount_minor,
            'currency' => $refund->currency,
            'provider' => $transaction->provider,
            'created_by' => $refund->decided_by,
            'occurred_at' => $transaction->occurred_at,
        ]);
    }

    public function adjustment(Order $order, int $amountMinor, string $memo, ?string $by): LedgerEntry
    {
        return LedgerEntry::query()->create([
            'entry_type' => 'adjustment',
            'order_id' => $order->id,
            'amount_minor' => $amountMinor,
            'currency' => $order->currency,
            'provider' => $order->provider,
            'memo' => mb_substr($memo, 0, 300),
            'created_by' => $by,
            'occurred_at' => now(),
        ]);
    }

    private function add(string $type, Order $order, PaymentTransaction $charge, int $amount, string $currency, ?string $memo = null): void
    {
        LedgerEntry::query()->create([
            'entry_type' => $type,
            'order_id' => $order->id,
            'transaction_id' => $charge->id,
            'amount_minor' => $amount,
            'currency' => $currency,
            'provider' => $charge->provider,
            'memo' => $memo,
            'occurred_at' => $charge->occurred_at,
        ]);
    }
}
