import { Form, Head, Link, router } from '@inertiajs/react';
import {
    CalendarPlus,
    ClipboardCheck,
    Trash2,
    UserPlus,
    XCircle,
} from 'lucide-react';
import { Field } from '@/components/academy/field';
import { ClassFields } from '@/components/people/class-form';
import type { ClassOptions } from '@/components/people/class-form';
import { StatusNote } from '@/components/people/status-note';
import { attendanceTone } from '@/components/people/student-record';
import type { AttendanceStatus } from '@/components/people/student-record';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { destroy, index, update } from '@/routes/manage/classes';
import { edit as attendance } from '@/routes/manage/classes/attendance';
import {
    destroy as removeMember,
    store as addMember,
} from '@/routes/manage/classes/members';
import { cancel, store as addSession } from '@/routes/manage/classes/sessions';

type Props = ClassOptions & {
    classGroup: {
        id: string;
        name: string;
        course_id: string | null;
        branch_id: string | null;
        teacher_membership_id: string | null;
        location: string | null;
        course: string | null;
        teacher: string | null;
    };
    canManage: boolean;
    members: {
        id: string;
        membership_id: string;
        name: string;
        email: string;
    }[];
    sessions: {
        id: string;
        title: string | null;
        starts_at: string;
        ends_at: string;
        location: string | null;
        status: 'scheduled' | 'cancelled';
        teacher: string | null;
        attendance: Partial<Record<AttendanceStatus, number>>;
    }[];
};

