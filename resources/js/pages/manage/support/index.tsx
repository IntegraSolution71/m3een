import { Form, Head, Link } from '@inertiajs/react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { Cell, Section, Status, Table, When } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { index as supportAccess } from '@/routes/manage/support-access';
import { index, show, store } from '@/routes/manage/support';

type Props = {
    tickets: {
        id: string;
        number: string;
        subject: string;
        category: string;
        priority: string;
        status: string;
        last_message_at: string;
    }[];
    categories: string[];
    priorities: string[];
    supportEmail: string;
    canApproveAccess: boolean;
};

/** The academy's conversations with M3een support. */
export default function SupportIndex({
    tickets,
    categories,
    priorities,
    supportEmail,
    canApproveAccess,
}: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('M3een support')} />
            <div className="grid max-w-4xl gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('M3een support')}</h1>
                <p className="text-sm text-muted-foreground">
                    {t('Write to us here, or by e-mail at')}{' '}
                    <span dir="ltr">{supportEmail}</span>.{' '}
                    {canApproveAccess && (
                        <Link href={supportAccess()} className="underline">
                            {t('Support access to your academy')}
                        </Link>
                    )}
                </p>

                <Table
                    headers={['Ticket', 'Subject', 'Status', 'Last message']}
                    empty={tickets.length === 0}
                >
                    {tickets.map((k) => (
                        <tr key={k.id} className="border-t">
                            <Cell ltr>
                                <Link
                                    href={show.url(k.id)}
                                    className="underline"
                                >
                                    {k.number}
                                </Link>
                            </Cell>
                            <Cell>{k.subject}</Cell>
                            <Cell>
                                <Status value={k.status} />
                            </Cell>
                            <Cell>
                                <When at={k.last_message_at} />
                            </Cell>
                        </tr>
                    ))}
                </Table>

                <Section title={t('New ticket')}>
                    <Form {...store.form()} className="grid gap-3">
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    id="subject"
                                    label={t('Subject')}
                                    error={errors.subject}
                                >
                                    <Input
                                        id="subject"
                                        name="subject"
                                        required
                                        maxLength={200}
                                    />
                                </Field>
                                <div className="flex flex-wrap gap-3">
                                    <Field
                                        id="category"
                                        label={t('Category')}
                                        error={errors.category}
                                    >
                                        <select
                                            id="category"
                                            name="category"
                                            className={selectClass}
                                            defaultValue="technical"
                                        >
                                            {categories.map((c) => (
                                                <option key={c} value={c}>
                                                    {t(`ticket.category.${c}`)}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field
                                        id="priority"
                                        label={t('Priority')}
                                        error={errors.priority}
                                    >
                                        <select
                                            id="priority"
                                            name="priority"
                                            className={selectClass}
                                            defaultValue="normal"
                                        >
                                            {priorities.map((p) => (
                                                <option key={p} value={p}>
                                                    {t(`status.${p}`)}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </div>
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

SupportIndex.layout = {
    breadcrumbs: [{ title: 'M3een support', href: index() }],
};
