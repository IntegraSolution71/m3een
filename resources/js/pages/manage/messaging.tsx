import { Form, Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Copy, XCircle } from 'lucide-react';
import { useState } from 'react';
import { Field } from '@/components/academy/field';
import { Cell, Flash, Section, Table, When } from '@/components/admin/ui';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/lib/i18n';
import {
    check,
    destroy,
    enabled,
    index,
    test,
    update,
} from '@/routes/manage/messaging';

type Account = {
    id: string;
    status: 'pending' | 'active' | 'failed';
    is_enabled: boolean;
    label: string | null;
    last_error: string | null;
    verified_at: string | null;
    webhook_url: string;
    settings: Record<string, string | null>;
    account_sid: string | null;
    username: string | null;
    verify_token: string | null;
    has_secret: boolean;
    has_app_secret: boolean;
};

type Props = {
    twilio: Account | null;
    cequens: Account | null;
    smsmisr: Account | null;
    whatsapp: Account | null;
    counts: { channel: string; status: string; count: number }[];
    recent: {
        id: string;
        channel: 'sms' | 'whatsapp';
        member: string | null;
        to: string;
        status: string;
        error: string | null;
        not_before: string | null;
        created_at: string;
    }[];
};

type SmsProvider = 'twilio' | 'cequens' | 'smsmisr';

const SMS_NAMES: Record<SmsProvider, string> = {
    twilio: 'Twilio',
    cequens: 'CEQUENS',
    smsmisr: 'SMS Misr',
};

const flash = {
    'messaging-connected': 'Connected and checked.',
    'messaging-failed': 'Saved, but the check failed. See the error below.',
    'messaging-updated': 'Saved.',
    'messaging-test-sent': 'A test message was sent to your mobile number.',
    'messaging-disconnected': 'Disconnected.',
};

function StatusLine({ account }: { account: Account }) {
    const { t } = useTrans();

    return (
        <div className="flex items-start gap-2 rounded-md bg-muted p-3 text-sm">
            {account.status === 'active' ? (
                <CheckCircle2 className="mt-0.5 size-4 text-green-600" />
            ) : (
                <XCircle className="mt-0.5 size-4 text-red-600" />
            )}
            <div className="grid gap-1">
                <span>
                    {account.status === 'active'
                        ? t('Connected: :name', { name: account.label ?? '' })
                        : t('Not working')}
                    {!account.is_enabled && ` · ${t('Switched off')}`}
                </span>
                {account.last_error && (
                    <span className="text-red-700 dark:text-red-300">
                        {account.last_error}
                    </span>
                )}
            </div>
        </div>
    );
}

function Actions({
    provider,
    account,
}: {
    provider: SmsProvider | 'whatsapp';
    account: Account;
}) {
    const { t } = useTrans();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const opts = { preserveScroll: true };

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    type="button"
                    onClick={() => router.post(check.url(provider), {}, opts)}
                >
                    {t('Check again')}
                </Button>
                <Button
                    variant="outline"
                    type="button"
                    onClick={() => router.post(test.url(provider), {}, opts)}
                >
                    {t('Send me a test')}
                </Button>
                <Button
                    variant="outline"
                    type="button"
                    onClick={() =>
                        router.put(
                            enabled.url(provider),
                            { is_enabled: !account.is_enabled },
                            opts,
                        )
                    }
                >
                    {account.is_enabled ? t('Switch off') : t('Switch on')}
                </Button>
                <Button
                    variant="ghost"
                    type="button"
                    onClick={() => router.delete(destroy.url(provider), opts)}
                >
                    {t('Disconnect')}
                </Button>
            </div>
            <InputError message={errors.test} />
        </div>
    );
}