/** A class: its details, students and sessions. */
export default function ClassShow(props: Props) {
    const { t, locale } = useTrans();
    const { classGroup: c, canManage, members, sessions } = props;
    const now = Date.now();
    const upcoming = sessions.filter(
        (s) => new Date(s.ends_at).getTime() >= now,
    );
    const past = sessions
        .filter((s) => new Date(s.ends_at).getTime() < now)
        .reverse();

    const sessionRow = (s: Props['sessions'][number]) => (
        <li
            key={s.id}
            className="flex flex-wrap items-center justify-between gap-2 border-t py-2 text-sm first:border-t-0"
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
                {s.title && ` · ${s.title}`}
                {s.location && (
                    <span className="ms-2 text-xs text-muted-foreground">
                        {s.location}
                    </span>
                )}
            </span>
            <span className="flex flex-wrap items-center gap-1">
                {(
                    Object.entries(s.attendance) as [AttendanceStatus, number][]
                ).map(([status, n]) => (
                    <span
                        key={status}
                        className={`rounded px-2 py-0.5 text-xs ${attendanceTone[status]}`}
                    >
                        {t(`attendance_status.${status}`)} {n}
                    </span>
                ))}
                {s.status === 'cancelled' && (
                    <Badge variant="outline">{t('Cancelled')}</Badge>
                )}
                {s.status === 'scheduled' && (
                    <Button asChild size="sm" variant="outline">
                        <Link href={attendance({ class: c.id, session: s.id })}>
                            <ClipboardCheck className="size-4" />
                            {t('Attendance')}
                        </Link>
                    </Button>
                )}
                {canManage && (
                    <Button
                        size="icon"
                        variant="ghost"
                        aria-label={
                            s.status === 'cancelled'
                                ? t('Restore')
                                : t('Cancel session')
                        }
                        onClick={() =>
                            router.delete(
                                cancel.url({ class: c.id, session: s.id }),
                                { preserveScroll: true },
                            )
                        }
                    >
                        <XCircle className="size-4" />
                    </Button>
                )}
            </span>
        </li>
    );

    return (
        <>
            <Head title={c.name} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">{c.name}</h1>
                        <p className="text-sm text-muted-foreground">
                            {[c.course, c.teacher, c.location]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                    {canManage && (
                        <Button
                            variant="ghost"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        t(
                                            "Delete this class? Attendance already taken stays in students' records.",
                                        ),
                                    )
                                ) {
                                    router.delete(destroy.url(c.id));
                                }
                            }}
                        >
                            <Trash2 className="size-4" />
                            {t('Delete')}
                        </Button>
                    )}
                </div>
                <StatusNote
                    messages={{
                        'class-created': 'Class created.',
                        'class-saved': 'Saved.',
                        'member-added': 'The student was added.',
                        'member-removed': 'The student was removed.',
                        'session-saved': 'Saved.',
                    }}
                />

                <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Sessions')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                {canManage && (
                                    <Form
                                        {...addSession.form(c.id)}
                                        transform={(data) => ({
                                            ...data,
                                            starts_at: data.starts_at
                                                ? new Date(
                                                      String(data.starts_at),
                                                  ).toISOString()
                                                : '',
                                        })}
                                        options={{ preserveScroll: true }}
                                        className="grid items-end gap-3 rounded-lg border border-dashed p-3 sm:grid-cols-2 lg:grid-cols-4"
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <Field
                                                    id="starts_at"
                                                    label={t('Starts')}
                                                    error={errors.starts_at}
                                                >
                                                    <Input
                                                        id="starts_at"
                                                        name="starts_at"
                                                        type="datetime-local"
                                                        required
                                                    />
                                                </Field>
                                                <Field
                                                    id="duration_minutes"
                                                    label={t('Minutes')}
                                                    error={
                                                        errors.duration_minutes
                                                    }
                                                >
                                                    <Input
                                                        id="duration_minutes"
                                                        name="duration_minutes"
                                                        type="number"
                                                        min={5}
                                                        max={720}
                                                        defaultValue={60}
                                                        required
                                                    />
                                                </Field>
                                                <Field
                                                    id="repeat_weeks"
                                                    label={t('Weeks')}
                                                    hint={t(
                                                        '1 for a single session',
                                                    )}
                                                    error={errors.repeat_weeks}
                                                >
                                                    <Input
                                                        id="repeat_weeks"
                                                        name="repeat_weeks"
                                                        type="number"
                                                        min={1}
                                                        max={26}
                                                        defaultValue={1}
                                                    />
                                                </Field>
                                                <Field
                                                    id="session_title"
                                                    label={t(
                                                        'Topic (optional)',
                                                    )}
                                                    error={errors.title}
                                                >
                                                    <Input
                                                        id="session_title"
                                                        name="title"
                                                    />
                                                </Field>
                                                <div className="sm:col-span-2 lg:col-span-4">
                                                    <Button
                                                        type="submit"
                                                        disabled={processing}
                                                    >
                                                        <CalendarPlus className="size-4" />
                                                        {t('Schedule')}
                                                    </Button>
                                                </div>
                                            </>
                                        )}
                                    </Form>
                                )}
                                <div>
                                    <h3 className="mb-1 text-sm font-medium">
                                        {t('Upcoming')}
                                    </h3>
                                    {upcoming.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            {t('No upcoming sessions')}
                                        </p>
                                    ) : (
                                        <ul>{upcoming.map(sessionRow)}</ul>
                                    )}
                                </div>
                                {past.length > 0 && (
                                    <div>
                                        <h3 className="mb-1 text-sm font-medium">
                                            {t('Past sessions')}
                                        </h3>
                                        <ul>{past.map(sessionRow)}</ul>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {canManage && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Details')}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <Form
                                        {...update.form(c.id)}
                                        options={{ preserveScroll: true }}
                                        className="grid gap-3 sm:grid-cols-2"
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <ClassFields
                                                    options={props}
                                                    values={c}
                                                    errors={errors}
                                                />
                                                <div className="sm:col-span-2">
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

                    <Card className="content-start">
                        <CardHeader>
                            <CardTitle>
                                {t('Students')} ({members.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            {canManage && (
                                <Form
                                    {...addMember.form(c.id)}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="flex items-end gap-2"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <div className="flex-1">
                                                <Field
                                                    id="member_email"
                                                    label={t("Student's email")}
                                                    error={errors.email}
                                                >
                                                    <Input
                                                        id="member_email"
                                                        name="email"
                                                        type="email"
                                                        dir="ltr"
                                                        required
                                                    />
                                                </Field>
                                            </div>
                                            <Button
                                                type="submit"
                                                size="icon"
                                                disabled={processing}
                                                aria-label={t('Add')}
                                            >
                                                <UserPlus className="size-4" />
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                            {members.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('No students yet.')}
                                </p>
                            ) : (
                                <ul className="grid gap-1 text-sm">
                                    {members.map((m) => (
                                        <li
                                            key={m.id}
                                            className="flex items-center justify-between gap-2"
                                        >
                                            <span>{m.name}</span>
                                            {canManage && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t('Remove')}
                                                    onClick={() =>
                                                        router.delete(
                                                            removeMember.url({
                                                                class: c.id,
                                                                member: m.id,
                                                            }),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

ClassShow.layout = {
    breadcrumbs: [{ title: 'Classes', href: index() }],
};
