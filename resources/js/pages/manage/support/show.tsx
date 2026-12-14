import { Form, Head, router } from '@inertiajs/react';
import { Field, textareaClass } from '@/components/academy/field';
import { Section, Status, When } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { close, index, reply } from '@/routes/manage/support';

type Props = {
    ticket: {
        id: string;
        number: string;
        subject: string;
        category: string;
        priority: string;
        status: string;
        created_at: string;
    };
    messages: {
        id: string;
        side: 'academy' | 'staff';
        body: string;
        author: string | null;
        at: string;
    }[];
};

/** One ticket, as the academy sees it. */
export default function SupportShow({ ticket, messages }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={ticket.number} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">{ticket.subject}</h1>
                    <Status value={ticket.status} />
                </div>
                <p className="text-sm text-muted-foreground">
                    <span dir="ltr">{ticket.number}</span> ·{' '}
                    {t(`ticket.category.${ticket.category}`)} ·{' '}
                    <When at={ticket.created_at} />
                </p>
                <div className="grid gap-3">
                    {messages.map((m) => (
                        <div
                            key={m.id}
                            className={`rounded-md border p-3 text-sm ${m.side === 'staff' ? 'bg-muted' : ''}`}
                        >
                            <div className="mb-1 text-xs text-muted-foreground">
                                {m.side === 'staff'
                                    ? t('M3een support')
                                    : m.author}{' '}
                                · <When at={m.at} />
                            </div>
                            <p className="whitespace-pre-wrap">{m.body}</p>
                        </div>
                    ))}
                </div>
                <Section title={t('Reply')}>
                    <Form
                        {...reply.form(ticket.id)}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="grid gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    id="body"
                                    label={t('Message')}
                                    error={errors.body}
                                >
                                    <textarea
                                        id="body"
                                        name="body"
                                        className={textareaClass}
                                        required
                                    />
                                </Field>
                                <div className="flex gap-2">
                                    <Button type="submit" disabled={processing}>
                                        {t('Send')}
                                    </Button>
                                    {ticket.status !== 'closed' && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    close.url(ticket.id),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t('Close ticket')}
                                        </Button>
                                    )}
                                </div>
                            </>
                        )}
                    </Form>
                </Section>
            </div>
        </>
    );
}

SupportShow.layout = {
    breadcrumbs: [{ title: 'M3een support', href: index() }],
};
