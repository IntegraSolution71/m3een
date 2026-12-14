import { Form, Head, usePage } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index, store } from '@/routes/manage/announcements';

type Audience =
    | 'academy'
    | 'students'
    | 'parents'
    | 'staff'
    | 'course'
    | 'class';

type Props = {
    announcements: {
        id: string;
        title: string;
        audience: Audience;
        target: string | null;
        include_parents: boolean;
        send_email: boolean;
        recipients_count: number;
        author: string | null;
        published_at: string | null;
    }[];
    audiences: Audience[];
    courses: { id: string; title: string }[];
    classes: { id: string; name: string }[];
};

const audienceLabels: Record<Audience, string> = {
    academy: 'Everyone in the academy',
    students: 'All students',
    parents: 'All parents',
    staff: 'All staff',
    course: 'A course’s students',
    class: 'A class’s students',
};

/** Sending announcements, and the ones already sent. */
export default function Announcements(props: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const [audience, setAudience] = useState<Audience>(props.audiences[0]);

    return (
        <>
            <Head title={t('Announcements')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Announcements')}</h1>
                {flash.status === 'announcement-sent' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('Announcement sent.')}
                    </p>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>{t('New announcement')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...store.form()}
                            resetOnSuccess
                            transform={(data) => ({
                                ...data,
                                include_parents: data.include_parents === '1',
                                send_email: data.send_email === '1',
                                send_messages: data.send_messages === '1',
                            })}
                            className="grid gap-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field
                                            id="audience"
                                            label={t('To')}
                                            error={errors.audience}
                                        >
                                            <select
                                                id="audience"
                                                name="audience"
                                                value={audience}
                                                onChange={(e) =>
                                                    setAudience(
                                                        e.target
                                                            .value as Audience,
                                                    )
                                                }
                                                className={selectClass}
                                            >
                                                {props.audiences.map((a) => (
                                                    <option key={a} value={a}>
                                                        {t(audienceLabels[a])}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        {audience === 'course' && (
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
                                                    <option value="">—</option>
                                                    {props.courses.map((c) => (
                                                        <option
                                                            key={c.id}
                                                            value={c.id}
                                                        >
                                                            {c.title}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                        )}
                                        {audience === 'class' && (
                                            <Field
                                                id="class_group_id"
                                                label={t('Class')}
                                                error={errors.class_group_id}
                                            >
                                                <select
                                                    id="class_group_id"
                                                    name="class_group_id"
                                                    className={selectClass}
                                                    required
                                                >
                                                    <option value="">—</option>
                                                    {props.classes.map((c) => (
                                                        <option
                                                            key={c.id}
                                                            value={c.id}
                                                        >
                                                            {c.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                        )}
                                    </div>
                                    <Field
                                        id="title"
                                        label={t('Title')}
                                        error={errors.title}
                                    >
                                        <Input
                                            id="title"
                                            name="title"
                                            maxLength={200}
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="body"
                                        label={t('Message')}
                                        error={errors.body}
                                    >
                                        <textarea
                                            id="body"
                                            name="body"
                                            className={textareaClass}
                                            maxLength={10000}
                                            required
                                        />
                                    </Field>
                                    <div className="flex flex-wrap gap-4 text-sm">
                                        {(audience === 'course' ||
                                            audience === 'class') && (
                                            <label className="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    name="include_parents"
                                                    value="1"
                                                />
                                                {t(
                                                    'Also send to their parents',
                                                )}
                                            </label>
                                        )}
                                        <label className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                name="send_email"
                                                value="1"
                                            />
                                            {t('Also send by email')}
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                name="send_messages"
                                                value="1"
                                            />
                                            {t(
                                                'Also send by SMS / WhatsApp to those who turned it on',
                                            )}
                                        </label>
                                    </div>
                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            <Megaphone className="size-4" />
                                            {t('Send')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                {props.announcements.length > 0 && (
                    <section className="grid gap-2">
                        <h2 className="font-semibold">{t('Sent')}</h2>
                        {props.announcements.map((a) => (
                            <div
                                key={a.id}
                                className="grid gap-0.5 rounded-xl border bg-card p-3 text-sm"
                            >
                                <span className="font-medium">{a.title}</span>
                                <span className="text-muted-foreground">
                                    {t(audienceLabels[a.audience])}
                                    {a.target && `: ${a.target}`} ·{' '}
                                    {t(':count recipients', {
                                        count: a.recipients_count,
                                    })}
                                    {a.author && ` · ${a.author}`}
                                    {a.published_at &&
                                        ` · ${formatDateTime(a.published_at, locale)}`}
                                </span>
                            </div>
                        ))}
                    </section>
                )}
            </div>
        </>
    );
}

Announcements.layout = {
    breadcrumbs: [{ title: 'Announcements', href: index() }],
};
