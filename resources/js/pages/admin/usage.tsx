import { Head, Link } from '@inertiajs/react';
import { Cell, Status, Table } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { usage as usageRoute } from '@/routes/admin';
import { show } from '@/routes/admin/academies';

type Usage = {
    key: string;
    unit: string | null;
    limit: number | null;
    used: number | null;
    percent: number | null;
    warning: boolean;
    full: boolean;
};

type Props = {
    academies: {
        id: string;
        name: string;
        slug: string;
        plan: string | null;
        status: string;
        usage: Usage[];
    }[];
    page: number;
    pages: number;
    keys: Record<string, { en: string; ar: string; unit: string }>;
};

/** Storage, bandwidth and seats of every academy against its plan. */
export default function Usage({ academies, page, pages, keys }: Props) {
    const { t, locale } = useTrans();
    const keyList = Object.keys(keys);
    const value = (u: Usage | undefined) => {
        if (!u || u.used === null) {
            return '—';
        }

        const used =
            u.unit === 'gb' ? (u.used / 1024 ** 3).toFixed(2) : String(u.used);

        return `${used} / ${u.limit ?? '∞'}`;
    };

    return (
        <>
            <Head title={t('Usage and storage')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Usage and storage')}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Streaming bandwidth is not metered from the video provider yet, so it shows 0.',
                    )}
                </p>
                <Table
                    headers={[
                        'Academy',
                        'Plan',
                        'Status',
                        ...keyList.map((k) =>
                            locale === 'ar' ? keys[k].ar : keys[k].en,
                        ),
                    ]}
                    empty={academies.length === 0}
                >
                    {academies.map((a) => (
                        <tr key={a.id} className="border-t">
                            <Cell>
                                <Link
                                    href={show.url(a.id)}
                                    className="underline"
                                >
                                    {a.name}
                                </Link>
                            </Cell>
                            <Cell ltr>{a.plan ?? '—'}</Cell>
                            <Cell>
                                <Status value={a.status} />
                            </Cell>
                            {keyList.map((k) => {
                                const u = a.usage.find((x) => x.key === k);

                                return (
                                    <Cell key={k} ltr>
                                        <span
                                            className={
                                                u?.full
                                                    ? 'font-semibold text-red-600'
                                                    : u?.warning
                                                      ? 'text-amber-600'
                                                      : ''
                                            }
                                        >
                                            {value(u)}
                                        </span>
                                    </Cell>
                                );
                            })}
                        </tr>
                    ))}
                </Table>
                <div className="flex gap-2">
                    {page > 1 && (
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={usageRoute.url({
                                    query: { page: page - 1 },
                                })}
                            >
                                {t('Previous')}
                            </Link>
                        </Button>
                    )}
                    {page < pages && (
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={usageRoute.url({
                                    query: { page: page + 1 },
                                })}
                            >
                                {t('Next')}
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}

Usage.layout = {
    breadcrumbs: [{ title: 'Usage and storage', href: usageRoute() }],
};
