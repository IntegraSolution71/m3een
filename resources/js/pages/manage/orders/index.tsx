import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Receipt } from 'lucide-react';
import { selectClass } from '@/components/academy/field';
import {
    OrderStatusBadge,
    providerNames,
    statusLabels,
} from '@/components/payments/order-status';
import type {
    OrderStatus,
    OrderSummary,
} from '@/components/payments/order-status';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index, show } from '@/routes/manage/orders';
import { reports } from '@/routes/manage/payments';
import { index as receipts } from '@/routes/manage/payments/receipts';

type Props = {
    orders: (OrderSummary & {
        student: { name: string; email: string } | null;
    })[];
    filters: { status?: OrderStatus; provider?: string; q?: string };
    openRefunds: number;
    openIssues: number;
    canSeeReports: boolean;
    waitingReceipts: number;
};

/** Every order the member may see, newest first. */
export default function Orders({
    orders,
    filters,
    openRefunds,
    openIssues,
    canSeeReports,
    waitingReceipts,
}: Props) {
    const { t, locale } = useTrans();

    const apply = (next: Record<string, string>) =>
        router.get(
            index.url(),
            { ...filters, ...next },
            { preserveState: true, replace: true },
        );

    return (
        <>
            <Head title={t('Orders')} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-xl font-semibold">{t('Orders')}</h1>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href={receipts()} data-test="receipts-link">
                                <Receipt className="size-4" />
                                {t('Transfer receipts')}
                                {waitingReceipts > 0 && ` (${waitingReceipts})`}
                            </Link>
                        </Button>
                        {canSeeReports && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={reports()}>
                                    <BarChart3 className="size-4" />
                                    {t('Payment reports')}
                                    {openRefunds + openIssues > 0 &&
                                        ` (${openRefunds + openIssues})`}
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                    <Input
                        placeholder={t('Order number, name or email')}
                        defaultValue={filters.q ?? ''}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                apply({ q: e.currentTarget.value });
                            }
                        }}
                    />
                    <select
                        className={selectClass}
                        value={filters.status ?? ''}
                        onChange={(e) => apply({ status: e.target.value })}
                        aria-label={t('Status')}
                    >
                        <option value="">{t('All statuses')}</option>
                        {(Object.keys(statusLabels) as OrderStatus[]).map(
                            (s) => (
                                <option key={s} value={s}>
                                    {t(statusLabels[s])}
                                </option>
                            ),
                        )}
                    </select>
                    <select
                        className={selectClass}
                        value={filters.provider ?? ''}
                        onChange={(e) => apply({ provider: e.target.value })}
                        aria-label={t('Gateway')}
                    >
                        <option value="">{t('All gateways')}</option>
                        {Object.entries(providerNames).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-start">
                            <tr>
                                <th className="p-2 text-start">{t('Order')}</th>
                                <th className="p-2 text-start">
                                    {t('Student')}
                                </th>
                                <th className="p-2 text-start">{t('Item')}</th>
                                <th className="p-2 text-start">
                                    {t('Amount')}
                                </th>
                                <th className="p-2 text-start">
                                    {t('Gateway')}
                                </th>
                                <th className="p-2 text-start">
                                    {t('Status')}
                                </th>
                                <th className="p-2 text-start">{t('Date')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="p-4 text-center text-muted-foreground"
                                    >
                                        {t('No orders yet.')}
                                    </td>
                                </tr>
                            )}
                            {orders.map((o) => (
                                <tr key={o.id} className="border-t">
                                    <td className="p-2" dir="ltr">
                                        <Link
                                            href={show(o.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {o.number}
                                        </Link>
                                    </td>
                                    <td className="p-2">{o.student?.name}</td>
                                    <td className="p-2">{o.title}</td>
                                    <td className="p-2">
                                        {formatPrice(
                                            o.total_minor,
                                            o.currency,
                                            locale,
                                        )}
                                    </td>
                                    <td className="p-2">
                                        {o.provider
                                            ? t(
                                                  providerNames[o.provider] ??
                                                      o.provider,
                                              )
                                            : '—'}
                                        {o.mode === 'test' && ` (${t('test')})`}
                                    </td>
                                    <td className="p-2">
                                        <OrderStatusBadge status={o.status} />
                                    </td>
                                    <td className="p-2">
                                        {formatDate(o.created_at, locale)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
