import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Check } from 'lucide-react';
import { useState } from 'react';
import {
    entitlementLabels,
    eventLabels,
    formatDate,
    formatLimit,
    formatUsage,
    intervalLabels,
    invoiceStatusLabels,
    purposeLabels,
    statusLabels,
    statusVariant,
} from '@/components/billing/labels';
import type { SubscriptionStatus } from '@/components/billing/labels';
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
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import {
    addons as addonRoute,
    cancel,
    plan as planRoute,
    resume,
    show as billingShow,
} from '@/routes/manage/billing';
import { show as invoiceShow } from '@/routes/manage/billing/invoices';

type Usage = {
    key: string;
    type: 'limit' | 'feature';
    unit: string | null;
    limit: number | null;
    used: number | null;
    percent: number | null;
    warning: boolean;
    full: boolean;
};

type InvoiceRow = {
    id: string;
    number: string;
    purpose: string;
    status: string;
    total: number;
    currency: string;
    dueAt: string;
    paidAt: string | null;
    issuedAt: string;
};

type Props = {
    subscription: {
        status: SubscriptionStatus;
        kind: 'self_serve' | 'manual' | 'enterprise';
        plan: { id: string; code: string; name: string; isTrial: boolean };
        interval: 'month' | 'year' | null;
        currency: string;
        trialEndsAt: string | null;
        periodStart: string | null;
        periodEnd: string | null;
        graceEndsAt: string | null;
        readOnlyEndsAt: string | null;
        cancelAtPeriodEnd: boolean;
        cancelledAt: string | null;
        scheduled: { plan: string; interval: string } | null;
        locked: boolean;
        contractReference: string | null;
    };
    usage: Usage[];
    plans: {
        id: string;
        code: string;
        name: string;
        custom: boolean;
        prices: { month: number | null; year: number | null };
        entitlements: Record<string, number | null>;
    }[];
    addons: {
        id: string;
        code: string;
        name: string;
        key: string;
        increment: number;
        max: number;
        available: boolean;
        price: number | null;
        quantity: number;
        scheduledQuantity: number | null;
    }[];
    invoices: InvoiceRow[];
    history: {
        type: string;
        from: string | null;
        to: string | null;
        at: string;
    }[];
    canManage: boolean;
    canPayOnline: boolean;
};

/**
 * The academy's M3een plan: what it pays Bedaya, what it may use, and its
 * invoices. Never the academy's own sales (those are in Payments).
 */
