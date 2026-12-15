import { Form, Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Copy, RefreshCw, Unplug, XCircle } from 'lucide-react';
import { Field, selectClass } from '@/components/academy/field';
import { providerNames } from '@/components/payments/order-status';
import { Badge } from '@/components/ui/badge';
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
import { check, destroy, update } from '@/routes/manage/payments/gateways';

type Provider = {
    provider: 'paymob' | 'fawry' | 'stripe' | 'paypal' | 'manual';
    fields: {
        key: string;
        label: string;
        secret: boolean;
        required: boolean;
        hint?: string;
    }[];
    uses_webhook_secret: boolean;
    account: {
        id: string;
        mode: 'test' | 'live';
        status: 'pending' | 'active' | 'failed';
        is_enabled: boolean;
        label: string | null;
        last_error: string | null;
        verified_at: string | null;
        webhook_url: string;
        has_webhook_secret: boolean;
        currencies: string[];
        values: Record<string, string | null>;
        secrets_set: Record<string, boolean>;
    } | null;
};

type Props = { providers: Provider[]; canManage: boolean };

const descriptions: Record<Provider['provider'], string> = {
    paymob: 'Cards and mobile wallets in Egypt, through your own Paymob account.',
    fawry: 'Cards, wallets and payment at Fawry outlets, through your own Fawry merchant account.',
    stripe: 'International cards, through your own Stripe account (where Stripe accepts your business).',
    paypal: 'PayPal and cards in USD, EUR or GBP, through your own PayPal business account.',
    manual: 'Students send money by InstaPay, mobile wallet (Vodafone Cash, etc.) or bank transfer, then upload the receipt. You approve each receipt after checking the money arrived.',
};

/**
 * The academy's own payment accounts. Students pay the academy directly;
 * M3een never holds the money.
 */
