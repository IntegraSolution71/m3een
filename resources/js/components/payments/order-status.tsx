import { useState } from 'react';
import { router } from '@inertiajs/react';
import { CreditCard, Smartphone } from 'lucide-react';
import { selectClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';

export type OrderStatus =
    | 'pending'
    | 'paid'
    | 'failed'
    | 'cancelled'
    | 'expired'
    | 'refunded'
    | 'partially_refunded';

export type OrderSummary = {
    id: string;
    number: string;
    status: OrderStatus;
    total_minor: number;
    paid_minor: number;
    refunded_minor: number;
    currency: string;
    provider: string | null;
    mode: 'test' | 'live' | null;
    created_at: string;
    paid_at: string | null;
    expires_at: string | null;
    failure_reason: string | null;
    title: string;
    items: { type: 'course' | 'bundle'; title: string; total_minor: number }[];
};

export type ReceiptData = {
    id: string;
    order_id: string;
    method: 'instapay' | 'wallet' | 'bank' | 'other';
    sender_reference: string | null;
    note: string | null;
    status: 'submitted' | 'approved' | 'rejected';
    rejection_reason: string | null;
    has_file: boolean;
    created_at: string;
    reviewed_at: string | null;
};

export const receiptMethodLabels: Record<ReceiptData['method'], string> = {
    instapay: 'InstaPay',
    wallet: 'Mobile wallet (Vodafone Cash, etc.)',
    bank: 'Bank transfer',
    other: 'Other',
};

export const receiptStatusLabels: Record<ReceiptData['status'], string> = {
    submitted: 'Waiting for review',
    approved: 'Approved',
    rejected: 'Rejected',
};

export type RefundData = {
    id: string;
    amount_minor: number;
    currency: string;
    reason: string;
    status: 'requested' | 'rejected' | 'processing' | 'succeeded' | 'failed';
    revoke_access: boolean;
    decision_note: string | null;
    failure_reason: string | null;
    created_at: string;
    completed_at: string | null;
};

export const statusLabels: Record<OrderStatus, string> = {
    pending: 'Waiting for payment',
    paid: 'Paid',
    failed: 'Payment failed',
    cancelled: 'Cancelled',
    expired: 'Expired',
    refunded: 'Refunded',
    partially_refunded: 'Partly refunded',
};

export const refundStatusLabels: Record<RefundData['status'], string> = {
    requested: 'Waiting for approval',
    rejected: 'Rejected',
    processing: 'Being refunded',
    succeeded: 'Refunded',
    failed: 'Refund failed',
};

/** Reconciliation issues, as finance staff read them. */
export const issueLabels: Record<string, string> = {
    amount_mismatch: 'The gateway charged a different amount',
    currency_mismatch: 'The gateway charged a different currency',
    status_mismatch: 'The gateway no longer reports this order as paid',
    duplicate_payment: 'Paid twice: refund the extra payment',
    paid_after_close: 'Paid after the order was closed',
    refund_mismatch: 'Refunded outside M3een, in the gateway’s dashboard',
};

export const providerNames: Record<string, string> = {
    paymob: 'Paymob',
    fawry: 'Fawry',
    stripe: 'Stripe',
    paypal: 'PayPal',
    manual: 'Transfer (InstaPay, wallet, bank)',
};

export function OrderStatusBadge({ status }: { status: OrderStatus }) {
    const { t } = useTrans();
    const variant =
        status === 'paid'
            ? 'default'
            : status === 'pending'
              ? 'secondary'
              : 'outline';

    return (
        <Badge variant={variant} data-test="order-status">
            {t(statusLabels[status])}
        </Badge>
    );
}

/**
 * "Pay" buttons on a course or bundle page: one per gateway the academy
 * accepts in this currency. The order is created on the server, which
 * then sends the student to the gateway's own payment page.
 */
export function BuyButtons({
    url,
    options,
    error,
    couponError,
    buyFor = [],
    buyLabel,
}: {
    url: string;
    options: string[];
    error?: string;
    couponError?: string;
    /** The parent's linked children: they can buy for one of them. */
    buyFor?: { id: string; name: string }[];
    /** Replaces "Buy now", e.g. "Renew now" for a membership. */
    buyLabel?: string;
}) {
    const { t } = useTrans();
    const [coupon, setCoupon] = useState('');
    const [forId, setForId] = useState('');
    const [showCoupon, setShowCoupon] = useState(Boolean(couponError));

    if (options.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t(
                    'Online payment is not available yet. Please contact the academy to enroll.',
                )}
            </p>
        );
    }

    return (
        <div className="grid gap-2">
            {buyFor.length > 0 && (
                <label className="grid max-w-xs gap-1 text-sm">
                    <span className="font-medium">{t('Who is this for?')}</span>
                    <select
                        className={selectClass}
                        value={forId}
                        onChange={(e) => setForId(e.target.value)}
                        data-test="buy-for"
                    >
                        <option value="">{t('Myself')}</option>
                        {buyFor.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            <div className="flex flex-wrap gap-2">
                {options.map((provider) => (
                    <Button
                        key={provider}
                        size="lg"
                        data-test={`buy-${provider}`}
                        onClick={() =>
                            router.post(
                                url,
                                {
                                    provider,
                                    ...(coupon.trim() !== ''
                                        ? { coupon: coupon.trim() }
                                        : {}),
                                    ...(forId !== '' ? { for: forId } : {}),
                                },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {provider === 'manual' ? (
                            <Smartphone className="size-5" />
                        ) : (
                            <CreditCard className="size-5" />
                        )}
                        {provider === 'manual'
                            ? t('Pay by transfer (InstaPay, wallet)')
                            : options.length === 1
                              ? (buyLabel ?? t('Buy now'))
                              : t('Pay with :provider', {
                                    provider: t(
                                        providerNames[provider] ?? provider,
                                    ),
                                })}
                    </Button>
                ))}
            </div>
            {showCoupon ? (
                <div className="grid max-w-xs gap-1">
                    <Input
                        aria-label={t('Coupon code')}
                        placeholder={t('Coupon code')}
                        dir="ltr"
                        value={coupon}
                        maxLength={32}
                        onChange={(e) => setCoupon(e.target.value)}
                        className="uppercase"
                    />
                    <span className="text-xs text-muted-foreground">
                        {t('The discount is applied on the next step.')}
                    </span>
                    <InputError message={couponError} />
                </div>
            ) : (
                <button
                    type="button"
                    className="justify-self-start text-sm underline-offset-4 hover:underline"
                    onClick={() => setShowCoupon(true)}
                >
                    {t('Have a coupon?')}
                </button>
            )}
            {options.some((p) => p !== 'manual') && (
                <p className="text-xs text-muted-foreground">
                    {t(
                        'You pay the academy directly on the payment provider’s secure page. Your card details never reach this site.',
                    )}
                </p>
            )}
            {options.includes('manual') && (
                <p className="text-xs text-muted-foreground">
                    {t(
                        'By transfer: you send the money to the academy, then upload a screenshot of the receipt. The academy confirms it and you are enrolled.',
                    )}
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}
