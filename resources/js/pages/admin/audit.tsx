import { Form, Head } from '@inertiajs/react';
import { Cell, Table, When } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { audit } from '@/routes/admin';

type Event = {
    id: string;
    actor: string | null;
    action: string;
    entity: string | null;
    entityId: string | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    ip: string | null;
    at: string;
};

/**
 * The platform audit log: events with no academy (staff actions, academy
 * creation, sign-ins on app and admin). Each academy's own events stay in
 * that academy's log.
 */
export default function Audit({
    filters,
    events,
}: {
    filters: { from: string; to: string; action: string | null };
    events: Event[];
}) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Platform audit log')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Platform audit log')}
                </h1>
                <Form
                    {...audit.form()}
                    className="flex flex-wrap items-end gap-2"
                >
                    <Input
                        type="date"
                        name="from"
                        defaultValue={filters.from}
                        className="w-44"
                        aria-label={t('From')}
                    />
                    <Input
                        type="date"
                        name="to"
                        defaultValue={filters.to}
                        className="w-44"
                        aria-label={t('To')}
                    />
                    <Input
                        name="action"
                        defaultValue={filters.action ?? ''}
                        placeholder="auth. / platform."
                        dir="ltr"
                        className="w-48"
                        aria-label={t('Action')}
                    />
                    <Button type="submit" variant="outline">
                        {t('Show')}
                    </Button>
                </Form>
                <Table
                    headers={[
                        'When',
                        'Who',
                        'Action',
                        'Record',
                        'Details',
                        'IP',
                    ]}
                    empty={events.length === 0}
                >
                    {events.map((e) => (
                        <tr key={e.id} className="border-t">
                            <Cell>
                                <When at={e.at} />
                            </Cell>
                            <Cell>{e.actor ?? '—'}</Cell>
                            <Cell ltr>{e.action}</Cell>
                            <Cell ltr>
                                {e.entity ?? '—'}
                                {e.entityId && (
                                    <div className="text-xs text-muted-foreground">
                                        {e.entityId}
                                    </div>
                                )}
                            </Cell>
                            <Cell ltr>
                                <code className="text-xs break-all">
                                    {JSON.stringify(e.after ?? e.before ?? {})}
                                </code>
                            </Cell>
                            <Cell ltr>{e.ip ?? '—'}</Cell>
                        </tr>
                    ))}
                </Table>
            </div>
        </>
    );
}

Audit.layout = {
    breadcrumbs: [{ title: 'Platform audit log', href: audit() }],
};