export default function Gateways({ providers, canManage }: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const [copied, copy] = useClipboard();

    return (
        <>
            <Head title={t('Payment gateways')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">
                        {t('Payment gateways')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Connect your own merchant accounts. Students pay your academy directly, into your account; M3een takes no commission and never sees card details.',
                        )}
                    </p>
                </div>
                {flash.status === 'gateway-connected' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('The gateway is connected.')}
                    </p>
                )}
                {flash.status === 'gateway-disabled' && (
                    <p
                        role="status"
                        className="rounded-md bg-muted p-3 text-sm"
                    >
                        {t(
                            'This gateway has orders, so it was switched off instead of removed. Refunds of its orders still work.',
                        )}
                    </p>
                )}
                {providers.map((p) => (
                    <Card key={p.provider} data-test={`gateway-${p.provider}`}>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                {t(providerNames[p.provider])}
                                {p.account && p.provider !== 'manual' && (
                                    <Badge
                                        variant={
                                            p.account.mode === 'live'
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {p.account.mode === 'live'
                                            ? t('Live')
                                            : t('Test mode')}
                                    </Badge>
                                )}
                                {p.account && !p.account.is_enabled && (
                                    <Badge variant="outline">{t('Off')}</Badge>
                                )}
                            </CardTitle>
                            <CardDescription>
                                {t(descriptions[p.provider])}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {p.account && (
                                <div className="flex items-start gap-2 rounded-md bg-muted p-3 text-sm">
                                    {p.account.status === 'active' ? (
                                        <CheckCircle2 className="mt-0.5 size-4 text-green-600" />
                                    ) : (
                                        <XCircle className="mt-0.5 size-4 text-red-600" />
                                    )}
                                    <div className="grid gap-1">
                                        <span>
                                            {p.account.status === 'active'
                                                ? t(
                                                      'Connected. Accepts :currencies.',
                                                      {
                                                          currencies:
                                                              p.account.currencies.join(
                                                                  '، ',
                                                              ),
                                                      },
                                                  )
                                                : t('Not working')}
                                        </span>
                                        {p.account.last_error && (
                                            <span className="text-red-700 dark:text-red-300">
                                                {p.account.last_error}
                                            </span>
                                        )}
                                        {p.account.verified_at && (
                                            <span className="text-xs text-muted-foreground">
                                                {t('Last checked: :date', {
                                                    date: formatDateTime(
                                                        p.account.verified_at,
                                                        locale,
                                                    ),
                                                })}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            )}
                            {p.account && p.provider !== 'manual' && (
                                <div className="grid gap-1 text-sm">
                                    <span className="font-medium">
                                        {t('Webhook address')}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {t(
                                            'Paste this address into your gateway account’s webhook (notification) settings. Payments are confirmed only through it or by asking the gateway directly.',
                                        )}
                                    </span>
                                    <div className="flex items-center gap-2">
                                        <code
                                            dir="ltr"
                                            className="flex-1 truncate rounded bg-muted px-2 py-1 text-xs"
                                        >
                                            {p.account.webhook_url}
                                        </code>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                copy(p.account!.webhook_url)
                                            }
                                        >
                                            <Copy className="size-4" />
                                            {copied === p.account.webhook_url
                                                ? t('Copied')
                                                : t('Copy')}
                                        </Button>
                                    </div>
                                </div>
                            )}
                            {canManage && (
                                <Form
                                    {...update.form(p.provider)}
                                    options={{ preserveScroll: true }}
                                    transform={(data) => ({
                                        ...data,
                                        is_enabled: data.is_enabled === '1',
                                    })}
                                    className="grid gap-4"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <div className="grid gap-3 sm:grid-cols-2">
                                                {p.provider !== 'manual' && (
                                                    <Field
                                                        id={`${p.provider}-mode`}
                                                        label={t('Mode')}
                                                        error={errors.mode}
                                                    >
                                                        <select
                                                            id={`${p.provider}-mode`}
                                                            name="mode"
                                                            defaultValue={
                                                                p.account
                                                                    ?.mode ??
                                                                'test'
                                                            }
                                                            className={
                                                                selectClass
                                                            }
                                                        >
                                                            <option value="test">
                                                                {t(
                                                                    'Test (sandbox, no real money)',
                                                                )}
                                                            </option>
                                                            <option value="live">
                                                                {t(
                                                                    'Live (real payments)',
                                                                )}
                                                            </option>
                                                        </select>
                                                    </Field>
                                                )}
                                                <Field
                                                    id={`${p.provider}-label`}
                                                    label={t(
                                                        'Name shown to you',
                                                    )}
                                                    error={errors.label}
                                                >
                                                    <Input
                                                        id={`${p.provider}-label`}
                                                        name="label"
                                                        defaultValue={
                                                            p.account?.label ??
                                                            ''
                                                        }
                                                    />
                                                </Field>
                                            </div>
                                            {p.fields.map((f) => (
                                                <Field
                                                    key={f.key}
                                                    id={`${p.provider}-${f.key}`}
                                                    label={t(f.label)}
                                                    error={
                                                        errors[
                                                            `credentials.${f.key}`
                                                        ]
                                                    }
                                                    hint={
                                                        f.secret &&
                                                        p.account?.secrets_set[
                                                            f.key
                                                        ]
                                                            ? t(
                                                                  'Saved. Leave empty to keep it.',
                                                              )
                                                            : f.hint
                                                              ? t(f.hint)
                                                              : undefined
                                                    }
                                                >
                                                    <Input
                                                        id={`${p.provider}-${f.key}`}
                                                        name={`credentials[${f.key}]`}
                                                        type={
                                                            f.secret
                                                                ? 'password'
                                                                : 'text'
                                                        }
                                                        dir="ltr"
                                                        autoComplete="off"
                                                        defaultValue={
                                                            f.secret
                                                                ? ''
                                                                : (p.account
                                                                      ?.values[
                                                                      f.key
                                                                  ] ?? '')
                                                        }
                                                    />
                                                </Field>
                                            ))}
                                            {p.uses_webhook_secret && (
                                                <Field
                                                    id={`${p.provider}-webhook_secret`}
                                                    label={t(
                                                        'Webhook signing secret',
                                                    )}
                                                    error={
                                                        errors.webhook_secret
                                                    }
                                                    hint={
                                                        p.account
                                                            ?.has_webhook_secret
                                                            ? t(
                                                                  'Saved. Leave empty to keep it.',
                                                              )
                                                            : t(
                                                                  'From the gateway’s dashboard (Paymob: HMAC secret; Stripe: the endpoint’s whsec_ secret).',
                                                              )
                                                    }
                                                >
                                                    <Input
                                                        id={`${p.provider}-webhook_secret`}
                                                        name="webhook_secret"
                                                        type="password"
                                                        dir="ltr"
                                                        autoComplete="off"
                                                    />
                                                </Field>
                                            )}
                                            <label className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    name="is_enabled"
                                                    value="1"
                                                    defaultChecked={
                                                        p.account?.is_enabled ??
                                                        true
                                                    }
                                                />
                                                {t(
                                                    'Offer this gateway to students',
                                                )}
                                            </label>
                                            <div className="flex flex-wrap gap-2">
                                                <Button disabled={processing}>
                                                    {p.account
                                                        ? t('Save and check')
                                                        : t('Connect')}
                                                </Button>
                                                {p.account && (
                                                    <>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.post(
                                                                    check.url(
                                                                        p.provider,
                                                                    ),
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <RefreshCw className="size-4" />
                                                            {t('Check again')}
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.delete(
                                                                    destroy.url(
                                                                        p.provider,
                                                                    ),
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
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
                            )}
                        </CardContent>
                    </Card>
                ))}
            </div>
        </>
    );
}
