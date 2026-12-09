import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    formatDate,
    intervalLabels,
    statusLabels,
    statusVariant,
} from '@/components/billing/labels';
import type { SubscriptionStatus } from '@/components/billing/labels';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index, show } from '@/routes/admin/billing/academies';

type Row = {
    id: string;
    slug: string;
    name: string;
    type: string;
    tenantStatus: string;
    plan: string | null;
    status: SubscriptionStatus | null;
    kind: string | null;
    interval: string | null;
    periodEnd: string | null;
    trialEndsAt: string | null;
    locked: boolean;
    openInvoices: number;
    openAmount: number;
};

/** Every academy's M3een subscription, without any of its own data. */
export default function Academies({ academies }: { academies: Row[] }) {
    const { t, locale } = useTrans();
    const [q, setQ] = useState('');
    const [status, setStatus] = useState('');
    const rows = academies.filter(
        (a) =>
            (q === '' ||
                a.name.toLowerCase().includes(q.toLowerCase()) ||
                a.slug.includes(q.toLowerCase())) &&
            (status === '' || a.status === status),
    );

    return (
        <>
            <Head title={t('Academy subscriptions')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Academy subscriptions')}
                </h1>
                <div className="flex flex-wrap gap-2">
                    <Input
                        className="max-w-xs"
                        placeholder={t('Search by name or address')}
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                    />
                    <select
                        className="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        aria-label={t('Status')}
                    >
                        <option value="">{t('All statuses')}</option>
                        {Object.entries(statusLabels).map(([k, v]) => (
                            <option key={k} value={k}>
                                {t(v)}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground">
                            <tr>
                                <th className="p-1 text-start">
                                    {t('Academy')}
                                </th>
                                <th className="p-1 text-start">{t('Plan')}</th>
                                <th className="p-1 text-start">
                                    {t('Status')}
                                </th>
                                <th className="p-1 text-start">
                                    {t('Paid until')}
                                </th>
                                <th className="p-1 text-end">{t('Unpaid')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((a) => (
                                <tr
                                    key={a.id}
                                    className="border-t"
                                    data-test={`academy-${a.slug}`}
                                >
                                    <td className="p-1">
                                        <Link
                                            href={show.url(a.id)}
                                            className="underline"
                                        >
                                            {a.name}
                                        </Link>
                                        <div
                                            className="text-xs text-muted-foreground"
                                            dir="ltr"
                                        >
                                            {a.slug}
                                        </div>
                                    </td>
                                    <td className="p-1">
                                        <span dir="ltr">{a.plan ?? '—'}</span>
                                        {a.interval &&
                                            ` · ${t(intervalLabels[a.interval] ?? a.interval)}`}
                                        {a.kind === 'enterprise' &&
                                            ` · ${t('Enterprise contract')}`}
                                        {a.kind === 'manual' &&
                                            ` · ${t('Manual billing')}`}
                                    </td>
                                    <td className="p-1">
                                        {a.status && (
                                            <Badge
                                                variant={statusVariant(
                                                    a.status,
                                                )}
                                            >
                                                {t(statusLabels[a.status])}
                                            </Badge>
                                        )}
                                        {a.locked && (
                                            <Badge
                                                variant="destructive"
                                                className="ms-1"
                                            >
                                                {t('Locked')}
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="p-1">
                                        {formatDate(
                                            a.status === 'trialing'
                                                ? a.trialEndsAt
                                                : a.periodEnd,
                                            locale,
                                        )}
                                    </td>
                                    <td className="p-1 text-end" dir="ltr">
                                        {a.openInvoices > 0
                                            ? `${formatPrice(a.openAmount, 'EGP', locale)} (${a.openInvoices})`
                                            : '—'}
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

Academies.layout = {
    breadcrumbs: [{ title: 'Academy subscriptions', href: index() }],
};
