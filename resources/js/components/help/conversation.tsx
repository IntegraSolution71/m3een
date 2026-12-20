import { Form } from '@inertiajs/react';
import { textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';

export type HelpStatus = 'open' | 'answered' | 'closed';

export type HelpMessage = {
    id: string;
    by_staff: boolean;
    internal?: boolean;
    author?: string | null;
    body: string;
    created_at: string;
};

export const HELP_STATUS_LABELS: Record<HelpStatus, string> = {
    open: 'Waiting for the academy',
    answered: 'Answered',
    closed: 'Closed',
};

export function HelpStatusBadge({
    status,
    staffView = false,
}: {
    status: HelpStatus;
    staffView?: boolean;
}) {
    const { t } = useTrans();
    const label =
        staffView && status === 'open'
            ? 'Waiting for a reply'
            : HELP_STATUS_LABELS[status];

    return (
        <Badge variant={status === 'open' ? 'default' : 'secondary'}>
            {t(label)}
        </Badge>
    );
}

/** The messages of a help request, oldest first. */
export function HelpMessages({
    messages,
    ownName,
    staffView = false,
}: {
    messages: HelpMessage[];
    ownName: string;
    staffView?: boolean;
}) {
    const { t, locale } = useTrans();

    return (
        <ol className="grid gap-3">
            {messages.map((m) => {
                const mine = staffView ? m.by_staff : !m.by_staff;

                return (
                    <li
                        key={m.id}
                        data-test="help-message"
                        className={`grid gap-1 rounded-2xl border p-4 ${
                            m.internal
                                ? 'border-dashed border-amber-400 bg-amber-50 dark:bg-amber-950/30'
                                : mine
                                  ? 'bg-card'
                                  : 'bg-brand/5'
                        }`}
                    >
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="font-semibold">
                                {m.by_staff
                                    ? staffView
                                        ? (m.author ?? t('Staff'))
                                        : t('The academy')
                                    : ownName}
                            </span>
                            {m.internal && (
                                <Badge variant="outline">
                                    {t('Internal note')}
                                </Badge>
                            )}
                            <span className="ms-auto text-xs text-muted-foreground">
                                {formatDateTime(m.created_at, locale)}
                            </span>
                        </div>
                        <p className="text-sm whitespace-pre-line">{m.body}</p>
                    </li>
                );
            })}
        </ol>
    );
}

/** The requester's reply box. */
export function HelpReplyForm({ action }: { action: string }) {
    const { t } = useTrans();

    return (
        <Form
            action={action}
            method="post"
            resetOnSuccess
            options={{ preserveScroll: true }}
            className="grid gap-2"
        >
            {({ errors, processing }) => (
                <>
                    <label htmlFor="help-reply" className="text-sm font-medium">
                        {t('Your reply')}
                    </label>
                    <textarea
                        id="help-reply"
                        name="body"
                        required
                        maxLength={5000}
                        rows={4}
                        className={textareaClass}
                    />
                    <InputError message={errors.body} />
                    <StatusNote
                        messages={{
                            'help-reply-sent': 'Your reply was sent.',
                            'help-request-sent':
                                'Thank you. Your message was sent and we will reply by e-mail.',
                        }}
                    />
                    <div>
                        <Button
                            type="submit"
                            disabled={processing}
                            data-test="help-reply-send"
                        >
                            {t('Send reply')}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
