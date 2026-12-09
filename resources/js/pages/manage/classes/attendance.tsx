import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { StatusNote } from '@/components/people/status-note';
import { attendanceTone } from '@/components/people/student-record';
import type { AttendanceStatus } from '@/components/people/student-record';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index, show } from '@/routes/manage/classes';
import { update } from '@/routes/manage/classes/attendance';

type Mark = {
    membership_id: string;
    name: string;
    status: AttendanceStatus | null;
    note: string | null;
};

type Props = {
    classGroup: { id: string; name: string };
    session: {
        id: string;
        title: string | null;
        starts_at: string;
        ends_at: string;
        location: string | null;
        status: string;
    };
    canManage: boolean;
    students: Mark[];
    statuses: AttendanceStatus[];
};

/** The attendance sheet of one session. */
export default function Attendance({
    classGroup,
    session,
    canManage,
    students,
    statuses,
}: Props) {
    const { t, locale } = useTrans();
    const [marks, setMarks] = useState<Mark[]>(students);
    const [saving, setSaving] = useState(false);
    const set = (id: string, patch: Partial<Mark>) =>
        setMarks((all) =>
            all.map((m) => (m.membership_id === id ? { ...m, ...patch } : m)),
        );

    return (
        <>
            <Head title={`${t('Attendance')} - ${classGroup.name}`} />
            <div className="grid max-w-4xl gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold">
                        <Link
                            href={show(classGroup.id)}
                            className="hover:underline"
                        >
                            {classGroup.name}
                        </Link>
                        {' · '}
                        {t('Attendance')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {formatDateTime(session.starts_at, locale)} –{' '}
                        {formatTime(session.ends_at, locale)}
                        {session.title && ` · ${session.title}`}
                    </p>
                </div>
                <StatusNote
                    messages={{ 'attendance-saved': 'Attendance saved.' }}
                />

                {marks.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t('Add students to the class first.')}
                    </p>
                ) : (
                    <>
                        {canManage && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setMarks((all) =>
                                            all.map((m) => ({
                                                ...m,
                                                status: m.status ?? 'present',
                                            })),
                                        )
                                    }
                                >
                                    {t('Mark the rest present')}
                                </Button>
                            </div>
                        )}
                        <ul className="grid gap-2">
                            {marks.map((m) => (
                                <li
                                    key={m.membership_id}
                                    className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[1fr_auto] sm:items-center"
                                >
                                    <span className="font-medium">
                                        {m.name}
                                    </span>
                                    <div
                                        role="radiogroup"
                                        aria-label={m.name}
                                        className="flex flex-wrap gap-1"
                                    >
                                        {statuses.map((s) => (
                                            <button
                                                key={s}
                                                type="button"
                                                role="radio"
                                                aria-checked={m.status === s}
                                                disabled={!canManage}
                                                onClick={() =>
                                                    set(m.membership_id, {
                                                        status:
                                                            m.status === s
                                                                ? null
                                                                : s,
                                                    })
                                                }
                                                className={`rounded-md border px-3 py-1 text-sm ${m.status === s ? `${attendanceTone[s]} border-transparent font-medium` : 'bg-background'}`}
                                            >
                                                {t(`attendance_status.${s}`)}
                                            </button>
                                        ))}
                                    </div>
                                    {canManage &&
                                        (m.status === 'late' ||
                                            m.status === 'absent' ||
                                            m.status === 'excused') && (
                                            <Input
                                                value={m.note ?? ''}
                                                onChange={(e) =>
                                                    set(m.membership_id, {
                                                        note: e.target.value,
                                                    })
                                                }
                                                placeholder={t(
                                                    'Note (optional)',
                                                )}
                                                aria-label={t(
                                                    'Note (optional)',
                                                )}
                                                className="sm:col-span-2"
                                            />
                                        )}
                                </li>
                            ))}
                        </ul>
                        {canManage && (
                            <div>
                                <Button
                                    disabled={saving}
                                    onClick={() =>
                                        router.put(
                                            update.url({
                                                class: classGroup.id,
                                                session: session.id,
                                            }),
                                            {
                                                marks: marks.map(
                                                    ({
                                                        membership_id,
                                                        status,
                                                        note,
                                                    }) => ({
                                                        membership_id,
                                                        status,
                                                        note,
                                                    }),
                                                ),
                                            },
                                            {
                                                preserveScroll: true,
                                                onStart: () => setSaving(true),
                                                onFinish: () =>
                                                    setSaving(false),
                                            },
                                        )
                                    }
                                >
                                    {t('Save attendance')}
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

Attendance.layout = {
    breadcrumbs: [{ title: 'Classes', href: index() }],
};
