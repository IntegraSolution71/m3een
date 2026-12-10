import { Head, usePage } from '@inertiajs/react';
import { ExternalLink, PlayCircle } from 'lucide-react';
import { LiveStatusBadge } from '@/components/live/status-badge';
import type { LiveRow } from '@/components/live/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index, join } from '@/routes/live';

type Props = {
    session: LiveRow & {
        description: string | null;
        passcode: string | null;
        recording_passcode: string | null;
    };
};

/** One live session as a student sees it. */
export default function LiveShow({ session }: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;

    return (
        <>
            <Head title={session.title} />
            <div className="grid max-w-2xl gap-4 p-4">
                {flash.status === 'live-not-open' && (
                    <p
                        role="status"
                        className="rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
                    >
                        {t('The session is not open yet.')}
                    </p>
                )}
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">{session.title}</h1>
                    <p className="text-sm text-muted-foreground">
                        {[session.course, session.class, session.host]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    <p className="flex items-center gap-2 text-sm">
                        {formatDateTime(session.starts_at, locale)} ·{' '}
                        {t(':count min', { count: session.duration_minutes })}
                        <LiveStatusBadge status={session.status} />
                    </p>
                </div>
                {session.description && (
                    <p className="text-sm whitespace-pre-line">
                        {session.description}
                    </p>
                )}
                <Card>
                    <CardContent className="grid gap-3 pt-6 text-sm">
                        {session.joinable ? (
                            <>
                                <Button asChild className="w-fit">
                                    <a
                                        href={join.url(session.id)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <PlayCircle className="size-4" />
                                        {t('Join')}
                                    </a>
                                </Button>
                                {session.passcode && (
                                    <p>
                                        {t('Passcode')}:{' '}
                                        <code dir="ltr">
                                            {session.passcode}
                                        </code>
                                    </p>
                                )}
                            </>
                        ) : session.status === 'scheduled' ? (
                            <p>
                                {t('You can join from :time.', {
                                    time: formatDateTime(
                                        session.opens_at ?? session.starts_at,
                                        locale,
                                    ),
                                })}
                            </p>
                        ) : session.recording_url ? (
                            <p className="flex flex-wrap items-center gap-2">
                                <a
                                    href={session.recording_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1 underline"
                                >
                                    <ExternalLink className="size-4" />
                                    {t('Watch the recording')}
                                </a>
                                {session.recording_passcode && (
                                    <span>
                                        {t('Passcode')}:{' '}
                                        <code dir="ltr">
                                            {session.recording_passcode}
                                        </code>
                                    </span>
                                )}
                            </p>
                        ) : (
                            <p className="text-muted-foreground">
                                {session.status === 'cancelled'
                                    ? t('This session was cancelled.')
                                    : t('This session has ended.')}
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

LiveShow.layout = {
    breadcrumbs: [{ title: 'My live sessions', href: index() }],
};