export default function Billing(props: Props) {
    const { t, locale } = useTrans();
    const s = props.subscription;
    const [interval, setInterval] = useState<'month' | 'year'>(
        s.interval ?? 'month',
    );
    const money = (minor: number) => formatPrice(minor, s.currency, locale);
    const enterprise = s.kind === 'enterprise';

    return (
        <>
            <Head title={t('Plan and billing')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">
                        {t('Plan and billing')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Your M3een subscription. Your students’ payments go to your own gateway and are not part of this page.',
                        )}
                    </p>
                </div>

                <StatusNotice {...s} />

                <Card data-test="current-plan">
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            {s.plan.name}
                            <Badge variant={statusVariant(s.status)}>
                                {t(statusLabels[s.status])}
                            </Badge>
                            {s.interval && (
                                <Badge variant="outline">
                                    {t(intervalLabels[s.interval])}
                                </Badge>
                            )}
                            {enterprise && (
                                <Badge variant="outline">
                                    {t('Enterprise contract')}
                                </Badge>
                            )}
                        </CardTitle>
                        <CardDescription>
                            {s.status === 'trialing' &&
                                t('Free trial until :date.', {
                                    date: formatDate(s.trialEndsAt, locale),
                                })}
                            {s.periodEnd &&
                                ['active', 'past_due'].includes(s.status) &&
                                (s.cancelAtPeriodEnd
                                    ? t(
                                          'Ends on :date. Nothing will be deleted.',
                                          {
                                              date: formatDate(
                                                  s.periodEnd,
                                                  locale,
                                              ),
                                          },
                                      )
                                    : t('Paid until :date.', {
                                          date: formatDate(s.periodEnd, locale),
                                      }))}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 text-sm">
                        {s.scheduled && (
                            <p>
                                {t('From :date: :plan (:interval).', {
                                    date: formatDate(s.periodEnd, locale),
                                    plan: s.scheduled.plan,
                                    interval: t(
                                        intervalLabels[s.scheduled.interval] ??
                                            '',
                                    ),
                                })}
                            </p>
                        )}
                        {props.canManage && !s.locked && (
                            <div className="flex flex-wrap gap-2">
                                {s.status === 'active' &&
                                    !s.cancelAtPeriodEnd && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            data-test="cancel"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        t(
                                                            'Cancel at the end of the paid period? Your academy and its data are kept.',
                                                        ),
                                                    )
                                                ) {
                                                    router.post(
                                                        cancel.url(),
                                                        {},
                                                    );
                                                }
                                            }}
                                        >
                                            {t('Cancel subscription')}
                                        </Button>
                                    )}
                                {s.cancelAtPeriodEnd && (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            router.post(resume.url())
                                        }
                                    >
                                        {t('Keep my subscription')}
                                    </Button>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('What your plan includes')}</CardTitle>
                        <CardDescription>
                            {t(
                                'Nothing you already have is removed when you reach a limit; only new additions wait until you upgrade.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2">
                        {props.usage.map((u) => (
                            <div
                                key={u.key}
                                className="grid gap-1 text-sm"
                                data-test={`usage-${u.key}`}
                            >
                                <div className="flex justify-between gap-2">
                                    <span>
                                        {t(entitlementLabels[u.key] ?? u.key)}
                                    </span>
                                    <span
                                        className={
                                            u.full
                                                ? 'font-medium text-red-700 dark:text-red-300'
                                                : u.warning
                                                  ? 'font-medium text-amber-700 dark:text-amber-300'
                                                  : 'text-muted-foreground'
                                        }
                                    >
                                        {u.type === 'feature'
                                            ? formatLimit(
                                                  u.key,
                                                  u.limit,
                                                  t,
                                                  locale,
                                              )
                                            : `${formatUsage(u.unit, u.used ?? 0, t, locale)} / ${formatLimit(u.key, u.limit, t, locale)}`}
                                    </span>
                                </div>
                                {u.type === 'limit' && u.percent !== null && (
                                    <div
                                        className="h-1.5 overflow-hidden rounded bg-muted"
                                        role="progressbar"
                                        aria-valuenow={Math.min(100, u.percent)}
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                    >
                                        <div
                                            className={`h-full ${u.full ? 'bg-red-600' : u.warning ? 'bg-amber-500' : 'bg-primary'}`}
                                            style={{
                                                width: `${Math.min(100, u.percent)}%`,
                                            }}
                                        />
                                    </div>
                                )}
                            </div>
                        ))}
                    </CardContent>
                </Card>

                {!enterprise && (
                    <section className="grid gap-3" aria-labelledby="plans">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 id="plans" className="text-lg font-semibold">
                                {t('Plans')}
                            </h2>
                            <div className="inline-flex rounded-md border p-0.5">
                                {(['month', 'year'] as const).map((i) => (
                                    <Button
                                        key={i}
                                        size="sm"
                                        variant={
                                            interval === i ? 'default' : 'ghost'
                                        }
                                        onClick={() => setInterval(i)}
                                    >
                                        {t(intervalLabels[i])}
                                    </Button>
                                ))}
                            </div>
                        </div>
                        <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                            {props.plans.map((p) => {
                                const price = p.prices[interval];
                                const current =
                                    p.id === s.plan.id &&
                                    s.interval === interval &&
                                    ['active', 'past_due'].includes(s.status);

                                return (
                                    <Card
                                        key={p.id}
                                        data-test={`plan-${p.code}`}
                                        className={
                                            current ? 'border-primary' : ''
                                        }
                                    >
                                        <CardHeader>
                                            <CardTitle>{p.name}</CardTitle>
                                            <CardDescription>
                                                {p.custom || price === null ? (
                                                    t('Price by agreement')
                                                ) : (
                                                    <span dir="ltr">
                                                        {money(price)}
                                                        {' / '}
                                                        {interval === 'year'
                                                            ? t('year')
                                                            : t('month')}
                                                    </span>
                                                )}
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent className="grid gap-2 text-sm">
                                            <ul className="grid gap-1">
                                                {Object.entries(
                                                    p.entitlements,
                                                ).map(([key, value]) => (
                                                    <li
                                                        key={key}
                                                        className="flex justify-between gap-2"
                                                    >
                                                        <span className="text-muted-foreground">
                                                            {t(
                                                                entitlementLabels[
                                                                    key
                                                                ] ?? key,
                                                            )}
                                                        </span>
                                                        <span>
                                                            {formatLimit(
                                                                key,
                                                                value,
                                                                t,
                                                                locale,
                                                            )}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                            {current ? (
                                                <p className="flex items-center gap-1 font-medium">
                                                    <Check className="size-4" />
                                                    {t('Your plan')}
                                                </p>
                                            ) : (
                                                props.canManage &&
                                                !s.locked &&
                                                !p.custom &&
                                                price !== null && (
                                                    <Button
                                                        onClick={() =>
                                                            router.post(
                                                                planRoute.url(),
                                                                {
                                                                    plan_id:
                                                                        p.id,
                                                                    interval,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        {t('Choose this plan')}
                                                    </Button>
                                                )
                                            )}
                                            {p.custom && (
                                                <p className="text-muted-foreground">
                                                    {t(
                                                        'Contact M3een for a quote.',
                                                    )}
                                                </p>
                                            )}
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t(
                                'An upgrade starts when it is paid, with a credit for the unused part of your current period. A cheaper plan starts at the end of the period you already paid for.',
                            )}
                        </p>
                    </section>
                )}

                {props.addons.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Add-ons')}</CardTitle>
                            <CardDescription>
                                {s.status === 'active'
                                    ? t(
                                          'Extra units are billed for the rest of this period now, then with each renewal.',
                                      )
                                    : t(
                                          'Add-ons can be bought once a paid plan is active.',
                                      )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            {props.addons.map((a) => (
                                <AddonRow
                                    key={a.id}
                                    addon={a}
                                    money={money}
                                    interval={s.interval}
                                    editable={
                                        props.canManage &&
                                        !s.locked &&
                                        !enterprise &&
                                        s.status === 'active' &&
                                        a.available
                                    }
                                />
                            ))}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Invoices')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {props.invoices.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No invoices yet.')}
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-start text-muted-foreground">
                                    <tr>
                                        <th className="p-1 text-start">
                                            {t('Number')}
                                        </th>
                                        <th className="p-1 text-start">
                                            {t('For')}
                                        </th>
                                        <th className="p-1 text-start">
                                            {t('Due')}
                                        </th>
                                        <th className="p-1 text-start">
                                            {t('Status')}
                                        </th>
                                        <th className="p-1 text-end">
                                            {t('Total')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.invoices.map((i) => (
                                        <tr key={i.id} className="border-t">
                                            <td className="p-1" dir="ltr">
                                                <Link
                                                    href={invoiceShow.url(i.id)}
                                                    className="underline"
                                                >
                                                    {i.number}
                                                </Link>
                                            </td>
                                            <td className="p-1">
                                                {t(
                                                    purposeLabels[i.purpose] ??
                                                        i.purpose,
                                                )}
                                            </td>
                                            <td className="p-1">
                                                {formatDate(i.dueAt, locale)}
                                            </td>
                                            <td className="p-1">
                                                <Badge
                                                    variant={
                                                        i.status === 'open'
                                                            ? 'destructive'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {t(
                                                        invoiceStatusLabels[
                                                            i.status
                                                        ] ?? i.status,
                                                    )}
                                                </Badge>
                                            </td>
                                            <td
                                                className="p-1 text-end"
                                                dir="ltr"
                                            >
                                                {formatPrice(
                                                    i.total,
                                                    i.currency,
                                                    locale,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                {props.history.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('History')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="grid gap-1 text-sm">
                                {props.history.map((h, n) => (
                                    <li
                                        key={n}
                                        className="flex justify-between gap-2"
                                    >
                                        <span>
                                            {t(eventLabels[h.type] ?? h.type)}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {formatDate(h.at, locale)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

function StatusNotice(s: Props['subscription']) {
    const { t, locale } = useTrans();
    let text: string | null = null;

    if (s.locked) {
        text = t(
            'M3een has suspended this academy. Please contact M3een support.',
        );
    } else if (s.status === 'past_due') {
        text = t(
            'Your renewal is unpaid. Everything keeps working until :date; please pay the open invoice.',
            { date: formatDate(s.graceEndsAt, locale) },
        );
    } else if (s.status === 'read_only') {
        text = t(
            'Your academy is read-only: students can still sign in and view content, but nothing can be changed. Choose a plan to unlock it. It will be suspended on :date. Nothing is deleted.',
            { date: formatDate(s.readOnlyEndsAt, locale) },
        );
    } else if (s.status === 'suspended') {
        text = t(
            'Your academy is suspended and only this page is open. Choose a plan to bring it back. Your data is kept.',
        );
    } else if (s.status === 'cancelled') {
        text = t(
            'Your subscription is cancelled and the academy is closed. Your data is kept; choose a plan to reopen it.',
        );
    }

    if (!text) {
        return null;
    }

    return (
        <div
            role="alert"
            className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
        >
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            <span>{text}</span>
        </div>
    );
}

function AddonRow({
    addon,
    money,
    interval,
    editable,
}: {
    addon: Props['addons'][number];
    money: (minor: number) => string;
    interval: string | null;
    editable: boolean;
}) {
    const { t } = useTrans();
    const [quantity, setQuantity] = useState(String(addon.quantity));

    return (
        <div
            className="flex flex-wrap items-center justify-between gap-2 text-sm"
            data-test={`addon-${addon.code}`}
        >
            <div className="grid">
                <span className="font-medium">{addon.name}</span>
                <span className="text-muted-foreground">
                    {addon.price !== null && (
                        <span dir="ltr">
                            {money(addon.price)} /{' '}
                            {interval === 'year' ? t('year') : t('month')}
                        </span>
                    )}
                    {addon.scheduledQuantity !== null &&
                        ` · ${t('From the next period: :n', { n: addon.scheduledQuantity })}`}
                    {!addon.available && ` · ${t('Not offered on your plan')}`}
                </span>
            </div>
            <div className="flex items-center gap-2">
                <Input
                    type="number"
                    min={0}
                    max={addon.max}
                    value={quantity}
                    onChange={(e) => setQuantity(e.target.value)}
                    className="w-20"
                    disabled={!editable}
                    aria-label={t('Quantity')}
                />
                {editable && (
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={
                            Number(quantity) === addon.quantity &&
                            addon.scheduledQuantity === null
                        }
                        onClick={() =>
                            router.post(addonRoute.url(addon.id), {
                                quantity: Number(quantity),
                            })
                        }
                    >
                        {t('Update')}
                    </Button>
                )}
            </div>
        </div>
    );
}

Billing.layout = {
    breadcrumbs: [{ title: 'Plan and billing', href: billingShow() }],
};
