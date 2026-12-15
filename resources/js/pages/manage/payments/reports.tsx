import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { Field } from '@/components/academy/field';
import {
    issueLabels,
    providerNames,
    statusLabels,
} from '@/components/payments/order-status';
import type {
    OrderStatus,
    RefundData,
} from '@/components/payments/order-status';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { show as showOrder } from '@/routes/manage/orders';
import { exportMethod, reports } from '@/routes/manage/payments';

type Money = { currency: string };

type Props = {
    period: { from: string; to: string };
    totals: (Money & {
        sales: number;
        fees: number;
        refunds: number;
        commission: number;
        adjustments: number;
        net: number;
    })[];
    byProvider: (Money & {
        provider: string | null;
        sales: number;
        net: number;
    })[];
    byItem: (Money & {
        title: string;
        type: 'course' | 'bundle';
        sold: number;
        sales: number;
        refunded: number;
    })[];
    statuses: Partial<Record<OrderStatus, number>>;
    refundRequests: (RefundData & {
        order: { id: string; number: string; title: string };
    })[];
    issues: {
        id: string;
        kind: string;
        expected: string | null;
        actual: string | null;
        detected_at: string;
        order: { id: string; number: string };
    }[];
    failedEvents: number;
    canExport: boolean;
};

/**
 * The academy's own money for a period, from its ledger: what students
 * paid, gateway fees, refunds and net. Bedaya's subscription is never in
 * these numbers.
 */
export default function PaymentReports(props: Props) {
    const { t, locale } = useTrans();
    const [from, setFrom] = useState(props.period.from);
    const [to, setTo] = useState(props.period.to);
    const money = (minor: number, currency: string) =>
        formatPrice(minor, currency, locale);

    return (
        <>
            <Head title={t('Payment reports')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Payment reports')}
                </h1>
                <div className="flex flex-wrap items-end gap-3">
                    <Field id="from" label={t('From')}>
                        <Input
                            id="from"
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                            dir="ltr"
                        />
                    </Field>
                    <Field id="to" label={t('To')}>
                        <Input
                            id="to"
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                            dir="ltr"
                        />
                    </Field>
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.get(
                                reports.url(),
                                { from, to },
                                { preserveState: true },
                            )
                        }
                    >
                        {t('Show')}
                    </Button>
                    {props.canExport && (
                        <Button asChild variant="outline">
                            <a href={exportMethod.url({ query: { from, to } })}>
                                <Download className="size-4" />
                                {t('Export ledger (CSV)')}
                            </a>
                        </Button>
                    )}
                </div>

                {props.totals.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('No payments in this period.')}
                    </p>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    {props.totals.map((row) => (
                        <Card
                            key={row.currency}
                            data-test={`totals-${row.currency}`}
                        >
                            <CardHeader>
                                <CardTitle>{row.currency}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-2 gap-1 text-sm">
                                    <dt>{t('Sales')}</dt>
                                    <dd dir="ltr" className="text-end">
                                        {money(row.sales, row.currency)}
                                    </dd>
                                    <dt>{t('Gateway fees')}</dt>
                                    <dd dir="ltr" className="text-end">
                                        {money(row.fees, row.currency)}
                                    </dd>
                                    <dt>{t('Refunds')}</dt>
                                    <dd dir="ltr" className="text-end">
                                        {money(row.refunds, row.currency)}
                                    </dd>
                                    {row.commission !== 0 && (
                                        <>
                                            <dt>{t('Commission')}</dt>
                                            <dd dir="ltr" className="text-end">
                                                {money(
                                                    row.commission,
                                                    row.currency,
                                                )}
                                            </dd>
                                        </>
                                    )}
                                    {row.adjustments !== 0 && (
                                        <>
                                            <dt>{t('Adjustments')}</dt>
                                            <dd dir="ltr" className="text-end">
                                                {money(
                                                    row.adjustments,
                                                    row.currency,
                                                )}
                                            </dd>
                                        </>
                                    )}
                                    <dt className="font-semibold">
                                        {t('Net')}
                                    </dt>
                                    <dd
                                        dir="ltr"
                                        className="text-end font-semibold"
                                    >
                                        {money(row.net, row.currency)}
                                    </dd>
                                </dl>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('By gateway')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-1 text-sm">
                            {props.byProvider.map((r) => (
                                <div
                                    key={`${r.provider}-${r.currency}`}
                                    className="flex justify-between"
                                >
                                    <span>
                                        {r.provider
                                            ? t(
                                                  providerNames[r.provider] ??
                                                      r.provider,
                                              )
                                            : '—'}
                                    </span>
                                    <span dir="ltr">
                                        {money(r.sales, r.currency)} →{' '}
                                        {money(r.net, r.currency)}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Orders by status')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-1 text-sm">
                            {(
                                Object.entries(props.statuses) as [
                                    OrderStatus,
                                    number,
                                ][]
                            ).map(([s, n]) => (
                                <div key={s} className="flex justify-between">
                                    <span>{t(statusLabels[s])}</span>
                                    <span>{n}</span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            {t('Best-selling courses and bundles')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-1 text-sm">
                        {props.byItem.map((r) => (
                            <div
                                key={`${r.title}-${r.currency}`}
                                className="flex justify-between gap-2"
                            >
                                <span>
                                    {r.title}{' '}
                                    <span className="text-muted-foreground">
                                        × {r.sold}
                                    </span>
                                </span>
                                <span dir="ltr">
                                    {money(r.sales, r.currency)}
                                </span>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Refund requests waiting')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-1 text-sm">
                        {props.refundRequests.length === 0 && (
                            <p className="text-muted-foreground">
                                {t('None.')}
                            </p>
                        )}
                        {props.refundRequests.map((r) => (
                            <Link
                                key={r.id}
                                href={showOrder(r.order.id)}
                                className="flex justify-between gap-2 hover:underline"
                            >
                                <span>
                                    <span dir="ltr">{r.order.number}</span> ·{' '}
                                    {r.order.title}
                                </span>
                                <span dir="ltr">
                                    {money(r.amount_minor, r.currency)}
                                </span>
                            </Link>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Reconciliation')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-1 text-sm">
                        {props.failedEvents > 0 && (
                            <p className="text-amber-800 dark:text-amber-200">
                                {t(
                                    ':count gateway events could not be applied yet; they are retried automatically.',
                                    { count: props.failedEvents },
                                )}
                            </p>
                        )}
                        {props.issues.length === 0 && (
                            <p className="text-muted-foreground">
                                {t('Everything matches the gateways.')}
                            </p>
                        )}
                        {props.issues.map((i) => (
                            <Link
                                key={i.id}
                                href={showOrder(i.order.id)}
                                className="flex justify-between gap-2 hover:underline"
                            >
                                <span>
                                    <span dir="ltr">{i.order.number}</span> ·{' '}
                                    {t(issueLabels[i.kind] ?? i.kind)}
                                </span>
                                <span className="text-muted-foreground">
                                    {formatDateTime(i.detected_at, locale)}
                                </span>
                            </Link>
                        ))}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
