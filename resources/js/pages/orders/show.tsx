import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    Copy,
    CreditCard,
    FileText,
    Loader2,
    Printer,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import {
    OrderStatusBadge,
    providerNames,
    receiptMethodLabels,
    receiptStatusLabels,
    refundStatusLabels,
} from '@/components/payments/order-status';
import type {
    OrderSummary,
    ReceiptData,
    RefundData,
} from '@/components/payments/order-status';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDate, formatPrice } from '@/lib/course';
import { FilePicker } from '@/components/file-picker';
import { useTrans } from '@/lib/i18n';
import { index as learn } from '@/routes/learn';
import {
    cancel,
    index,
    pay,
    print,
    receipt,
    refresh,
    refund,
} from '@/routes/orders';
import { show as receiptFile } from '@/routes/orders/receipts';

type Props = {
    order: OrderSummary;
    refunds: RefundData[];
    canPay: boolean;
    canRequestRefund: boolean;
    canPrint: boolean;
    transfer: Transfer | null;
    forStudent: string | null;
};

type Transfer = {
    details: {
        instapay: string | null;
        wallet_number: string | null;
        bank_details: string | null;
        instructions: string | null;
        review_minutes: number;
    } | null;
    receipts: ReceiptData[];
    canUpload: boolean;
    methods: ReceiptData['method'][];
};

/**
 * One order. After paying, the student lands here while M3een waits for
 * the gateway to confirm the payment; the page asks again every few
 * seconds for about two minutes.
 */
