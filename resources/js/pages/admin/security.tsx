import { Head, Link } from '@inertiajs/react';
import { Cell, Section, Status, Table, When } from '@/components/admin/ui';
import { useTrans } from '@/lib/i18n';
import { security } from '@/routes/admin';
import { show } from '@/routes/admin/academies';

type Props = {
    since: string;
    failures: {
        ip: string;
        failures: number;
        lockouts: number;
        accounts: number;
        academies: number;
        lastAt: string;
    }[];
    staff: {
        name: string | null;
        email: string | null;
        role: string;
        mfa: boolean;
    }[];
    grants: {
        academyId: string;
        academy: string;
        status: string;
        reason: string;
        hours: number;
        expiresAt: string | null;
        createdAt: string;
    }[];
    staffEvents: {
        actor: string | null;
        action: string;
        at: string;
        ip: string | null;
    }[];
};

/** Security monitoring across M3een. */
export default function Security({
    since,
    failures,
    staff,
    grants,
    staffEvents,
}: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Security monitoring')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Security monitoring')}
                </h1>

                <Section
                    title={t('Failed sign-ins in the last 24 hours')}
                    description={t(
                        'Grouped by address, across every academy and M3een host.',
                    )}
                >
                    <Table
                        headers={[
                            'IP',
                            'Failures',
                            'Lockouts',
                            'Accounts tried',
                            'Academies',
                            'Last',
                        ]}
                        empty={failures.length === 0}
                    >
                        {failures.map((f) => (
                            <tr key={f.ip} className="border-t">
                                <Cell ltr>{f.ip}</Cell>
                                <Cell>
                                    <span
                                        className={
                                            f.failures >= 20
                                                ? 'font-semibold text-red-600'
                                                : ''
                                        }
                                    >
                                        {f.failures}
                                    </span>
                                </Cell>
                                <Cell>{f.lockouts}</Cell>
                                <Cell>
                                    <span
                                        className={
                                            f.accounts >= 5
                                                ? 'font-semibold text-red-600'
                                                : ''
                                        }
                                    >
                                        {f.accounts}
                                    </span>
                                </Cell>
                                <Cell>{f.academies}</Cell>
                                <Cell>
                                    <When at={f.lastAt} />
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                <Section title={t('M3een staff')}>
                    <Table
                        headers={[
                            'Name',
                            'E-mail',
                            'Role',
                            'Two-factor sign-in',
                        ]}
                    >
                        {staff.map((s) => (
                            <tr key={s.email ?? s.name} className="border-t">
                                <Cell>{s.name}</Cell>
                                <Cell ltr>{s.email}</Cell>
                                <Cell>{t(`role.${s.role}`)}</Cell>
                                <Cell>
                                    {s.mfa ? (
                                        <span>✓</span>
                                    ) : (
                                        <span className="font-semibold text-red-600">
                                            {t('Not set up')}
                                        </span>
                                    )}
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                <Section title={t('Support access requested or in force')}>
                    <Table
                        headers={[
                            'Academy',
                            'Status',
                            'Reason',
                            'Hours',
                            'Ends',
                        ]}
                        empty={grants.length === 0}
                    >
                        {grants.map((g, i) => (
                            <tr key={i} className="border-t">
                                <Cell>
                                    <Link
                                        href={show.url(g.academyId)}
                                        className="underline"
                                    >
                                        {g.academy}
                                    </Link>
                                </Cell>
                                <Cell>
                                    <Status value={g.status} />
                                </Cell>
                                <Cell>{g.reason}</Cell>
                                <Cell>{g.hours}</Cell>
                                <Cell>
                                    <When at={g.expiresAt} />
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                <Section
                    title={t(
                        'Sensitive account events this week (M3een hosts)',
                    )}
                >
                    <Table
                        headers={['When', 'Who', 'Action', 'IP']}
                        empty={staffEvents.length === 0}
                    >
                        {staffEvents.map((e, i) => (
                            <tr key={i} className="border-t">
                                <Cell>
                                    <When at={e.at} />
                                </Cell>
                                <Cell>{e.actor ?? '—'}</Cell>
                                <Cell ltr>{e.action}</Cell>
                                <Cell ltr>{e.ip ?? '—'}</Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>
                <p className="text-xs text-muted-foreground">
                    {t('Since')} <When at={since} />
                </p>
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [{ title: 'Security monitoring', href: security() }],
};
