import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Cell, Flash, Status, Table, When } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { domains as domainsRoute } from '@/routes/admin';
import { show } from '@/routes/admin/academies';
import { check } from '@/routes/admin/academies/domains';

type Row = {
    id: string;
    academyId: string;
    academy: string;
    slug: string;
    host: string;
    kind: 'subdomain' | 'custom';
    dnsStatus: string;
    certStatus: string;
    primary: boolean;
    verifiedAt: string | null;
    lastCheckedAt: string | null;
    lastError: string | null;
};

/** Every academy address, custom domains first, with DNS and SSL state. */
export default function Domains({
    domains,
    canManage,
}: {
    domains: Row[];
    canManage: boolean;
}) {
    const { t } = useTrans();
    const [problemsOnly, setProblemsOnly] = useState(false);
    const rows = domains.filter(
        (d) =>
            !problemsOnly ||
            (d.kind === 'custom' &&
                (d.dnsStatus !== 'active' || d.certStatus !== 'active')),
    );

    return (
        <>
            <Head title={t('Domains')} />
            <div className="grid gap-4 p-4">
                <Flash
                    messages={{
                        'domain-check-queued':
                            'The domain will be checked now.',
                    }}
                />
                <h1 className="text-xl font-semibold">{t('Domains')}</h1>
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={problemsOnly}
                        onChange={(e) => setProblemsOnly(e.target.checked)}
                    />
                    {t('Only custom domains that are not fully connected')}
                </label>
                <Table
                    headers={[
                        'Address',
                        'Academy',
                        'Kind',
                        'DNS',
                        'Certificate',
                        'Last checked',
                        '',
                    ]}
                    empty={rows.length === 0}
                >
                    {rows.map((d) => (
                        <tr key={d.id} className="border-t">
                            <Cell ltr>
                                {d.host}
                                {d.primary && ' ★'}
                                {d.lastError && (
                                    <div className="text-xs text-red-600">
                                        {d.lastError}
                                    </div>
                                )}
                            </Cell>
                            <Cell>
                                <Link
                                    href={show.url(d.academyId)}
                                    className="underline"
                                >
                                    {d.academy}
                                </Link>
                            </Cell>
                            <Cell>
                                {t(
                                    d.kind === 'custom'
                                        ? 'Custom domain'
                                        : 'M3een address',
                                )}
                            </Cell>
                            <Cell>
                                <Status value={d.dnsStatus} />
                            </Cell>
                            <Cell>
                                <Status value={d.certStatus} />
                            </Cell>
                            <Cell>
                                <When at={d.lastCheckedAt} />
                            </Cell>
                            <Cell end>
                                {canManage && d.kind === 'custom' && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                check.url([d.academyId, d.id]),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Check now')}
                                    </Button>
                                )}
                            </Cell>
                        </tr>
                    ))}
                </Table>
            </div>
        </>
    );
}

Domains.layout = {
    breadcrumbs: [{ title: 'Domains', href: domainsRoute() }],
};