/** The academy's own SMS (Twilio, CEQUENS or SMS Misr) and WhatsApp (Meta) accounts. */
export default function Messaging({
    twilio,
    cequens,
    smsmisr,
    whatsapp,
    counts,
    recent,
}: Props) {
    const { t } = useTrans();
    const { errors: pageErrors } = usePage().props as {
        errors: Record<string, string>;
    };
    const accounts = { twilio, cequens, smsmisr };
    const connectedSms = (Object.keys(accounts) as SmsProvider[]).find(
        (p) => accounts[p] !== null,
    );
    const [chosenSms, setSmsProvider] = useState<SmsProvider>('cequens');
    const smsProvider = connectedSms ?? chosenSms;
    const smsAccount = connectedSms ? accounts[connectedSms] : null;
    const [copied, copy] = useClipboard();
    const opts = { preserveScroll: true };
    const sum = (channel: string, statuses: string[]) =>
        counts
            .filter((c) => c.channel === channel && statuses.includes(c.status))
            .reduce((s, c) => s + c.count, 0);

    const copyable = (value: string) => (
        <button
            type="button"
            dir="ltr"
            onClick={() => copy(value)}
            className="inline-flex items-center gap-1 rounded bg-muted px-2 py-1 font-mono text-xs break-all"
        >
            <Copy className="size-3 shrink-0" />
            {copied === value ? t('Copied') : value}
        </button>
    );

    return (
        <>
            <Head title={t('SMS and WhatsApp')} />
            <div className="grid max-w-4xl gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('SMS and WhatsApp')}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Messages go from your own accounts and you pay the provider directly. Students and parents receive them only after they turn them on in their notification settings.',
                    )}
                </p>
                <Flash messages={flash} />

                <Section
                    title={t('SMS')}
                    description={t(
                        'Connect one SMS provider. In Egypt, a sender name must be registered with the mobile networks first, through your provider. Marketing SMS (announcements) are held between 9 PM and 9 AM Cairo time and on Fridays and Saturdays.',
                    )}
                >
                    <div className="grid gap-4">
                        {connectedSms ? (
                            <p className="text-sm">
                                {t('Provider: :name', {
                                    name: SMS_NAMES[connectedSms],
                                })}
                            </p>
                        ) : (
                            <div
                                className="flex flex-wrap gap-2"
                                role="radiogroup"
                                aria-label={t('SMS provider')}
                            >
                                {(Object.keys(SMS_NAMES) as SmsProvider[]).map(
                                    (p) => (
                                        <Button
                                            key={p}
                                            type="button"
                                            role="radio"
                                            aria-checked={smsProvider === p}
                                            variant={
                                                smsProvider === p
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() => setSmsProvider(p)}
                                        >
                                            {SMS_NAMES[p]}
                                        </Button>
                                    ),
                                )}
                            </div>
                        )}
                        <InputError message={pageErrors.provider} />
                        {smsAccount && <StatusLine account={smsAccount} />}
                        {smsProvider === 'twilio' && (
                            <Form
                                {...update.form('twilio')}
                                options={opts}
                                className="grid gap-3 md:grid-cols-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="account_sid"
                                            label={t('Account SID')}
                                            error={errors.account_sid}
                                        >
                                            <Input
                                                id="account_sid"
                                                name="account_sid"
                                                dir="ltr"
                                                autoComplete="off"
                                                defaultValue={
                                                    twilio?.account_sid ?? ''
                                                }
                                                required
                                            />
                                        </Field>
                                        <Field
                                            id="auth_token"
                                            label={t('Auth token')}
                                            error={errors.auth_token}
                                            hint={
                                                twilio?.has_secret
                                                    ? t(
                                                          'Saved. Leave empty to keep it.',
                                                      )
                                                    : undefined
                                            }
                                        >
                                            <Input
                                                id="auth_token"
                                                name="auth_token"
                                                type="password"
                                                dir="ltr"
                                                autoComplete="off"
                                                required={!twilio}
                                            />
                                        </Field>
                                        <Field
                                            id="sender"
                                            label={t('Sender name or number')}
                                            error={errors.sender}
                                            hint={t(
                                                'Up to 11 letters and numbers, or a Twilio number like +12025550123.',
                                            )}
                                        >
                                            <Input
                                                id="sender"
                                                name="sender"
                                                dir="ltr"
                                                defaultValue={
                                                    twilio?.settings.sender ??
                                                    ''
                                                }
                                            />
                                        </Field>
                                        <Field
                                            id="messaging_service_sid"
                                            label={t(
                                                'Messaging service SID (optional)',
                                            )}
                                            error={errors.messaging_service_sid}
                                        >
                                            <Input
                                                id="messaging_service_sid"
                                                name="messaging_service_sid"
                                                dir="ltr"
                                                defaultValue={
                                                    twilio?.settings
                                                        .messaging_service_sid ??
                                                    ''
                                                }
                                            />
                                        </Field>
                                        <div className="md:col-span-2">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Save and test')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        )}
                        {smsProvider === 'cequens' && (
                            <Form
                                {...update.form('cequens')}
                                options={opts}
                                className="grid gap-3 md:grid-cols-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="api_token"
                                            label={t('API token')}
                                            error={errors.api_token}
                                            hint={
                                                cequens?.has_secret
                                                    ? t(
                                                          'Saved. Leave empty to keep it.',
                                                      )
                                                    : t(
                                                          'From the CEQUENS console, under API tokens.',
                                                      )
                                            }
                                        >
                                            <Input
                                                id="api_token"
                                                name="api_token"
                                                type="password"
                                                dir="ltr"
                                                autoComplete="off"
                                                required={!cequens}
                                            />
                                        </Field>
                                        <Field
                                            id="sender"
                                            label={t('Sender name')}
                                            error={errors.sender}
                                            hint={t(
                                                'The sender name CEQUENS approved for you, up to 11 characters.',
                                            )}
                                        >
                                            <Input
                                                id="sender"
                                                name="sender"
                                                dir="ltr"
                                                maxLength={11}
                                                defaultValue={
                                                    cequens?.settings.sender ??
                                                    ''
                                                }
                                                required
                                            />
                                        </Field>
                                        <p className="text-sm text-muted-foreground md:col-span-2">
                                            {t(
                                                'CEQUENS has no way to check a token without sending, so use "Send me a test" after saving.',
                                            )}
                                        </p>
                                        <div className="md:col-span-2">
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
                        )}
                        {smsProvider === 'smsmisr' && (
                            <Form
                                {...update.form('smsmisr')}
                                options={opts}
                                className="grid gap-3 md:grid-cols-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="username"
                                            label={t('Username')}
                                            error={errors.username}
                                        >
                                            <Input
                                                id="username"
                                                name="username"
                                                dir="ltr"
                                                autoComplete="off"
                                                defaultValue={
                                                    smsmisr?.username ?? ''
                                                }
                                                required
                                            />
                                        </Field>
                                        <Field
                                            id="password"
                                            label={t('Password')}
                                            error={errors.password}
                                            hint={
                                                smsmisr?.has_secret
                                                    ? t(
                                                          'Saved. Leave empty to keep it.',
                                                      )
                                                    : undefined
                                            }
                                        >
                                            <Input
                                                id="password"
                                                name="password"
                                                type="password"
                                                dir="ltr"
                                                autoComplete="new-password"
                                                required={!smsmisr}
                                            />
                                        </Field>
                                        <Field
                                            id="sender"
                                            label={t('Sender')}
                                            error={errors.sender}
                                            hint={t(
                                                'The sender name or sender token SMS Misr gave you.',
                                            )}
                                        >
                                            <Input
                                                id="sender"
                                                name="sender"
                                                dir="ltr"
                                                defaultValue={
                                                    smsmisr?.settings.sender ??
                                                    ''
                                                }
                                                required
                                            />
                                        </Field>
                                        <Field
                                            id="environment"
                                            label={t('Mode')}
                                            error={errors.environment}
                                        >
                                            <select
                                                id="environment"
                                                name="environment"
                                                defaultValue={String(
                                                    smsmisr?.settings
                                                        .environment ?? '1',
                                                )}
                                                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                                            >
                                                <option value="1">
                                                    {t('Live')}
                                                </option>
                                                <option value="2">
                                                    {t(
                                                        'Test (no real messages)',
                                                    )}
                                                </option>
                                            </select>
                                        </Field>
                                        <div className="md:col-span-2">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Save and test')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        )}
                        {connectedSms && smsAccount && (
                            <Actions
                                provider={connectedSms}
                                account={smsAccount}
                            />
                        )}
                    </div>
                </Section>

                <Section
                    title={t('WhatsApp (Meta Cloud API)')}
                    description={t(
                        'WhatsApp needs a verified Meta business, a WhatsApp number and a message template approved by Meta. The template body must have three values: {{1}} your academy name, {{2}} the notice title and {{3}} its link. Meta charges per delivered template message.',
                    )}
                >
                    <div className="grid gap-4">
                        {whatsapp && <StatusLine account={whatsapp} />}
                        {whatsapp && (
                            <div className="grid gap-2 text-sm">
                                <span>
                                    {t(
                                        'In your Meta app, set the webhook to this address and verify token, and subscribe to "messages":',
                                    )}
                                </span>
                                {copyable(whatsapp.webhook_url)}
                                {whatsapp.verify_token &&
                                    copyable(whatsapp.verify_token)}
                            </div>
                        )}
                        <Form
                            {...update.form('whatsapp')}
                            options={opts}
                            className="grid gap-3 md:grid-cols-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="phone_number_id"
                                        label={t('Phone number ID')}
                                        error={errors.phone_number_id}
                                    >
                                        <Input
                                            id="phone_number_id"
                                            name="phone_number_id"
                                            dir="ltr"
                                            inputMode="numeric"
                                            defaultValue={
                                                whatsapp?.settings
                                                    .phone_number_id ?? ''
                                            }
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="access_token"
                                        label={t('Access token')}
                                        error={errors.access_token}
                                        hint={
                                            whatsapp?.has_secret
                                                ? t(
                                                      'Saved. Leave empty to keep it.',
                                                  )
                                                : t(
                                                      'A permanent system user token.',
                                                  )
                                        }
                                    >
                                        <Input
                                            id="access_token"
                                            name="access_token"
                                            type="password"
                                            dir="ltr"
                                            autoComplete="off"
                                            required={!whatsapp}
                                        />
                                    </Field>
                                    <Field
                                        id="app_secret"
                                        label={t('App secret')}
                                        error={errors.app_secret}
                                        hint={
                                            whatsapp?.has_app_secret
                                                ? t(
                                                      'Saved. Leave empty to keep it.',
                                                  )
                                                : t(
                                                      'Used to check that status updates come from Meta.',
                                                  )
                                        }
                                    >
                                        <Input
                                            id="app_secret"
                                            name="app_secret"
                                            type="password"
                                            dir="ltr"
                                            autoComplete="off"
                                            required={!whatsapp}
                                        />
                                    </Field>
                                    <Field
                                        id="template_name"
                                        label={t('Template name')}
                                        error={errors.template_name}
                                    >
                                        <Input
                                            id="template_name"
                                            name="template_name"
                                            dir="ltr"
                                            defaultValue={
                                                whatsapp?.settings
                                                    .template_name ?? ''
                                            }
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="template_language"
                                        label={t('Template language code')}
                                        error={errors.template_language}
                                    >
                                        <Input
                                            id="template_language"
                                            name="template_language"
                                            dir="ltr"
                                            defaultValue={
                                                whatsapp?.settings
                                                    .template_language ?? 'ar'
                                            }
                                            required
                                        />
                                    </Field>
                                    <div className="md:col-span-2">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Save and test')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                        {whatsapp && (
                            <Actions provider="whatsapp" account={whatsapp} />
                        )}
                    </div>
                </Section>

                <Section
                    title={t('Messages sent')}
                    description={t(
                        'The last 30 days: :sms SMS and :wa WhatsApp messages delivered or read; :failed failed.',
                        {
                            sms: sum('sms', ['delivered', 'read']),
                            wa: sum('whatsapp', ['delivered', 'read']),
                            failed:
                                sum('sms', ['failed']) +
                                sum('whatsapp', ['failed']),
                        },
                    )}
                >
                    <Table
                        headers={[
                            'Sent',
                            'Channel',
                            'To',
                            'Number',
                            'Status',
                            'Note',
                        ]}
                        empty={recent.length === 0}
                    >
                        {recent.map((r) => (
                            <tr key={r.id} className="border-t">
                                <Cell>
                                    <When at={r.created_at} />
                                </Cell>
                                <Cell>
                                    {r.channel === 'sms' ? 'SMS' : 'WhatsApp'}
                                </Cell>
                                <Cell>{r.member ?? '—'}</Cell>
                                <Cell ltr>{r.to}</Cell>
                                <Cell>
                                    <Badge
                                        variant={
                                            r.status === 'failed'
                                                ? 'destructive'
                                                : r.status === 'queued'
                                                  ? 'secondary'
                                                  : 'default'
                                        }
                                    >
                                        {t(`message.${r.status}`)}
                                    </Badge>
                                </Cell>
                                <Cell>
                                    {r.error ??
                                        (r.not_before ? (
                                            <>
                                                {t('Held until')}{' '}
                                                <When at={r.not_before} />
                                            </>
                                        ) : (
                                            ''
                                        ))}
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>
            </div>
        </>
    );
}

Messaging.layout = {
    breadcrumbs: [{ title: 'SMS and WhatsApp', href: index() }],
};
