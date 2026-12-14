import { Head, Link } from '@inertiajs/react';
import { Cell, Section, Table, When } from '@/components/admin/ui';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index, show, supportView } from '@/routes/admin/academies';

type Props = {
    academy: { id: string; name: string; slug: string; type: string };
    grant: { expires_at: string | null; reason: string };
    section: string;
    sections: string[];
    rows: Record<string, unknown>[];
};

const headers: Record<string, string[]> = {
    members: ['Name', 'E-mail', 'Roles', 'Status', 'Joined'],
    courses: ['Course', 'Status', 'Price', 'Enrollments'],
    orders: ['Order', 'Status', 'Total', 'Gateway', 'Created', 'Paid'],
    gateways: [
        'Gateway',
        'Mode',
        'Status',
        'Enabled',
        'Last error',
        'Verified',
    ],
    audit: ['Action', 'Record', 'Who', 'When'],
};

/**
 * Read-only view of an academy's data while its support grant is in
 * force. Nothing here can change the academy.
 */
export default function SupportView({
    academy,
    grant,
    section,
    sections,
    rows,
}: Props) {
    const { t, locale } = useTrans();
    const s = (v: unknown) =>
        typeof v === 'string' || typeof v === 'number' ? String(v) : '—';

    return (
        <>
            <Head title={`${academy.name} · ${t('Support access')}`} />
            <div className="grid gap-4 p-4">
                <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                    {t(
                        'Read-only support access, given by the academy. Every page you open here is recorded in its audit log.',
                    )}{' '}
                    {t('Ends')} <When at={grant.expires_at} />
                </div>
                <h1 className="text-xl font-semibold">
                    <Link href={show.url(academy.id)} className="underline">
                        {academy.name}
                    </Link>
                </h1>
                <nav className="flex flex-wrap gap-2">
                    {sections.map((x) => (
                        <Link
                            key={x}
                            href={supportView.url([academy.id, x])}
                            className={`rounded-md border px-3 py-1 text-sm ${x === section ? 'bg-muted font-medium' : ''}`}
                        >
                            {t(`support.section.${x}`)}
                        </Link>
                    ))}
                </nav>
                <Section title={t(`support.section.${section}`)}>
                    <Table
                        headers={headers[section] ?? []}
                        empty={rows.length === 0}
                    >
                        {rows.map((r, i) => (
                            <tr key={i} className="border-t">
                                {section === 'members' && (
                                    <>
                                        <Cell>{s(r.name)}</Cell>
                                        <Cell ltr>{s(r.email)}</Cell>
                                        <Cell>
                                            {(r.roles as string[])
                                                .map((k) => t(`role.${k}`))
                                                .join('، ')}
                                        </Cell>
                                        <Cell>{s(r.status)}</Cell>
                                        <Cell>
                                            <When at={r.joined_at as string} />
                                        </Cell>
                                    </>
                                )}
                                {section === 'courses' && (
                                    <>
                                        <Cell>{s(r.title)}</Cell>
                                        <Cell>{s(r.status)}</Cell>
                                        <Cell ltr>
                                            {formatPrice(
                                                r.price as number,
                                                r.currency as string,
                                                locale,
                                            )}
                                        </Cell>
                                        <Cell>{s(r.enrollments)}</Cell>
                                    </>
                                )}
                                {section === 'orders' && (
                                    <>
                                        <Cell ltr>{s(r.number)}</Cell>
                                        <Cell>{s(r.status)}</Cell>
                                        <Cell ltr>
                                            {formatPrice(
                                                r.total as number,
                                                r.currency as string,
                                                locale,
                                            )}
                                        </Cell>
                                        <Cell ltr>{s(r.provider)}</Cell>
                                        <Cell>
                                            <When at={r.created_at as string} />
                                        </Cell>
                                        <Cell>
                                            <When at={r.paid_at as string} />
                                        </Cell>
                                    </>
                                )}
                                {section === 'gateways' && (
                                    <>
                                        <Cell ltr>{s(r.provider)}</Cell>
                                        <Cell ltr>{s(r.mode)}</Cell>
                                        <Cell>{s(r.status)}</Cell>
                                        <Cell>{r.enabled ? '✓' : '✗'}</Cell>
                                        <Cell ltr>{s(r.last_error)}</Cell>
                                        <Cell>
                                            <When
                                                at={r.verified_at as string}
                                            />
                                        </Cell>
                                    </>
                                )}
                                {section === 'audit' && (
                                    <>
                                        <Cell ltr>{s(r.action)}</Cell>
                                        <Cell ltr>{s(r.entity)}</Cell>
                                        <Cell ltr>{s(r.actor)}</Cell>
                                        <Cell>
                                            <When at={r.at as string} />
                                        </Cell>
                                    </>
                                )}
                            </tr>
                        ))}
                    </Table>
                </Section>
            </div>
        </>
    );
}

SupportView.layout = {
    breadcrumbs: [{ title: 'Academies', href: index() }],
};
