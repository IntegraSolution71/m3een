import { Form, Head, router, usePage } from '@inertiajs/react';
import { ExternalLink, PlayCircle, Square, XCircle } from 'lucide-react';
import { LiveSessionFields } from '@/components/live/session-fields';
import { LiveStatusBadge } from '@/components/live/status-badge';
import type { LiveRow } from '@/components/live/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime, formatTime, fromLocalInput } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { destroy, end, index, start, update } from '@/routes/manage/live';

type Props = {
    session: LiveRow & {
        provider: 'zoom' | 'link';
        description: string | null;
        join_url: string | null;
        passcode: string | null;
        recording_passcode: string | null;
        class_session: { id: string; title: string | null } | null;
    };
    invitedCount: number;
    attendees: {
        id: string;
        name: string;
        is_member: boolean;
        invited: boolean;
        first_joined_at: string | null;
        last_left_at: string | null;
        minutes: number;
        clicked_join_at: string | null;
    }[];
    canManage: boolean;
};

/** One live session: run it, change it, and see who came. */
export default function LiveSessionShow({
    session,
    invitedCount,
    attendees,
    canManage,
}: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const open = session.status === 'scheduled' || session.status === 'live';

    return (
        <>
            <Head title={session.title} />
            <div className="grid max-w-3xl gap-4 p-4">
                {flash.status === 'live-scheduled' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t(
                            'Scheduled. The invited students have been told, and will be reminded an hour before.',
                        )}
                    </p>
                )}
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="grid gap-1">
                        <h1 className="text-xl font-semibold">
                            {session.title}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {[session.course, session.class, session.host]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                        <p className="flex items-center gap-2 text-sm">
                            {formatDateTime(session.starts_at, locale)} ·{' '}
                            {t(':count min', {
                                count: session.duration_minutes,
                            })}
                            <LiveStatusBadge status={session.status} />
                        </p>
                    </div>
                    {canManage && open && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild>
                                <a
                                    href={start.url(session.id)}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <PlayCircle className="size-4" />
                                    {t('Start as host')}
                                </a>
                            </Button>
                            {session.status === 'live' && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.post(end.url(session.id))
                                    }
                                >
                                    <Square className="size-4" />
                                    {t('End session')}
                                </Button>
                            )}
                            <Button
                                variant="destructive"
                                onClick={() => {
                                    if (
                                        confirm(
                                            t(
                                                'Cancel this session? The invited students will be told.',
                                            ),
                                        )
                                    ) {
                                        router.delete(destroy.url(session.id));
                                    }
                                }}
                            >
                                <XCircle className="size-4" />
                                {t('Cancel session')}
                            </Button>
                        </div>
                    )}
                </div>

                <Card>
                    <CardContent className="grid gap-2 pt-6 text-sm">
                        <p>
                            {session.provider === 'zoom'
                                ? t('Zoom meeting on the academy account')
                                : t('Meeting link')}
                        </p>
                        {session.join_url && (
                            <a
                                href={session.join_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                dir="ltr"
                                className="truncate text-start underline"
                            >
                                {session.join_url}
                            </a>
                        )}
                        {session.passcode && (
                            <p>
                                {t('Passcode')}:{' '}
                                <code dir="ltr">{session.passcode}</code>
                            </p>
                        )}
                        {session.class_session && (
                            <p>
                                {t(
                                    'Attendance for the class meeting is filled in from Zoom when the session ends; marks made by hand are kept.',
                                )}
                            </p>
                        )}
                        {session.recording_url && (
                            <p className="flex flex-wrap items-center gap-2">
                                <a
                                    href={session.recording_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1 underline"
                                >
                                    <ExternalLink className="size-4" />
                                    {t('Recording')}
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
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            {t('Attendance (:came of :invited)', {
                                came: attendees.filter(
                                    (a) => a.invited && a.first_joined_at,
                                ).length,
                                invited: invitedCount,
                            })}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {attendees.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No one has joined yet.')}
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground">
                                    <tr>
                                        <th className="py-1 text-start">
                                            {t('Name')}
                                        </th>
                                        <th className="py-1 text-start">
                                            {t('Joined')}
                                        </th>
                                        <th className="py-1 text-start">
                                            {t('Minutes')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {attendees.map((a) => (
                                        <tr key={a.id} className="border-t">
                                            <td className="py-1">
                                                {a.name}
                                                {!a.invited && (
                                                    <span className="ms-1 text-xs text-muted-foreground">
                                                        ({t('not invited')})
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-1">
                                                {a.first_joined_at
                                                    ? formatTime(
                                                          a.first_joined_at,
                                                          locale,
                                                      )
                                                    : a.clicked_join_at
                                                      ? t('Clicked join')
                                                      : '-'}
                                            </td>
                                            <td className="py-1 tabular-nums">
                                                {a.minutes}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                {canManage && open && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Change')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...update.form(session.id)}
                                options={{ preserveScroll: true }}
                                transform={(data) => ({
                                    ...data,
                                    starts_at: fromLocalInput(data.starts_at),
                                })}
                                className="grid gap-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <LiveSessionFields
                                            values={session}
                                            errors={errors}
                                            provider={session.provider}
                                        />
                                        <div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Save')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

LiveSessionShow.layout = {
    breadcrumbs: [{ title: 'Live sessions', href: index() }],
};
