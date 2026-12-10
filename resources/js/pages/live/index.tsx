import { Head, Link } from '@inertiajs/react';
import { PlayCircle, Video } from 'lucide-react';
import { LiveStatusBadge } from '@/components/live/status-badge';
import type { LiveRow } from '@/components/live/types';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index, join, show } from '@/routes/live';

type Props = { upcoming: LiveRow[]; past: LiveRow[]; canManage: boolean };

/** A student's live sessions: what is coming, and recordings of past ones. */
export default function MyLiveSessions({ upcoming, past }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('My live sessions')} />
            <div className="grid max-w-3xl gap-6 p-4">
                <section className="grid gap-2">
                    <h1 className="text-xl font-semibold">
                        {t('My live sessions')}
                    </h1>
                    {upcoming.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-10 text-center text-muted-foreground">
                            <Video className="size-10" />
                            <p>{t('No upcoming live sessions.')}</p>
                        </div>
                    ) : (
                        upcoming.map((s) => (
                            <div
                                key={s.id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                            >
                                <Link
                                    href={show(s.id)}
                                    className="grid gap-0.5"
                                >
                                    <span className="font-semibold">
                                        {s.title}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {[s.course, s.class, s.host]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                    <span className="flex items-center gap-2 text-sm">
                                        {formatDateTime(s.starts_at, locale)}
                                        <LiveStatusBadge status={s.status} />
                                    </span>
                                </Link>
                                {s.joinable ? (
                                    <Button asChild>
                                        <a
                                            href={join.url(s.id)}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            <PlayCircle className="size-4" />
                                            {t('Join')}
                                        </a>
                                    </Button>
                                ) : (
                                    <span className="text-xs text-muted-foreground">
                                        {t('Opens :time', {
                                            time: formatDateTime(
                                                s.opens_at ?? s.starts_at,
                                                locale,
                                            ),
                                        })}
                                    </span>
                                )}
                            </div>
                        ))
                    )}
                </section>
                {past.length > 0 && (
                    <section className="grid gap-2">
                        <h2 className="font-semibold">{t('Past sessions')}</h2>
                        {past.map((s) => (
                            <Link
                                key={s.id}
                                href={show(s.id)}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-card p-3 text-sm"
                            >
                                <span>{s.title}</span>
                                <span className="text-muted-foreground">
                                    {formatDateTime(s.starts_at, locale)}
                                    {s.recording_url && ` · ${t('Recording')}`}
                                </span>
                            </Link>
                        ))}
                    </section>
                )}
            </div>
        </>
    );
}

MyLiveSessions.layout = {
    breadcrumbs: [{ title: 'My live sessions', href: index() }],
};
