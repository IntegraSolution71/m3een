import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Printer, RefreshCw } from 'lucide-react';
import { Field, textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import {
    issueLabels,
    OrderStatusBadge,
    providerNames,
    refundStatusLabels,
} from '@/components/payments/order-status';
import type {
    OrderSummary,
    RefundData,
} from '@/components/payments/order-status';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { check, index, print } from '@/routes/manage/orders';
import { store as storeRefund } from '@/routes/manage/orders/refunds';
import { resolve } from '@/routes/manage/payment-issues';
import { approve, reject } from '@/routes/manage/refunds';

type Props = {
    order: OrderSummary & {
        student: { name: string; email: string } | null;
        gateway_ref: string | null;
        commission_minor: number;
        refundable_minor: number;
        last_checked_at: string | null;
        can_print: boolean;
    };
    transactions: {
        id: string;
        type: 'charge' | 'refund';
        status: string;
        gateway_ref: string;
        amount_minor: number;
        fee_minor: number | null;
        currency: string;
        confirmed_by: 'webhook' | 'query' | 'api';
        payment_method: string | null;
        occurred_at: string;
    }[];
    refunds: RefundData[];
    events: {
        id: string;
        event_type: string | null;
        status: string;
        attempts: number;
        last_error: string | null;
        created_at: string;
    }[];
    ledger: {
        id: string;
        entry_type: string;
        amount_minor: number;
        currency: string;
        memo: string | null;
        occurred_at: string;
    }[];
    issues: {
        id: string;
        kind: string;
        expected: string | null;
        actual: string | null;
        gateway_ref: string | null;
        resolution_note: string | null;
        detected_at: string;
        resolved_at: string | null;
    }[];
    can: { manage: boolean; requestRefund: boolean; approveRefund: boolean };
};

const ledgerLabels: Record<string, string> = {
    sale: 'Sale',
    gateway_fee: 'Gateway fee',
    refund: 'Refund',
    commission: 'Commission',
    adjustment: 'Adjustment',
};

const confirmedLabels: Record<string, string> = {
    webhook: 'signed webhook',
    query: 'server check with the gateway',
    api: 'gateway answer',
};

/** One order, for academy staff. */
export default function ManageOrder({
    order,
    transactions,
    refunds,
    events,
    ledger,
    issues,
    can,
}: Props) {
    const { t, locale } = useTrans();
    const { flash, errors } = usePage<{ errors: Record<string, string> }>()
        .props;
    const money = (minor: number, currency = order.currency) =>
        formatPrice(minor, currency, locale);

    return (
        <>
            <Head title={t('Order :number', { number: order.number })} />
            <div className="grid max-w-4xl gap-4 p-4">
                <Link
                    href={index()}
                    className="text-sm text-muted-foreground hover:underline"
                >
                    {t('Orders')}
                </Link>
                {typeof flash.status === 'string' &&
                    flash.status.startsWith('refund-') && (
                        <p
                            role="status"
                            className="rounded-md bg-muted p-3 text-sm"
                        >
                            {t('Refund: :status', {
                                status: t(
                                    refundStatusLabels[
                                        flash.status.replace(
                                            'refund-',
                                            '',
                                        ) as RefundData['status']
                                    ] ?? flash.status,
                                ),
                            })}
                        </p>
                    )}
                <InputError message={errors.gateway ?? errors.refund} />
                <Card>
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center justify-between gap-2">
                            <span dir="ltr">{order.number}</span>
                            <span className="flex items-center gap-2">
                                {order.can_print && (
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
                    <CardContent className="grid gap-3 text-sm">
                        <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <dt className="text-muted-foreground">
                                {t('Student')}
                            </dt>
                            <dd>
                                {order.student?.name}{' '}
                                <span
                                    className="text-xs text-muted-foreground"
                                    dir="ltr"
                                >
                                    {order.student?.email}
                                </span>
                            </dd>
                            <dt className="text-muted-foreground">
                                {t('Item')}
                            </dt>
                            <dd>{order.title}</dd>
                            <dt className="text-muted-foreground">
                                {t('Amount')}
                            </dt>
                            <dd>{money(order.total_minor)}</dd>
                            <dt className="text-muted-foreground">
                                {t('Gateway')}
                            </dt>
                            <dd>
                                {order.provider
                                    ? t(
                                          providerNames[order.provider] ??
                                              order.provider,
                                      )
                                    : '—'}
                                {order.mode === 'test' && ` (${t('test')})`}
                            </dd>
                            <dt className="text-muted-foreground">
                                {t('Paid')}
                            </dt>
                            <dd>{money(order.paid_minor)}</dd>
                            <dt className="text-muted-foreground">
                                {t('Refunded')}
                            </dt>
                            <dd>{money(order.refunded_minor)}</dd>
                            <dt className="text-muted-foreground">
                                {t('Gateway reference')}
                            </dt>
                            <dd dir="ltr" className="truncate text-start">
                                {order.gateway_ref ?? '—'}
                            </dd>
                            {order.commission_minor > 0 && (
                                <>
                                    <dt className="text-muted-foreground">
                                        {t('Commission')}
                                    </dt>
                                    <dd>{money(order.commission_minor)}</dd>
                                </>
                            )}
                        </dl>
                        {order.failure_reason && (
                            <p className="text-red-700 dark:text-red-300">
                                {order.failure_reason}
                            </p>
                        )}
                        {can.manage && (
                            <div>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            check.url(order.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <RefreshCw className="size-4" />
                                    {t('Check with the gateway')}
                                </Button>
                                {order.last_checked_at && (
                                    <span className="ms-2 text-xs text-muted-foreground">
                                        {t('Last checked: :date', {
                                            date: formatDateTime(
                                                order.last_checked_at,
                                                locale,
                                            ),
                                        })}
                                    </span>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {issues.some((i) => !i.resolved_at) && (
                    <Card className="border-amber-300">
                        <CardHeader>
                            <CardTitle>{t('Needs attention')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3 text-sm">
                            {issues
                                .filter((i) => !i.resolved_at)
                                .map((i) => (
                                    <div key={i.id} className="grid gap-2">
                                        <span>
                                            {t(issueLabels[i.kind] ?? i.kind)}
                                            {(i.expected || i.actual) &&
                                                ` (${i.expected ?? '—'} → ${i.actual ?? '—'})`}
                                        </span>
                                        {can.manage && (
                                            <Form
                                                {...resolve.form(i.id)}
                                                className="flex gap-2"
                                            >
                                                <Input
                                                    name="note"
                                                    placeholder={t(
                                                        'What was done',
                                                    )}
                                                    required
                                                    minLength={3}
                                                />
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    {t('Mark resolved')}
                                                </Button>
                                            </Form>
                                        )}
                                    </div>
                                ))}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Transactions')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-2 text-sm">
                        {transactions.length === 0 && (
                            <p className="text-muted-foreground">
                                {t('None yet.')}
                            </p>
                        )}
                        {transactions.map((tx) => (
                            <div
                                key={tx.id}
                                className="flex flex-wrap justify-between gap-2 border-b pb-2 last:border-0"
                            >
                                <span>
                                    {tx.type === 'charge'
                                        ? t('Payment')
                                        : t('Refund')}{' '}
                                    · {money(tx.amount_minor, tx.currency)}
                                    {tx.fee_minor
                                        ? ` · ${t('fee')} ${money(tx.fee_minor, tx.currency)}`
                                        : ''}{' '}
                                    · {tx.status}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {t('Confirmed by :how', {
                                        how: t(
                                            confirmedLabels[tx.confirmed_by],
                                        ),
                                    })}{' '}
                                    · <span dir="ltr">{tx.gateway_ref}</span> ·{' '}
                                    {formatDateTime(tx.occurred_at, locale)}
                                </span>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Refunds')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3 text-sm">
                        {refunds.map((r) => (
                            <div
                                key={r.id}
                                className="grid gap-2 border-b pb-2 last:border-0"
                            >
                                <span>
                                    {money(r.amount_minor, r.currency)} ·{' '}
                                    {t(refundStatusLabels[r.status])} ·{' '}
                                    {r.reason}
                                </span>
                                {r.failure_reason && (
                                    <span className="text-red-700 dark:text-red-300">
                                        {r.failure_reason}
                                    </span>
                                )}
                                {r.status === 'requested' &&
                                    can.approveRefund && (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        approve.url(r.id),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {t('Approve and refund')}
                                            </Button>
                                            <Form
                                                {...reject.form(r.id)}
                                                className="flex gap-2"
                                            >
                                                <Input
                                                    name="note"
                                                    placeholder={t(
                                                        'Reason for rejecting',
                                                    )}
                                                    required
                                                    minLength={3}
                                                />
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    {t('Reject')}
                                                </Button>
                                            </Form>
                                        </div>
                                    )}
                            </div>
                        ))}
                        {order.refundable_minor > 0 &&
                            (can.approveRefund || can.requestRefund) && (
                                <Form
                                    {...storeRefund.form(order.id)}
                                    options={{ preserveScroll: true }}
                                    transform={(data) => ({
                                        ...data,
                                        revoke_access:
                                            data.revoke_access === '1',
                                    })}
                                    className="grid gap-3 rounded-md border p-3"
                                >
                                    {({ errors: e, processing }) => (
                                        <>
                                            <div className="grid gap-3 sm:grid-cols-2">
                                                <Field
                                                    id="amount"
                                                    label={t(
                                                        'Amount (up to :max)',
                                                        {
                                                            max: money(
                                                                order.refundable_minor,
                                                            ),
                                                        },
                                                    )}
                                                    error={e.amount}
                                                >
                                                    <Input
                                                        id="amount"
                                                        name="amount"
                                                        type="number"
                                                        step="0.01"
                                                        min="0.01"
                                                        max={
                                                            order.refundable_minor /
                                                            100
                                                        }
                                                        defaultValue={
                                                            order.refundable_minor /
                                                            100
                                                        }
                                                        dir="ltr"
                                                        required
                                                    />
                                                </Field>
                                                <Field
                                                    id="refund-reason"
                                                    label={t('Reason')}
                                                    error={e.reason}
                                                >
                                                    <textarea
                                                        id="refund-reason"
                                                        name="reason"
                                                        className={
                                                            textareaClass
                                                        }
                                                        required
                                                        minLength={3}
                                                    />
                                                </Field>
                                            </div>
                                            <label className="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    name="revoke_access"
                                                    value="1"
                                                    defaultChecked
                                                />
                                                {t(
                                                    'End the student’s access to what this order bought',
                                                )}
                                            </label>
                                            <Button
                                                disabled={processing}
                                                variant="outline"
                                            >
                                                {can.approveRefund
                                                    ? t('Refund now')
                                                    : t('Request a refund')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                    </CardContent>
                </Card>

                <div className="grid gap-4 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Ledger')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-1 text-sm">
                            {ledger.map((l) => (
                                <div
                                    key={l.id}
                                    className="flex justify-between"
                                >
                                    <span>
                                        {t(
                                            ledgerLabels[l.entry_type] ??
                                                l.entry_type,
                                        )}
                                    </span>
                                    <span dir="ltr">
                                        {money(l.amount_minor, l.currency)}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Gateway events')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-1 text-sm">
                            {events.map((ev) => (
                                <div
                                    key={ev.id}
                                    className="flex justify-between gap-2"
                                >
                                    <span dir="ltr">{ev.event_type}</span>
                                    <span className="text-muted-foreground">
                                        {ev.status} ·{' '}
                                        {formatDateTime(ev.created_at, locale)}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}
