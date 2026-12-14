import { Form, Head, Link, router } from '@inertiajs/react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { Section, Status, When } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { show as showAcademy } from '@/routes/admin/academies';
import { reply, update } from '@/routes/admin/academies/tickets';
import { index } from '@/routes/admin/tickets';

type Props = {
    academy: { id: string; name: string; slug: string; type: string };
    ticket: {
        id: string;
        number: string;
        subject: string;
        category: string;
        priority: string;
        status: string;
        assigned_staff_id: string | null;
        opener: { name: string; email: string } | null;
        created_at: string;
    };
    messages: {
        id: string;
        side: 'academy' | 'staff';
        internal: boolean;
        body: string;
        author: string | null;
        at: string;
    }[];
    staff: Record<string, string>;
};

/** One ticket, answered by M3een staff inside the academy's own scope. */
export default function TicketShow({
    academy,
    ticket,
    messages,
    staff,
}: Props) {
    const { t } = useTrans();
    const change = (data: Record<string, string | boolean | null>) =>
        router.put(update.url([academy.id, ticket.id]), data, {
            preserveScroll: true,
        });

    return (
        <>
            <Head title={ticket.number} />
            <div className="grid max-w-4xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">{ticket.subject}</h1>
                    <Status value={ticket.status} />
                    <Status value={ticket.priority} />
                </div>
                <p className="text-sm text-muted-foreground">
                    <span dir="ltr">{ticket.number}</span> ·{' '}
                    <Link
                        href={showAcademy.url(academy.id)}
                        className="underline"
                    >
                        {academy.name}
                    </Link>{' '}
                    · {ticket.opener?.name}{' '}
                    <span dir="ltr">{ticket.opener?.email}</span> ·{' '}
                    <When at={ticket.created_at} />
                </p>

                <div className="flex flex-wrap gap-2">
                    <select
                        className={`${selectClass} max-w-40`}
                        value={ticket.priority}
                        onChange={(e) => change({ priority: e.target.value })}
                        aria-label={t('Priority')}
                    >
                        {['low', 'normal', 'high', 'urgent'].map((p) => (
                            <option key={p} value={p}>
                                {t(`status.${p}`)}
                            </option>
                        ))}
                    </select>
                    <select
                        className={`${selectClass} max-w-48`}
                        value={ticket.category}
                        onChange={(e) => change({ category: e.target.value })}
                        aria-label={t('Category')}
                    >
                        {[
                            'billing',
                            'technical',
                            'domains',
                            'payments',
                            'account',
                            'other',
                        ].map((c) => (
                            <option key={c} value={c}>
                                {t(`ticket.category.${c}`)}
                            </option>
                        ))}
                    </select>
                    <select
                        className={`${selectClass} max-w-56`}
                        value={ticket.assigned_staff_id ?? ''}
                        onChange={(e) =>
                            change({
                                assigned_staff_id: e.target.value || null,
                            })
                        }
                        aria-label={t('Assigned to')}
                    >
                        <option value="">{t('Nobody')}</option>
                        {Object.entries(staff).map(([id, name]) => (
                            <option key={id} value={id}>
                                {name}
                            </option>
                        ))}
                    </select>
                    <Button
                        variant="outline"
                        onClick={() =>
                            change({ closed: ticket.status !== 'closed' })
                        }
                    >
                        {t(
                            ticket.status === 'closed'
                                ? 'Reopen'
                                : 'Close ticket',
                        )}
                    </Button>
                </div>

                <div className="grid gap-3">
                    {messages.map((m) => (
                        <div
                            key={m.id}
                            className={`rounded-md border p-3 text-sm ${m.internal ? 'border-amber-300 bg-amber-50 dark:bg-amber-950' : m.side === 'staff' ? 'bg-muted' : ''}`}
                        >
                            <div className="mb-1 text-xs text-muted-foreground">
                                {m.author ?? '—'} ·{' '}
                                {t(
                                    m.side === 'staff'
                                        ? 'M3een support'
                                        : 'Academy',
                                )}
                                {m.internal && ` · ${t('Internal note')}`} ·{' '}
                                <When at={m.at} />
                            </div>
                            <p className="whitespace-pre-wrap">{m.body}</p>
                        </div>
                    ))}
                </div>

                <Section title={t('Reply')}>
                    <Form
                        {...reply.form([academy.id, ticket.id])}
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
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="internal"
                                        value="1"
                                    />
                                    {t(
                                        'Internal note (the academy does not see it)',
                                    )}
                                </label>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="justify-self-start"
                                >
                                    {t('Send')}
                                </Button>
                            </>
                        )}
                    </Form>
                </Section>
            </div>
        </>
    );
}

TicketShow.layout = {
    breadcrumbs: [{ title: 'Support tickets', href: index() }],
};
