import { Form, Head, Link } from '@inertiajs/react';
import { Cell, Section, Table, localName } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { exportMethod, index } from '@/routes/manage/finance';
import { index as orders } from '@/routes/manage/orders';
import { reports as paymentReports } from '@/routes/manage/payments';

type Props = {
    period: { from: string; to: string };
    branches: { id: string; name: Record<string, string> }[];
    byBranch: {
        branch_id: string;
        currency: string;
        orders: number;
        paid: number;
        refunded: number;
        net: number;
    }[];
    byMonth: {
        month: string;
        currency: string;
        sales: number;
        fees: number;
        refunds: number;
        commission: number;
        adjustments: number;
        net: number;
    }[];
    waiting: { refunds: number; issues: number; failedEvents: number };
    canExport: boolean;
};

/**
 * Financial administration: the academy's own money (paid by its students
 * into its own gateway accounts) per branch and per month.
 */
export default function Finance({
    period,
    branches,
    byBranch,
    byMonth,
    waiting,
    canExport,
}: Props) {
    const { t, locale } = useTrans();
    const money = (minor: number, currency: string) =>
        formatPrice(minor, currency, locale);
    const branchName = (id: string) => {
        const b = branches.find((x) => x.id === id);

        return b ? localName(b.name, locale) : t('Academy-wide (no branch)');
    };

    return (
        <>
            <Head title={t('Finance')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Finance')}</h1>
                <Form
                    {...index.form()}
                    className="flex flex-wrap items-end gap-2"
                >
                    <Input
                        type="date"
                        name="from"
                        defaultValue={period.from}
                        className="w-44"
                        aria-label={t('From')}
                    />
                    <Input
                        type="date"
                        name="to"
                        defaultValue={period.to}
                        className="w-44"
                        aria-label={t('To')}
                    />
                    <Button type="submit" variant="outline">
                        {t('Show')}
                    </Button>
                    {canExport && (
                        <Button variant="outline" asChild>
                            <a
                                href={exportMethod.url({
                                    query: { from: period.from, to: period.to },
                                })}
                            >
                                {t('Download CSV')}
                            </a>
                        </Button>
                    )}
                </Form>

                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        ['Refund requests waiting', waiting.refunds],
                        ['Payment issues to review', waiting.issues],
                        ['Gateway messages that failed', waiting.failedEvents],
                    ].map(([label, n]) => (
                        <Link
                            key={label as string}
                            href={
                                (label as string).startsWith('Refund')
                                    ? orders()
                                    : paymentReports()
                            }
                            className="rounded-lg border p-3"
                        >
                            <div className="text-sm text-muted-foreground">
                                {t(label as string)}
                            </div>
                            <div
                                className={`text-2xl font-semibold ${(n as number) > 0 ? 'text-red-600' : ''}`}
                            >
                                {n}
                            </div>
                        </Link>
                    ))}
                </div>

                <Section title={t('Revenue by branch')}>
                    <Table
                        headers={[
                            'Branch',
                            'Paid orders',
                            'Collected',
                            'Refunded',
                            'Net',
                        ]}
                        empty={byBranch.length === 0}
                    >
                        {byBranch.map((r) => (
                            <tr
                                key={`${r.branch_id}-${r.currency}`}
                                className="border-t"
                            >
                                <Cell>{branchName(r.branch_id)}</Cell>
                                <Cell>{r.orders}</Cell>
                                <Cell ltr>{money(r.paid, r.currency)}</Cell>
                                <Cell ltr>{money(r.refunded, r.currency)}</Cell>
                                <Cell ltr>{money(r.net, r.currency)}</Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                <Section title={t('Ledger by month')}>
                    <Table
                        headers={[
                            'Month',
                            'Sales',
                            'Gateway fees',
                            'Refunds',
                            'Commission',
                            'Adjustments',
                            'Net',
                        ]}
                        empty={byMonth.length === 0}
                    >
                        {byMonth.map((r) => (
                            <tr
                                key={`${r.month}-${r.currency}`}
                                className="border-t"
                            >
                                <Cell ltr>{r.month}</Cell>
                                <Cell ltr>{money(r.sales, r.currency)}</Cell>
                                <Cell ltr>{money(r.fees, r.currency)}</Cell>
                                <Cell ltr>{money(r.refunds, r.currency)}</Cell>
                                <Cell ltr>
                                    {money(r.commission, r.currency)}
                                </Cell>
                                <Cell ltr>
                                    {money(r.adjustments, r.currency)}
                                </Cell>
                                <Cell ltr>{money(r.net, r.currency)}</Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>
            </div>
        </>
    );
}

Finance.layout = {
    breadcrumbs: [{ title: 'Finance', href: index() }],
};
