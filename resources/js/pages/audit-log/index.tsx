import { Head, Link } from '@inertiajs/react';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/audit-log';

type Entry = {
    id: string;
    action: string;
    entity_type: string | null;
    entity_id: string | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    ip: string | null;
    created_at: string;
    actor_name: string | null;
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
};

/** The academy's audit log: who did what, and when. Read only. */
export default function AuditLog({ entries }: { entries: Paginated<Entry> }) {
    const { t, locale } = useTrans();
    const format = new Intl.DateTimeFormat(
        locale === 'ar' ? 'ar-EG' : 'en-GB',
        {
            dateStyle: 'medium',
            timeStyle: 'short',
        },
    );

    return (
        <>
            <Head title={t('Audit log')} />
            <div className="flex flex-col gap-4 p-4">
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Every sign-in and change in this academy is recorded here and cannot be edited or deleted.',
                    )}
                </p>
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-start">
                            <tr>
                                <th className="p-3 text-start">{t('When')}</th>
                                <th className="p-3 text-start">{t('Who')}</th>
                                <th className="p-3 text-start">
                                    {t('Action')}
                                </th>
                                <th className="p-3 text-start">
                                    {t('Record')}
                                </th>
                                <th className="p-3 text-start">
                                    {t('IP address')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {entries.data.map((e) => (
                                <tr key={e.id} className="border-t align-top">
                                    <td className="p-3 whitespace-nowrap">
                                        {format.format(new Date(e.created_at))}
                                    </td>
                                    <td className="p-3">
                                        {e.actor_name ?? '—'}
                                    </td>
                                    <td className="p-3">
                                        <span>
                                            {t(`audit.${e.action}`) ===
                                            `audit.${e.action}`
                                                ? e.action
                                                : t(`audit.${e.action}`)}
                                        </span>
                                        {e.after && (
                                            <pre
                                                dir="ltr"
                                                className="mt-1 max-w-md overflow-x-auto text-start text-xs text-muted-foreground"
                                            >
                                                {JSON.stringify(e.after)}
                                            </pre>
                                        )}
                                    </td>
                                    <td className="p-3" dir="ltr">
                                        {e.entity_type}
                                    </td>
                                    <td className="p-3" dir="ltr">
                                        {e.ip ?? '—'}
                                    </td>
                                </tr>
                            ))}
                            {entries.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="p-6 text-center text-muted-foreground"
                                    >
                                        {t('Nothing recorded yet.')}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <nav className="flex flex-wrap gap-1">
                    {entries.links.map((link, i) =>
                        link.url ? (
                            <Link
                                key={i}
                                href={link.url}
                                className={`rounded px-3 py-1 text-sm ${link.active ? 'bg-primary text-primary-foreground' : 'border'}`}
                                preserveScroll
                            >
                                {link.label.includes('Previous')
                                    ? t('Previous')
                                    : link.label.includes('Next')
                                      ? t('Next')
                                      : link.label}
                            </Link>
                        ) : null,
                    )}
                </nav>
            </div>
        </>
    );
}

AuditLog.layout = {
    breadcrumbs: [{ title: 'Audit log', href: index() }],
};
