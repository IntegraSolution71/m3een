import { Form, Head, Link } from '@inertiajs/react';
import { Cell, Section, Status, Table, When } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { payments } from '@/routes/admin';
import { show } from '@/routes/admin/academies';

type Totals = {
    provider: string | null;
    currency: string;
    orders: number;
    paid: number;
    failed: number;
    paidMinor: number;
    refundedMinor: number;
};

type Props = {
    period: { from: string; to: string };
    totals: (Totals & { academyId: string; academy: string; slug: string })[];
    byProvider: Totals[];
    gateways: {
        academyId: string;
        academy: string;
        provider: string;
        mode: string;
        status: string;
        enabled: boolean;
        lastError: string | null;
        verifiedAt: string | null;
        failedWebhooks: number;
        openIssues: number;
    }[];
};

/**
 * Academy payments, monitored as totals: money goes to each academy's own
 * gateway account, so M3een sees counts and sums, never students.
 */
export default function Payments({
    period,
    totals,
    byProvider,
    gateways,
}: Props) {
    const { t, locale } = useTrans();
    const money = (minor: number, currency: string) =>
        formatPrice(minor, currency, locale);

    return (
        <>
            <Head title={t('Payment monitoring')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Payment monitoring')}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Students pay each academy through its own gateway account. These are totals only, separate from M3een revenue.',
                    )}
                </p>
                <Form
                    {...payments.form()}
                    options={{ preserveState: true }}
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
                </Form>

                <Section title={t('By gateway')}>
                    <Table
                        headers={[
                            'Gateway',
                            'Orders',
                            'Paid',
                            'Failed',
                            'Collected',
                            'Refunded',
                        ]}
                        empty={byProvider.length === 0}
                    >
                        {byProvider.map((r) => (
                            <tr
                                key={`${r.provider}-${r.currency}`}
                                className="border-t"
                            >
                                <Cell ltr>{r.provider ?? '—'}</Cell>
                                <Cell>{r.orders}</Cell>
                                <Cell>{r.paid}</Cell>
                                <Cell>{r.failed}</Cell>
                                <Cell ltr>
                                    {money(r.paidMinor, r.currency)}
                                </Cell>
                                <Cell ltr>
                                    {money(r.refundedMinor, r.currency)}
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                <Section title={t('By academy')}>
                    <Table
                        headers={[
                            'Academy',
                            'Gateway',
                            'Orders',
                            'Paid',
                            'Failed',
                            'Collected',
                            'Refunded',
                        ]}
                        empty={totals.length === 0}
                    >
                        {totals.map((r) => (
                            <tr
                                key={`${r.academyId}-${r.provider}-${r.currency}`}
                                className="border-t"
                            >
                                <Cell>
                                    <Link
                                        href={show.url(r.academyId)}
                                        className="underline"
                                    >
                                        {r.academy}
                                    </Link>
                                </Cell>
                                <Cell ltr>{r.provider ?? '—'}</Cell>
                                <Cell>{r.orders}</Cell>
                                <Cell>{r.paid}</Cell>
                                <Cell>{r.failed}</Cell>
                                <Cell ltr>
                                    {money(r.paidMinor, r.currency)}
                                </Cell>
                                <Cell ltr>
                                    {money(r.refundedMinor, r.currency)}
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                <Section title={t('Gateway connections')}>
                    <Table
                        headers={[
                            'Academy',
                            'Gateway',
                            'Mode',
                            'Status',
                            'Failed webhooks',
                            'Open issues',
                            'Last error',
                            'Verified',
                        ]}
                        empty={gateways.length === 0}
                    >
                        {gateways.map((g) => (
                            <tr
                                key={`${g.academyId}-${g.provider}`}
                                className="border-t"
                            >
                                <Cell>
                                    <Link
                                        href={show.url(g.academyId)}
                                        className="underline"
                                    >
                                        {g.academy}
                                    </Link>
                                </Cell>
                                <Cell ltr>{g.provider}</Cell>
                                <Cell ltr>{g.mode}</Cell>
                                <Cell>
                                    <Status
                                        value={
                                            g.enabled ? g.status : 'disabled'
                                        }
                                    />
                                </Cell>
                                <Cell>
                                    <span
                                        className={
                                            g.failedWebhooks > 0
                                                ? 'text-red-600'
                                                : ''
                                        }
                                    >
                                        {g.failedWebhooks}
                                    </span>
                                </Cell>
                                <Cell>
                                    <span
                                        className={
                                            g.openIssues > 0
                                                ? 'text-red-600'
                                                : ''
                                        }
                                    >
                                        {g.openIssues}
                                    </span>
                                </Cell>
                                <Cell ltr>{g.lastError ?? '—'}</Cell>
                                <Cell>
                                    <When at={g.verifiedAt} />
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>
            </div>
        </>
    );
}

Payments.layout = {
    breadcrumbs: [{ title: 'Payment monitoring', href: payments() }],
};
