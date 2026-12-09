import { Form, Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Copy, RefreshCw, Unplug, XCircle } from 'lucide-react';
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
import { useClipboard } from '@/hooks/use-clipboard';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { edit } from '@/routes/manage/integrations';
import { check, destroy, update } from '@/routes/manage/integrations/zoom';

type Props = {
    zoom: {
        id: string;
        status: 'pending' | 'active' | 'failed';
        account_id: string | null;
        client_id: string | null;
        has_webhook_secret: boolean;
        external_account_email: string | null;
        last_error: string | null;
        verified_at: string | null;
        webhook_url: string;
    } | null;
};

/** The academy's own Zoom account, for live sessions. */
export default function Integrations({ zoom }: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const [copied, copy] = useClipboard();

    return (
        <>
            <Head title={t('Integrations')} />
            <div className="grid max-w-2xl gap-4 p-4">
                {flash.status === 'zoom-connected' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('Zoom is connected.')}
                    </p>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>Zoom</CardTitle>
                        <CardDescription>
                            {t(
                                'Live sessions are created on your own Zoom account, with your licence and recording settings. Create a Server-to-Server OAuth app in the Zoom App Marketplace and paste its details here.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {zoom && (
                            <div
                                className="flex items-start gap-2 rounded-md bg-muted p-3 text-sm"
                                data-test="zoom-status"
                            >
                                {zoom.status === 'active' ? (
                                    <CheckCircle2 className="mt-0.5 size-4 text-green-600" />
                                ) : (
                                    <XCircle className="mt-0.5 size-4 text-red-600" />
                                )}
                                <div className="grid gap-1">
                                    <span>
                                        {zoom.status !== 'active'
                                            ? t('Not working')
                                            : zoom.external_account_email
                                              ? t('Connected to :email', {
                                                    email: zoom.external_account_email,
                                                })
                                              : t('Connected')}
                                    </span>
                                    {zoom.last_error && (
                                        <span className="text-red-700 dark:text-red-300">
                                            {zoom.last_error}
                                        </span>
                                    )}
                                    {zoom.verified_at && (
                                        <span className="text-xs text-muted-foreground">
                                            {t('Last checked: :date', {
                                                date: formatDateTime(
                                                    zoom.verified_at,
                                                    locale,
                                                ),
                                            })}
                                        </span>
                                    )}
                                </div>
                            </div>
                        )}
                        <Form
                            {...update.form()}
                            options={{ preserveScroll: true }}
                            className="grid gap-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="account_id"
                                        label={t('Account ID')}
                                        error={errors.account_id}
                                    >
                                        <Input
                                            id="account_id"
                                            name="account_id"
                                            dir="ltr"
                                            autoComplete="off"
                                            defaultValue={
                                                zoom?.account_id ?? ''
                                            }
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="client_id"
                                        label={t('Client ID')}
                                        error={errors.client_id}
                                    >
                                        <Input
                                            id="client_id"
                                            name="client_id"
                                            dir="ltr"
                                            autoComplete="off"
                                            defaultValue={zoom?.client_id ?? ''}
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="client_secret"
                                        label={t('Client secret')}
                                        error={errors.client_secret}
                                        hint={
                                            zoom
                                                ? t(
                                                      'Saved. Leave empty to keep it.',
                                                  )
                                                : undefined
                                        }
                                    >
                                        <Input
                                            id="client_secret"
                                            name="client_secret"
                                            type="password"
                                            dir="ltr"
                                            autoComplete="off"
                                            required={!zoom}
                                        />
                                    </Field>
                                    <Field
                                        id="webhook_secret"
                                        label={t('Webhook secret token')}
                                        error={errors.webhook_secret}
                                        hint={
                                            zoom?.has_webhook_secret
                                                ? t(
                                                      'Saved. Leave empty to keep it.',
                                                  )
                                                : t(
                                                      'From the app’s Feature page. Needed for attendance and recordings.',
                                                  )
                                        }
                                    >
                                        <Input
                                            id="webhook_secret"
                                            name="webhook_secret"
                                            type="password"
                                            dir="ltr"
                                            autoComplete="off"
                                        />
                                    </Field>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Save and test')}
                                        </Button>
                                        {zoom && (
                                            <>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            check.url(),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <RefreshCw className="size-4" />
                                                    {t('Test again')}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="destructive"
                                                    onClick={() => {
                                                        if (
                                                            confirm(
                                                                t(
                                                                    'Disconnect Zoom? Sessions already scheduled keep their links, but cannot be changed from here.',
                                                                ),
                                                            )
                                                        ) {
                                                            router.delete(
                                                                destroy.url(),
                                                            );
                                                        }
                                                    }}
                                                >
                                                    <Unplug className="size-4" />
                                                    {t('Disconnect')}
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                        {zoom && (
                            <div className="grid gap-2 text-sm">
                                <p className="text-muted-foreground">
                                    {t(
                                        'In the Zoom app, turn on Event Subscriptions with this address, and choose: meeting started, meeting ended, participant joined, participant left, and recording completed.',
                                    )}
                                </p>
                                <div className="flex items-center gap-2">
                                    <code
                                        dir="ltr"
                                        className="flex-1 truncate rounded bg-muted px-2 py-1 text-xs"
                                    >
                                        {zoom.webhook_url}
                                    </code>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => copy(zoom.webhook_url)}
                                    >
                                        <Copy className="size-4" />
                                        {copied ? t('Copied') : t('Copy')}
                                    </Button>
                                </div>
                                <p className="text-muted-foreground">
                                    {t(
                                        'The app needs these scopes: meeting:write:meeting:admin, meeting:read:meeting:admin, meeting:update:meeting:admin, meeting:delete:meeting:admin.',
                                    )}
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Integrations.layout = {
    breadcrumbs: [{ title: 'Integrations', href: edit() }],
};
