import { Form, Head, Link } from '@inertiajs/react';
import { Plus, Video } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Field, selectClass } from '@/components/academy/field';
import { LiveSessionFields } from '@/components/live/session-fields';
import { LiveStatusBadge } from '@/components/live/status-badge';
import type { LiveRow } from '@/components/live/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime, fromLocalInput } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { edit as integrations } from '@/routes/manage/integrations';
import { index, show, store } from '@/routes/manage/live';

type Props = {
    sessions: LiveRow[];
    show: 'upcoming' | 'past';
    canCreate: boolean;
    zoomReady: boolean;
    courses: { id: string; title: string }[];
    classes: { id: string; name: string; course_id: string | null }[];
    classSessions: {
        id: string;
        class_group_id: string;
        title: string | null;
        starts_at: string;
        minutes: number;
    }[];
};

/** Live sessions the person runs or oversees, and scheduling a new one. */
export default function LiveSessions(props: Props) {
    const { t, locale } = useTrans();
    const [adding, setAdding] = useState(false);
    const [audience, setAudience] = useState<'course' | 'class'>(
        props.classes.length > 0 && props.courses.length === 0
            ? 'class'
            : 'course',
    );
    const [provider, setProvider] = useState<'zoom' | 'link'>(
        props.zoomReady ? 'zoom' : 'link',
    );
    const [classId, setClassId] = useState('');
    const meetings = useMemo(
        () => props.classSessions.filter((s) => s.class_group_id === classId),
        [props.classSessions, classId],
    );

    return (
        <>
            <Head title={t('Live sessions')} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">
                        {t('Live sessions')}
                    </h1>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link
                                href={index({
                                    query: {
                                        show:
                                            props.show === 'past'
                                                ? 'upcoming'
                                                : 'past',
                                    },
                                })}
                            >
                                {props.show === 'past'
                                    ? t('Upcoming')
                                    : t('Past sessions')}
                            </Link>
                        </Button>
                        {props.canCreate && (
                            <Button
                                onClick={() => setAdding((a) => !a)}
                                variant={adding ? 'outline' : 'default'}
                            >
                                <Plus className="size-4" />
                                {t('Schedule a session')}
                            </Button>
                        )}
                    </div>
                </div>

                {adding && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Schedule a session')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {!props.zoomReady && (
                                <p className="mb-3 rounded-md bg-muted p-3 text-sm">
                                    {t(
                                        'Zoom is not connected, so sessions use a meeting link you paste.',
                                    )}{' '}
                                    <Link
                                        href={integrations()}
                                        className="underline"
                                    >
                                        {t('Connect Zoom')}
                                    </Link>
                                </p>
                            )}
                            <Form
                                {...store.form()}
                                transform={(data) => ({
                                    ...data,
                                    starts_at: fromLocalInput(data.starts_at),
                                })}
                                className="grid gap-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <Field
                                                id="audience"
                                                label={t('For')}
                                                error={errors.audience}
                                            >
                                                <select
                                                    id="audience"
                                                    name="audience"
                                                    value={audience}
                                                    onChange={(e) =>
                                                        setAudience(
                                                            e.target.value as
                                                                | 'course'
                                                                | 'class',
                                                        )
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="course">
                                                        {t(
                                                            'A course’s students',
                                                        )}
                                                    </option>
                                                    <option value="class">
                                                        {t(
                                                            'A class’s students',
                                                        )}
                                                    </option>
                                                </select>
                                            </Field>
                                            {audience === 'course' ? (
                                                <Field
                                                    id="course_id"
                                                    label={t('Course')}
                                                    error={errors.course_id}
                                                >
                                                    <select
                                                        id="course_id"
                                                        name="course_id"
                                                        className={selectClass}
                                                        required
                                                    >
                                                        <option value="">
                                                            —
                                                        </option>
                                                        {props.courses.map(
                                                            (c) => (
                                                                <option
                                                                    key={c.id}
                                                                    value={c.id}
                                                                >
                                                                    {c.title}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </Field>
                                            ) : (
                                                <Field
                                                    id="class_group_id"
                                                    label={t('Class')}
                                                    error={
                                                        errors.class_group_id
                                                    }
                                                >
                                                    <select
                                                        id="class_group_id"
                                                        name="class_group_id"
                                                        className={selectClass}
                                                        value={classId}
                                                        onChange={(e) =>
                                                            setClassId(
                                                                e.target.value,
                                                            )
                                                        }
                                                        required
                                                    >
                                                        <option value="">
                                                            —
                                                        </option>
                                                        {props.classes.map(
                                                            (c) => (
                                                                <option
                                                                    key={c.id}
                                                                    value={c.id}
                                                                >
                                                                    {c.name}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </Field>
                                            )}
                                            <Field
                                                id="provider"
                                                label={t('Meeting')}
                                                error={errors.provider}
                                            >
                                                <select
                                                    id="provider"
                                                    name="provider"
                                                    value={provider}
                                                    onChange={(e) =>
                                                        setProvider(
                                                            e.target.value as
                                                                | 'zoom'
                                                                | 'link',
                                                        )
                                                    }
                                                    className={selectClass}
                                                >
                                                    {props.zoomReady && (
                                                        <option value="zoom">
                                                            {t(
                                                                'Zoom (created for you)',
                                                            )}
                                                        </option>
                                                    )}
                                                    <option value="link">
                                                        {t('A meeting link')}
                                                    </option>
                                                </select>
                                            </Field>
                                        </div>
                                        {audience === 'class' &&
                                            meetings.length > 0 && (
                                                <Field
                                                    id="class_session_id"
                                                    label={t(
                                                        'Class meeting (optional)',
                                                    )}
                                                    error={
                                                        errors.class_session_id
                                                    }
                                                    hint={t(
                                                        'Attendance for that meeting is filled in from Zoom when the session ends.',
                                                    )}
                                                >
                                                    <select
                                                        id="class_session_id"
                                                        name="class_session_id"
                                                        className={selectClass}
                                                    >
                                                        <option value="">
                                                            —
                                                        </option>
                                                        {meetings.map((m) => (
                                                            <option
                                                                key={m.id}
                                                                value={m.id}
                                                            >
                                                                {formatDateTime(
                                                                    m.starts_at,
                                                                    locale,
                                                                )}
                                                                {m.title
                                                                    ? ` · ${m.title}`
                                                                    : ''}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </Field>
                                            )}
                                        <LiveSessionFields
                                            errors={errors}
                                            provider={provider}
                                        />
                                        <div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Schedule')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}

                {props.sessions.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <Video className="size-10" />
                        <p>
                            {props.show === 'past'
                                ? t('No past sessions.')
                                : t('No upcoming live sessions.')}
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-2">
                        {props.sessions.map((s) => (
                            <Link
                                key={s.id}
                                href={show(s.id)}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-card p-4 hover:border-[var(--brand-primary)]"
                            >
                                <span className="grid gap-0.5">
                                    <span className="font-semibold">
                                        {s.title}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {[s.course, s.class, s.host]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                                <span className="flex items-center gap-2 text-sm">
                                    {formatDateTime(s.starts_at, locale)}
                                    <LiveStatusBadge status={s.status} />
                                </span>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

LiveSessions.layout = {
    breadcrumbs: [{ title: 'Live sessions', href: index() }],
};