export default function OrderShow({
    order,
    refunds,
    canPay,
    canRequestRefund,
    canPrint,
    transfer,
    forStudent,
}: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const [polls, setPolls] = useState(0);
    // A transfer waits for a person, not a gateway: no polling.
    const waiting =
        order.status === 'pending' && transfer === null && polls < 24;

    useEffect(() => {
        if (!waiting) {
            return;
        }

        const timer = window.setTimeout(() => {
            router.post(
                refresh.url(order.id),
                {},
                {
                    preserveScroll: true,
                    preserveState: true,
                    onFinish: () => setPolls((n) => n + 1),
                },
            );
        }, 5000);

        return () => window.clearTimeout(timer);
    }, [waiting, polls, order.id]);

    return (
        <>
            <Head title={t('Order :number', { number: order.number })} />
            <div className="grid max-w-2xl gap-4 p-4">
                <Link
                    href={index()}
                    className="text-sm text-muted-foreground hover:underline"
                >
                    {t('My orders')}
                </Link>
                <Card>
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center justify-between gap-2">
                            <span>{order.title}</span>
                            <span className="flex items-center gap-2">
                                {canPrint && (
                                    <Button asChild size="sm" variant="outline">
                                        <a href={print.url(order.id)}>
                                            <Printer className="size-4" />
                                            {t('Receipt')}
                                        </a>
                                    </Button>
                                )}
                                <OrderStatusBadge status={order.status} />
                            </span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <dl className="grid grid-cols-2 gap-2 text-sm">
                            <dt className="text-muted-foreground">
                                {t('Order number')}
                            </dt>
                            <dd dir="ltr" className="text-start">
                                {order.number}
                            </dd>
                            {forStudent && (
                                <>
                                    <dt className="text-muted-foreground">
                                        {t('For')}
                                    </dt>
                                    <dd>{forStudent}</dd>
                                </>
                            )}
                            <dt className="text-muted-foreground">
                                {t('Amount')}
                            </dt>
                            <dd>
                                {formatPrice(
                                    order.total_minor,
                                    order.currency,
                                    locale,
                                )}
                            </dd>
                            {order.provider && (
                                <>
                                    <dt className="text-muted-foreground">
                                        {t('Paid with')}
                                    </dt>
                                    <dd>
                                        {t(
                                            providerNames[order.provider] ??
                                                order.provider,
                                        )}
                                    </dd>
                                </>
                            )}
                            <dt className="text-muted-foreground">
                                {t('Date')}
                            </dt>
                            <dd>{formatDate(order.created_at, locale)}</dd>
                            {order.refunded_minor > 0 && (
                                <>
                                    <dt className="text-muted-foreground">
                                        {t('Refunded')}
                                    </dt>
                                    <dd>
                                        {formatPrice(
                                            order.refunded_minor,
                                            order.currency,
                                            locale,
                                        )}
                                    </dd>
                                </>
                            )}
                        </dl>
                        {order.mode === 'test' && (
                            <p className="rounded-md bg-amber-50 p-2 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                                {t('Test payment: no real money was charged.')}
                            </p>
                        )}

                        {order.status === 'paid' && (
                            <div className="flex flex-wrap items-center gap-3 rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">
                                <CheckCircle2 className="size-5" />
                                <span>
                                    {t('Payment received. You are enrolled.')}
                                </span>
                                <Button asChild size="sm">
                                    <Link href={learn()}>
                                        {t('Go to my courses')}
                                    </Link>
                                </Button>
                            </div>
                        )}

                        {order.status === 'pending' && (
                            <div
                                className="grid gap-3 rounded-md bg-muted p-3 text-sm"
                                role="status"
                            >
                                <span className="flex items-center gap-2">
                                    {waiting ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        <Clock className="size-4" />
                                    )}
                                    {transfer !== null
                                        ? t(
                                              'Waiting for your transfer. Send the amount using the details below, then upload the receipt.',
                                          )
                                        : waiting
                                          ? t(
                                                'Waiting for the payment provider to confirm your payment…',
                                            )
                                          : t(
                                                'We have not received a confirmation yet. If you paid at an outlet or by wallet, it can take a little while; this page updates when it arrives.',
                                            )}
                                </span>
                                {order.failure_reason && (
                                    <span className="text-red-700 dark:text-red-300">
                                        {t('The last attempt failed: :reason', {
                                            reason: order.failure_reason,
                                        })}
                                    </span>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    {canPay && (
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                router.post(pay.url(order.id))
                                            }
                                        >
                                            <CreditCard className="size-4" />
                                            {t('Go to payment page')}
                                        </Button>
                                    )}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                cancel.url(order.id),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Cancel order')}
                                    </Button>
                                </div>
                            </div>
                        )}

                        {order.status === 'failed' && (
                            <p className="rounded-md bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">
                                {t('The payment did not go through.')}{' '}
                                {order.failure_reason}
                            </p>
                        )}
                    </CardContent>
                </Card>

                {transfer !== null && (
                    <TransferPanel order={order} transfer={transfer} />
                )}

                {refunds.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Refunds')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-2 text-sm">
                            {refunds.map((r) => (
                                <div
                                    key={r.id}
                                    className="flex flex-wrap justify-between gap-2"
                                >
                                    <span>
                                        {formatPrice(
                                            r.amount_minor,
                                            r.currency,
                                            locale,
                                        )}{' '}
                                        · {t(refundStatusLabels[r.status])}
                                    </span>
                                    {r.decision_note && (
                                        <span className="text-muted-foreground">
                                            {r.decision_note}
                                        </span>
                                    )}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {flash.status === 'refund-requested' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('Your refund request was sent to the academy.')}
                    </p>
                )}

                {canRequestRefund && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Ask for a refund')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...refund.form(order.id)}
                                resetOnSuccess
                                className="grid gap-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="reason"
                                            label={t('Why?')}
                                            error={
                                                errors.reason ?? errors.amount
                                            }
                                        >
                                            <textarea
                                                id="reason"
                                                name="reason"
                                                className={textareaClass}
                                                required
                                                minLength={5}
                                                maxLength={500}
                                            />
                                        </Field>
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'The academy decides on refunds. If it is approved, the money goes back the way you paid, and your access to the course ends.',
                                            )}
                                        </p>
                                        <Button
                                            disabled={processing}
                                            variant="outline"
                                        >
                                            {t('Send request')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

function CopyValue({ label, value }: { label: string; value: string }) {
    const { t } = useTrans();
    const [copied, setCopied] = useState(false);

    return (
        <div className="grid gap-1">
            <span className="text-xs text-muted-foreground">{label}</span>
            <div className="flex items-center gap-2">
                <span
                    dir="ltr"
                    className="rounded bg-muted px-2 py-1 font-mono text-sm break-all"
                >
                    {value}
                </span>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    aria-label={t('Copy')}
                    onClick={() => {
                        void navigator.clipboard?.writeText(value);
                        setCopied(true);
                    }}
                >
                    <Copy className="size-4" />
                    {copied ? t('Copied') : t('Copy')}
                </Button>
            </div>
        </div>
    );
}

/**
 * Pay by transfer: where to send the money, the receipt upload, and what
 * happened to earlier receipts.
 */
function TransferPanel({
    order,
    transfer,
}: {
    order: OrderSummary;
    transfer: Transfer;
}) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const details = transfer.details;

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Pay by transfer')}</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-4 text-sm">
                {details && (
                    <div className="grid gap-3">
                        <p>
                            {t('Send exactly :amount to one of these:', {
                                amount: formatPrice(
                                    order.total_minor,
                                    order.currency,
                                    locale,
                                ),
                            })}
                        </p>
                        {details.instapay && (
                            <CopyValue
                                label={t('InstaPay address')}
                                value={details.instapay}
                            />
                        )}
                        {details.wallet_number && (
                            <CopyValue
                                label={t('Mobile wallet number')}
                                value={details.wallet_number}
                            />
                        )}
                        {details.bank_details && (
                            <div className="grid gap-1">
                                <span className="text-xs text-muted-foreground">
                                    {t('Bank account')}
                                </span>
                                <p className="whitespace-pre-line">
                                    {details.bank_details}
                                </p>
                            </div>
                        )}
                        {details.instructions && (
                            <p className="whitespace-pre-line text-muted-foreground">
                                {details.instructions}
                            </p>
                        )}
                        <CopyValue
                            label={t(
                                'Write this order number in the transfer note',
                            )}
                            value={order.number}
                        />
                    </div>
                )}

                {flash.status === 'receipt-submitted' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t(
                            'Receipt sent. The academy usually reviews it within :minutes minutes; you will get a notification.',
                            {
                                minutes: String(details?.review_minutes ?? 30),
                            },
                        )}
                    </p>
                )}

                {transfer.canUpload && (
                    <Form
                        {...receipt.form(order.id)}
                        resetOnSuccess
                        className="grid gap-3 border-t pt-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    id="receipt"
                                    label={t('Receipt (screenshot or PDF)')}
                                    error={errors.receipt}
                                >
                                    <FilePicker
                                        id="receipt"
                                        name="receipt"
                                        accept="image/jpeg,image/png,image/webp,application/pdf"
                                        required
                                    />
                                </Field>
                                <Field
                                    id="method"
                                    label={t('How did you pay?')}
                                    error={errors.method}
                                >
                                    <select
                                        id="method"
                                        name="method"
                                        className={selectClass}
                                        defaultValue={transfer.methods[0]}
                                    >
                                        {transfer.methods.map((m) => (
                                            <option key={m} value={m}>
                                                {t(receiptMethodLabels[m])}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    id="sender_reference"
                                    label={t(
                                        'Sender number or reference (optional)',
                                    )}
                                    error={errors.sender_reference}
                                >
                                    <Input
                                        id="sender_reference"
                                        name="sender_reference"
                                        dir="ltr"
                                        maxLength={100}
                                    />
                                </Field>
                                <Field
                                    id="note"
                                    label={t('Note (optional)')}
                                    error={errors.note}
                                >
                                    <textarea
                                        id="note"
                                        name="note"
                                        className={textareaClass}
                                        maxLength={500}
                                    />
                                </Field>
                                <Button disabled={processing}>
                                    {t('Send receipt')}
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {transfer.receipts.length > 0 && (
                    <div className="grid gap-2 border-t pt-4">
                        <span className="font-medium">
                            {t('Your receipts')}
                        </span>
                        {transfer.receipts.map((r) => (
                            <div
                                key={r.id}
                                className="flex flex-wrap items-center justify-between gap-2"
                                data-test="receipt"
                            >
                                <span className="flex items-center gap-2">
                                    <FileText className="size-4" />
                                    {t(receiptMethodLabels[r.method])} ·{' '}
                                    {formatDate(r.created_at, locale)}
                                    {r.has_file && (
                                        <a
                                            href={receiptFile.url({
                                                order: order.id,
                                                receipt: r.id,
                                            })}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="underline-offset-4 hover:underline"
                                        >
                                            {t('View')}
                                        </a>
                                    )}
                                </span>
                                <span
                                    className={
                                        r.status === 'rejected'
                                            ? 'text-red-700 dark:text-red-300'
                                            : r.status === 'approved'
                                              ? 'text-green-700 dark:text-green-300'
                                              : 'text-muted-foreground'
                                    }
                                >
                                    {t(receiptStatusLabels[r.status])}
                                    {r.rejection_reason &&
                                        `: ${r.rejection_reason}`}
                                </span>
                            </div>
                        ))}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
