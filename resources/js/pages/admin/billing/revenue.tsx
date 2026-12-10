import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { revenue } from '@/routes/admin/billing';

type Row = {
    month: string;
    currency: string;
    revenueType: 'subscription' | 'addon' | 'service';
    entryType: 'charge' | 'refund' | 'adjustment';
    amount: number;
    academies: number;
};

const typeLabels: Record<string, string> = {
    subscription: 'Subscriptions',
    addon: 'Add-ons',
    service: 'Services',
};

/**
 * Bedaya's own M3een revenue, from its own ledger. Academies' student
 * sales are kept in their own ledgers and never appear here.
 */
export default function Revenue({
    period,
    rows,
}: {
    period: { from: string; to: string };
    rows: Row[];
}) {
    const { t, locale } = useTrans();
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);

    const months = Array.from(new Set(rows.map((r) => r.month))).sort();
    const currencies = Array.from(new Set(rows.map((r) => r.currency)));
    const sum = (filter: (r: Row) => boolean) =>
        rows.filter(filter).reduce((s, r) => s + r.amount, 0);

    return (
        <>
            <Head title={t('M3een revenue')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">
                        {t('M3een revenue')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Subscriptions, add-ons and services paid to Bedaya, net of refunds. Academies’ own sales are not included.',
                        )}
                    </p>
                </div>
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(revenue.url({ query: { from, to } }));
                    }}
                >
                    <label className="grid gap-1 text-sm">
                        {t('From')}
                        <Input
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        {t('To')}
                        <Input
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                        />
                    </label>
                    <Button type="submit" variant="outline">
                        {t('Show')}
                    </Button>
                </form>

                {currencies.map((currency) => (
                    <Card key={currency} data-test={`revenue-${currency}`}>
                        <CardHeader>
                            <CardTitle dir="ltr" className="text-start">
                                {formatPrice(
                                    sum((r) => r.currency === currency),
                                    currency,
                                    locale,
                                )}
                            </CardTitle>
                            <CardDescription>
                                {t('Net revenue in :currency', { currency })}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground">
                                    <tr>
                                        <th className="p-1 text-start">
                                            {t('Month')}
                                        </th>
                                        {Object.keys(typeLabels).map((k) => (
                                            <th
                                                key={k}
                                                className="p-1 text-end"
                                            >
                                                {t(typeLabels[k])}
                                            </th>
                                        ))}
                                        <th className="p-1 text-end">
                                            {t('Refunds')}
                                        </th>
                                        <th className="p-1 text-end">
                                            {t('Net')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {months.map((m) => {
                                        const at = (r: Row) =>
                                            r.month === m &&
                                            r.currency === currency;

                                        return (
                                            <tr key={m} className="border-t">
                                                <td className="p-1" dir="ltr">
                                                    {m}
                                                </td>
                                                {Object.keys(typeLabels).map(
                                                    (k) => (
                                                        <td
                                                            key={k}
                                                            className="p-1 text-end"
                                                            dir="ltr"
                                                        >
                                                            {formatPrice(
                                                                sum(
                                                                    (r) =>
                                                                        at(r) &&
                                                                        r.revenueType ===
                                                                            k &&
                                                                        r.entryType !==
                                                                            'refund',
                                                                ),
                                                                currency,
                                                                locale,
                                                            )}
                                                        </td>
                                                    ),
                                                )}
                                                <td
                                                    className="p-1 text-end"
                                                    dir="ltr"
                                                >
                                                    {formatPrice(
                                                        sum(
                                                            (r) =>
                                                                at(r) &&
                                                                r.entryType ===
                                                                    'refund',
                                                        ),
                                                        currency,
                                                        locale,
                                                    )}
                                                </td>
                                                <td
                                                    className="p-1 text-end font-medium"
                                                    dir="ltr"
                                                >
                                                    {formatPrice(
                                                        sum(at),
                                                        currency,
                                                        locale,
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                ))}
                {rows.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('No revenue in this period.')}
                    </p>
                )}
            </div>
        </>
    );
}

Revenue.layout = {
    breadcrumbs: [{ title: 'M3een revenue', href: revenue() }],
};
