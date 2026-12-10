import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock, CreditCard, Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Field, textareaClass } from '@/components/academy/field';
import {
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
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index as learn } from '@/routes/learn';
import { cancel, index, pay, refresh, refund } from '@/routes/orders';

type Props = {
    order: OrderSummary;
    refunds: RefundData[];
    canPay: boolean;
    canRequestRefund: boolean;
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
}: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const [polls, setPolls] = useState(0);
    const waiting = order.status === 'pending' && polls < 24;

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
                            <OrderStatusBadge status={order.status} />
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
                                        {providerNames[order.provider] ??
                                            order.provider}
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
                                    {waiting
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
