import { Form, Head, router, usePage } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { Field } from '@/components/academy/field';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { edit, test, update } from '@/routes/manage/email';

type Props = {
    settings: { email_from_name: string | null; email_reply_to: string | null };
    preview: { from: string; replyTo: string | null };
    canManage: boolean;
};

/** Who academy emails come from, and where replies go. */
export default function EmailIdentity({ settings, preview, canManage }: Props) {
    const { t } = useTrans();
    const { flash } = usePage().props;

    return (
        <>
            <Head title={t('Email')} />
            <div className="grid max-w-2xl gap-4 p-4">
                {flash.status === 'email-test-sent' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('A test email is on its way to you.')}
                    </p>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>{t('Email identity')}</CardTitle>
                        <CardDescription>
                            {t(
                                'Emails to your students show your academy name as the sender. Replies go to your address.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <dl className="grid gap-1 rounded-md bg-muted p-3 text-sm">
                            <dt className="text-muted-foreground">
                                {t('From')}
                            </dt>
                            <dd
                                dir="ltr"
                                className="text-start"
                                data-test="from"
                            >
                                {preview.from}
                            </dd>
                            <dt className="text-muted-foreground">
                                {t('Replies go to')}
                            </dt>
                            <dd dir="ltr" className="text-start">
                                {preview.replyTo ?? '-'}
                            </dd>
                        </dl>
                        {canManage && (
                            <Form
                                {...update.form()}
                                options={{ preserveScroll: true }}
                                className="grid gap-4"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="email_from_name"
                                            label={t('Sender name')}
                                            error={errors.email_from_name}
                                            hint={t(
                                                'Leave empty to use the academy name.',
                                            )}
                                        >
                                            <Input
                                                id="email_from_name"
                                                name="email_from_name"
                                                defaultValue={
                                                    settings.email_from_name ??
                                                    ''
                                                }
                                                maxLength={120}
                                            />
                                        </Field>
                                        <Field
                                            id="email_reply_to"
                                            label={t('Reply-to address')}
                                            error={errors.email_reply_to}
                                            hint={t(
                                                'Leave empty to use the contact email.',
                                            )}
                                        >
                                            <Input
                                                id="email_reply_to"
                                                name="email_reply_to"
                                                type="email"
                                                dir="ltr"
                                                defaultValue={
                                                    settings.email_reply_to ??
                                                    ''
                                                }
                                            />
                                        </Field>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Save')}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(
                                                        test.url(),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Send className="size-4" />
                                                {t('Send me a test email')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        )}
                    </CardContent>
                </Card>
                <p className="text-xs text-muted-foreground">
                    {t(
                        'Sending from your own domain (for example info@your-academy.com) needs DNS records for SPF and DKIM; it comes with a later release.',
                    )}
                </p>
            </div>
        </>
    );
}

EmailIdentity.layout = {
    breadcrumbs: [{ title: 'Email', href: edit() }],
};
