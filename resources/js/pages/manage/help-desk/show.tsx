import { Head, Link, router, useForm } from '@inertiajs/react';
import { selectClass, textareaClass } from '@/components/academy/field';
import { HELP_CATEGORIES } from '@/components/academy/site/contact-form';
import type { HelpMessage, HelpStatus } from '@/components/help/conversation';
import { HelpMessages, HelpStatusBadge } from '@/components/help/conversation';
import InputError from '@/components/input-error';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index, reply, update } from '@/routes/manage/help-desk';

type Props = {
    request: {
        id: string;
        reference: string;
        name: string;
        email: string;
        phone: string | null;
        subject: string;
        category: keyof typeof HELP_CATEGORIES;
        status: HelpStatus;
        assigned_to: string | null;
        is_member: boolean;
        created_at: string;
    };
    messages: HelpMessage[];
    staff: { id: string; name: string }[];
};

/** One help request: the conversation, a reply or note, and its handling. */
export default function HelpDeskRequest({ request, messages, staff }: Props) {
    const { t, locale } = useTrans();
    const change = (data: Record<string, string | null>) =>
        router.put(update.url(request.id), data, { preserveScroll: true });
    const form = useForm({ body: '', internal: false });
    const send = (internal: boolean) => {
        form.transform((data) => ({ ...data, internal }));
        form.post(reply.url(request.id), {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    };

    return (
        <>
            <Head title={request.subject} />
            <div className="grid max-w-5xl gap-4 p-4 lg:grid-cols-[1fr_18rem]">
                <div className="grid content-start gap-4">
                    <Link
                        href={index.url()}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        {t('Help desk')}
                    </Link>
                    <div className="grid gap-1">
                        <h1 className="text-xl font-semibold">
                            {request.subject}
                        </h1>
                        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <span>{request.reference}</span>
                            <span>
                                · {t(HELP_CATEGORIES[request.category])}
                            </span>
                            <HelpStatusBadge
                                status={request.status}
                                staffView
                            />
                        </div>
                    </div>
                    <HelpMessages
                        messages={messages}
                        ownName={request.name}
                        staffView
                    />
                    <form
                        onSubmit={(e) => e.preventDefault()}
                        className="grid gap-2"
                    >
                        <label
                            htmlFor="staff-reply"
                            className="text-sm font-medium"
                        >
                            {t('Reply')}
                        </label>
                        <textarea
                            id="staff-reply"
                            name="body"
                            required
                            maxLength={5000}
                            rows={5}
                            value={form.data.body}
                            onChange={(e) =>
                                form.setData('body', e.target.value)
                            }
                            className={textareaClass}
                        />
                        <InputError message={form.errors.body} />
                        <StatusNote
                            messages={{
                                'help-reply-sent':
                                    'Your reply was e-mailed to the sender.',
                                'help-note-added':
                                    'Internal note saved. The sender does not see it.',
                                'help-request-updated': 'Saved.',
                            }}
                        />
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                onClick={() => send(false)}
                                disabled={form.processing || !form.data.body}
                                data-test="staff-reply-send"
                            >
                                {t('Send reply')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => send(true)}
                                disabled={form.processing || !form.data.body}
                                data-test="staff-note-add"
                            >
                                {t('Add internal note')}
                            </Button>
                        </div>
                    </form>
                </div>
                <Card className="content-start">
                    <CardContent className="grid gap-4 text-sm">
                        <div className="grid gap-1">
                            <span className="text-muted-foreground">
                                {t('From')}
                            </span>
                            <span className="font-semibold">
                                {request.name}
                            </span>
                            <a
                                href={`mailto:${request.email}`}
                                dir="ltr"
                                className="break-all hover:underline"
                            >
                                {request.email}
                            </a>
                            {request.phone && (
                                <span dir="ltr">{request.phone}</span>
                            )}
                            {request.is_member && (
                                <div>
                                    <Badge variant="secondary">
                                        {t('Signed-in member')}
                                    </Badge>
                                </div>
                            )}
                            <span className="text-xs text-muted-foreground">
                                {formatDateTime(request.created_at, locale)}
                            </span>
                        </div>
                        <label className="grid gap-1">
                            <span className="text-muted-foreground">
                                {t('Assigned to')}
                            </span>
                            <select
                                value={request.assigned_to ?? ''}
                                onChange={(e) =>
                                    change({
                                        assigned_to: e.target.value || null,
                                    })
                                }
                                className={selectClass}
                                data-test="help-assignee"
                            >
                                <option value="">{t('Not assigned')}</option>
                                {staff.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {request.status === 'closed' ? (
                            <Button
                                variant="outline"
                                onClick={() => change({ status: 'open' })}
                            >
                                {t('Reopen')}
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                onClick={() => change({ status: 'closed' })}
                                data-test="help-close"
                            >
                                {t('Close')}
                            </Button>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
