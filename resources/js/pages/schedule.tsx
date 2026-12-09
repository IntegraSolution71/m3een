import { Head, Link } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { attendanceTone } from '@/components/people/student-record';
import type { AttendanceStatus } from '@/components/people/student-record';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/course';
import { formatDateTime, formatTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { schedule } from '@/routes';
import { edit as attendance } from '@/routes/manage/classes/attendance';

type Session = {
    id: string;
    class_id: string;
    class: string;
    title: string | null;
    starts_at: string;
    ends_at: string;
    location: string | null;
    status: string;
};

type Props = {
    teaching: Session[];
    studying: Session[];
    attendance: {
        id: string;
        status: AttendanceStatus;
        class: string;
        starts_at: string;
    }[];
};

/** Upcoming sessions for the next four weeks: those one teaches and those one attends. */
export default function Schedule({
    teaching,
    studying,
    attendance: records,
}: Props) {
    const { t, locale } = useTrans();

    const list = (sessions: Session[], teacher: boolean) =>
        sessions.length === 0 ? (
            <p className="text-sm text-muted-foreground">
                {t('No sessions in the next four weeks.')}
            </p>
        ) : (
            <ul className="grid gap-2">
                {sessions.map((s) => (
                    <li
                        key={s.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                    >
                        <span
                            className={
                                s.status === 'cancelled'
                                    ? 'text-muted-foreground line-through'
                                    : ''
                            }
                        >
                            <span className="font-medium">
                                {formatDateTime(s.starts_at, locale)}
                            </span>
                            {' – '}
                            {formatTime(s.ends_at, locale)}
                            <span className="ms-2">{s.class}</span>
                            {s.title && (
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {s.title}
                                </span>
                            )}
                            {s.location && (
                                <span className="ms-2 text-xs text-muted-foreground">
                                    {s.location}
                                </span>
                            )}
                        </span>
                        {s.status === 'cancelled' ? (
                            <Badge variant="outline">{t('Cancelled')}</Badge>
                        ) : (
                            teacher && (
                                <Link
                                    href={attendance({
                                        class: s.class_id,
                                        session: s.id,
                                    })}
                                    className="text-sm underline"
                                >
                                    {t('Attendance')}
                                </Link>
                            )
                        )}
                    </li>
                ))}
            </ul>
        );

    return (
        <>
            <Head title={t('My schedule')} />
            <div className="grid max-w-4xl gap-4 p-4">
                <h1 className="flex items-center gap-2 text-xl font-semibold">
                    <CalendarDays className="size-5" />
                    {t('My schedule')}
                </h1>
                {teaching.length === 0 &&
                studying.length === 0 &&
                records.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t('No sessions in the next four weeks.')}
                    </p>
                ) : (
                    <>
                        {teaching.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Teaching')}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {list(teaching, true)}
                                </CardContent>
                            </Card>
                        )}
                        {(studying.length > 0 || records.length > 0) && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('My classes')}</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4">
                                    {list(studying, false)}
                                    {records.length > 0 && (
                                        <div className="grid gap-2">
                                            <h3 className="text-sm font-medium">
                                                {t('My attendance')}
                                            </h3>
                                            <ul className="grid gap-1 text-sm">
                                                {records.map((r) => (
                                                    <li
                                                        key={r.id}
                                                        className="flex items-center justify-between gap-2"
                                                    >
                                                        <span>
                                                            {r.class}
                                                            <span className="ms-2 text-xs text-muted-foreground">
                                                                {formatDate(
                                                                    r.starts_at,
                                                                    locale,
                                                                )}
                                                            </span>
                                                        </span>
                                                        <span
                                                            className={`rounded px-2 py-0.5 text-xs ${attendanceTone[r.status]}`}
                                                        >
                                                            {t(
                                                                `attendance_status.${r.status}`,
                                                            )}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

Schedule.layout = {
    breadcrumbs: [{ title: 'My schedule', href: schedule() }],
};
