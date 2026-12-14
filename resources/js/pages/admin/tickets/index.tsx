import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { selectClass } from '@/components/academy/field';
import { Cell, Status, Table, When } from '@/components/admin/ui';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/admin/academies/tickets';
import { index } from '@/routes/admin/tickets';

type Row = {
    id: string;
    academyId: string;
    academy: string;
    number: string;
    subject: string;
    category: string;
    priority: string;
    status: string;
    assignee: string | null;
    mine: boolean;
    lastMessageAt: string;
};

/** The support queue: open tickets first, most urgent first. */
export default function Tickets({ tickets }: { tickets: Row[] }) {
    const { t } = useTrans();
    const [filter, setFilter] = useState('waiting');
    const rows = tickets.filter((k) =>
        filter === 'waiting'
            ? k.status === 'open'
            : filter === 'mine'
              ? k.mine && k.status !== 'closed'
              : filter === 'all'
                ? true
                : k.status === filter,
    );

    return (
        <>
            <Head title={t('Support tickets')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Support tickets')}
                </h1>
                <select
                    className={`${selectClass} max-w-60`}
                    value={filter}
                    onChange={(e) => setFilter(e.target.value)}
                    aria-label={t('Show')}
                >
                    <option value="waiting">{t('Waiting for M3een')}</option>
                    <option value="mine">{t('Assigned to me')}</option>
                    <option value="answered">{t('status.answered')}</option>
                    <option value="closed">{t('status.closed')}</option>
                    <option value="all">{t('All')}</option>
                </select>
                <Table
                    headers={[
                        'Ticket',
                        'Academy',
                        'Subject',
                        'Category',
                        'Priority',
                        'Status',
                        'Assigned to',
                        'Last message',
                    ]}
                    empty={rows.length === 0}
                >
                    {rows.map((k) => (
                        <tr key={k.id} className="border-t">
                            <Cell ltr>
                                <Link
                                    href={show.url([k.academyId, k.id])}
                                    className="underline"
                                >
                                    {k.number}
                                </Link>
                            </Cell>
                            <Cell>{k.academy}</Cell>
                            <Cell>{k.subject}</Cell>
                            <Cell>{t(`ticket.category.${k.category}`)}</Cell>
                            <Cell>
                                <Status value={k.priority} />
                            </Cell>
                            <Cell>
                                <Status value={k.status} />
                            </Cell>
                            <Cell>{k.assignee ?? '—'}</Cell>
                            <Cell>
                                <When at={k.lastMessageAt} />
                            </Cell>
                        </tr>
                    ))}
                </Table>
            </div>
        </>
    );
}

Tickets.layout = {
    breadcrumbs: [{ title: 'Support tickets', href: index() }],
};
