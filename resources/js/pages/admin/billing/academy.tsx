import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import {
    entitlementLabels,
    eventLabels,
    formatDate,
    formatLimit,
    formatUsage,
    intervalLabels,
    invoiceStatusLabels,
    purposeLabels,
    reviewLabels,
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
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import {
    index,
    lock,
    period as periodRoute,
    terms,
    trial,
} from '@/routes/admin/billing/academies';
import {
    payments as paymentsRoute,
    refunds,
    review,
    store as storeInvoice,
    voidMethod,
} from '@/routes/admin/billing/academies/invoices';
import {
    destroy as destroyOverride,
    store as storeOverride,
} from '@/routes/admin/billing/academies/overrides';

type Invoice = {
    id: string;
    number: string;
    purpose: string;
    status: string;
    total: number;
    currency: string;
    dueAt: string;
    paidAt: string | null;
    issuedAt: string;
    review: string | null;
};

type Props = {
    academy: {
        id: string;
        name: string;
        slug: string;
        type: string;
        status: string;
    };
    subscription: {
        status: SubscriptionStatus;
        kind: 'self_serve' | 'manual' | 'enterprise';
        interval: 'month' | 'year' | null;
        currency: string;
        price_override_minor: number | null;
        period_amount_minor: number | null;
        auto_renew: boolean;
        cancel_at_period_end: boolean;
        contract_reference: string | null;
        contract_notes: string | null;
        lock_reason: string | null;
        plan_id: string;
        plan: string;
        scheduled_plan: string | null;
        current_period_start: string | null;
        current_period_end: string | null;
        trial_ends_at: string | null;
        grace_ends_at: string | null;
        read_only_ends_at: string | null;
        locked: boolean;
    };
    addons: { code: string; quantity: number; scheduled: number | null }[];
    overrides: {
        id: string;
        key: string;
        value: number | null;
        reason: string;
        expiresAt: string | null;
        inForce: boolean;
    }[];
    usage: {
        key: string;
        type: 'limit' | 'feature';
        unit: string | null;
        limit: number | null;
        used: number | null;
    }[];
    invoices: Invoice[];
    history: {
        type: string;
        from: string | null;
        to: string | null;
        at: string;
    }[];
    plans: {
        id: string;
        code: string;
        name: { ar: string; en: string };
        status: string;
    }[];
    entitlementKeys: string[];
    can: { billing: boolean; terms: boolean };
};

const toMinor = (major: string) =>
    major.trim() === '' ? null : Math.round(Number(major) * 100);

/**
 * One academy's M3een subscription, seen by M3een staff: its terms,
 * negotiated limits, invoices and payments. Nothing of the academy's own
 * courses, students or sales is shown here.
 */
export default function AcademyBilling(props: Props) {
    const { t, locale } = useTrans();
    const s = props.subscription;
    const id = props.academy.id;
    const [selected, setSelected] = useState<Invoice | null>(null);

    return (
        <>
            <Head title={props.academy.name} />
            <div className="grid max-w-6xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        {props.academy.name}
                    </h1>
                    <span className="text-sm text-muted-foreground" dir="ltr">
                        {props.academy.slug}
                    </span>
                    <Badge variant={statusVariant(s.status)}>
                        {t(statusLabels[s.status])}
                    </Badge>
                    {s.locked && (
                        <Badge variant="destructive">{t('Locked')}</Badge>
                    )}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Subscription')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-2 text-sm sm:grid-cols-3">
                        <Fact label={t('Plan')}>
                            <span dir="ltr">{s.plan}</span>
                            {s.interval &&
                                ` · ${t(intervalLabels[s.interval])}`}
                        </Fact>
                        <Fact label={t('Billing')}>
                            {t(
                                s.kind === 'enterprise'
                                    ? 'Enterprise contract'
                                    : s.kind === 'manual'
                                      ? 'Manual billing'
                                      : 'Self-serve',
                            )}
                        </Fact>
                        <Fact label={t('Period')}>
                            {s.status === 'trialing'
                                ? t('Free trial until :date.', {
                                      date: formatDate(s.trial_ends_at, locale),
                                  })
                                : `${formatDate(s.current_period_start, locale)} – ${formatDate(s.current_period_end, locale)}`}
                        </Fact>
                        {s.price_override_minor !== null && (
                            <Fact label={t('Negotiated price')}>
                                <span dir="ltr">
                                    {formatPrice(
                                        s.price_override_minor,
                                        s.currency,
                                        locale,
                                    )}
                                </span>
                            </Fact>
                        )}
                        {s.grace_ends_at && (
                            <Fact label={t('Grace ends')}>
                                {formatDate(s.grace_ends_at, locale)}
                            </Fact>
                        )}
                        {s.read_only_ends_at && (
                            <Fact label={t('Suspension on')}>
                                {formatDate(s.read_only_ends_at, locale)}
                            </Fact>
                        )}
                        {s.scheduled_plan && (
                            <Fact label={t('Next period')}>
                                <span dir="ltr">{s.scheduled_plan}</span>
                            </Fact>
                        )}
                        {s.cancel_at_period_end && (
                            <Fact label={t('Cancellation')}>
                                {t('At the end of the period')}
                            </Fact>
                        )}
                        {s.contract_reference && (
                            <Fact label={t('Contract')}>
                                {s.contract_reference}
                            </Fact>
                        )}
                        {s.lock_reason && (
                            <Fact label={t('Locked because')}>
                                {s.lock_reason}
                            </Fact>
                        )}
                        {props.addons.map((a) => (
                            <Fact key={a.code} label={t('Add-on')}>
                                <span dir="ltr">
                                    {a.code} × {a.quantity}
                                    {a.scheduled !== null &&
                                        ` → ${a.scheduled}`}
                                </span>
                            </Fact>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Limits in force')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-2 text-sm sm:grid-cols-3">
                        {props.usage.map((u) => (
                            <Fact
                                key={u.key}
                                label={t(entitlementLabels[u.key] ?? u.key)}
                            >
                                {u.type === 'feature'
                                    ? formatLimit(u.key, u.limit, t, locale)
                                    : `${formatUsage(u.unit, u.used ?? 0, t, locale)} / ${formatLimit(u.key, u.limit, t, locale)}`}
                            </Fact>
                        ))}
                    </CardContent>
                </Card>

                {props.can.terms && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <TermsForm {...props} />
                        <div className="grid gap-4">
                            <PeriodForm id={id} />
                            <TrialForm id={id} />
                            <LockForm id={id} locked={s.locked} />
                        </div>
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Negotiated limits')}</CardTitle>
                        <CardDescription>
                            {t(
                                'An override replaces the plan value for this academy only.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 text-sm">
                        {props.overrides.map((o) => (
                            <div
                                key={o.id}
                                className="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span>
                                    {t(entitlementLabels[o.key] ?? o.key)}:{' '}
                                    {formatLimit(o.key, o.value, t, locale)} ·{' '}
                                    {o.reason}
                                    {o.expiresAt &&
                                        ` · ${t('until :date', { date: formatDate(o.expiresAt, locale) })}`}
                                    {!o.inForce && ` · ${t('Expired')}`}
                                </span>
                                {props.can.terms && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.delete(
                                                destroyOverride.url({
                                                    tenantId: id,
                                                    override: o.id,
                                                }),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Remove')}
                                    </Button>
                                )}
                            </div>
                        ))}
                        {props.can.terms && (
                            <OverrideForm
                                id={id}
                                keys={props.entitlementKeys}
                            />
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Invoices')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground">
                                <tr>
                                    <th className="p-1 text-start">
                                        {t('Number')}
                                    </th>
                                    <th className="p-1 text-start">
                                        {t('For')}
                                    </th>
                                    <th className="p-1 text-start">
                                        {t('Status')}
                                    </th>
                                    <th className="p-1 text-end">
                                        {t('Total')}
                                    </th>
                                    <th className="p-1" />
                                </tr>
                            </thead>
                            <tbody>
                                {props.invoices.map((i) => (
                                    <tr
                                        key={i.id}
                                        className="border-t"
                                        data-test={`invoice-${i.number}`}
                                    >
                                        <td className="p-1" dir="ltr">
                                            {i.number}
                                        </td>
                                        <td className="p-1">
                                            {t(
                                                purposeLabels[i.purpose] ??
                                                    i.purpose,
                                            )}
                                        </td>
                                        <td className="p-1">
                                            <Badge variant="secondary">
                                                {t(
                                                    invoiceStatusLabels[
                                                        i.status
                                                    ] ?? i.status,
                                                )}
                                            </Badge>
                                            {i.review && (
                                                <Badge
                                                    variant="destructive"
                                                    className="ms-1"
                                                >
                                                    {t(
                                                        reviewLabels[
                                                            i.review
                                                        ] ?? i.review,
                                                    )}
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="p-1 text-end" dir="ltr">
                                            {formatPrice(
                                                i.total,
                                                i.currency,
                                                locale,
                                            )}
                                        </td>
                                        <td className="p-1 text-end">
                                            {props.can.billing && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setSelected(i)
                                                    }
                                                >
                                                    {t('Actions')}
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {selected && props.can.billing && (
                            <InvoiceActions
                                key={selected.id}
                                id={id}
                                invoice={selected}
                                onDone={() => setSelected(null)}
                            />
                        )}
                        {props.can.billing && (
                            <IssueInvoiceForm id={id} plans={props.plans} />
                        )}
                    </CardContent>
                </Card>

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
            </div>
        </>
    );
}

function Fact({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid">
            <span className="text-muted-foreground">{label}</span>
            <span>{children}</span>
        </div>
    );
}

function TermsForm(props: Props) {
    const { t, locale } = useTrans();
    const s = props.subscription;
    const form = useForm({
        plan_id: s.plan_id,
        kind: s.kind,
        interval: s.interval ?? '',
        price:
            s.price_override_minor === null
                ? ''
                : String(s.price_override_minor / 100),
        contract_reference: s.contract_reference ?? '',
        contract_notes: s.contract_notes ?? '',
        auto_renew: s.auto_renew,
    });

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Terms')}</CardTitle>
                <CardDescription>
                    {t(
                        'For manual and enterprise contracts. The next invoice uses these terms.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    className="grid gap-3 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({
                            plan_id: d.plan_id,
                            kind: d.kind,
                            interval: d.interval || null,
                            price_override_minor: toMinor(d.price),
                            contract_reference: d.contract_reference || null,
                            contract_notes: d.contract_notes || null,
                            auto_renew: d.auto_renew,
                        }));
                        form.put(terms.url(props.academy.id), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <Field
                        id="terms-plan"
                        label={t('Plan')}
                        error={form.errors.plan_id}
                    >
                        <select
                            id="terms-plan"
                            className={selectClass}
                            value={form.data.plan_id}
                            onChange={(e) =>
                                form.setData('plan_id', e.target.value)
                            }
                        >
                            {props.plans.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {(locale === 'ar'
                                        ? p.name.ar
                                        : p.name.en) || p.code}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        id="terms-kind"
                        label={t('Billing')}
                        error={form.errors.kind}
                    >
                        <select
                            id="terms-kind"
                            className={selectClass}
                            value={form.data.kind}
                            onChange={(e) =>
                                form.setData(
                                    'kind',
                                    e.target.value as typeof form.data.kind,
                                )
                            }
                        >
                            <option value="self_serve">
                                {t('Self-serve')}
                            </option>
                            <option value="manual">
                                {t('Manual billing')}
                            </option>
                            <option value="enterprise">
                                {t('Enterprise contract')}
                            </option>
                        </select>
                    </Field>
                    <Field id="terms-interval" label={t('Billing period')}>
                        <select
                            id="terms-interval"
                            className={selectClass}
                            value={form.data.interval}
                            onChange={(e) =>
                                form.setData('interval', e.target.value)
                            }
                        >
                            <option value="">—</option>
                            <option value="month">{t('Monthly')}</option>
                            <option value="year">{t('Yearly')}</option>
                        </select>
                    </Field>
                    <Field
                        id="terms-price"
                        label={t('Negotiated price per period')}
                        hint={t('Empty: the plan price')}
                        error={
                            (form.errors as Record<string, string>)
                                .price_override_minor
                        }
                    >
                        <Input
                            id="terms-price"
                            type="number"
                            min={0}
                            step="0.01"
                            dir="ltr"
                            value={form.data.price}
                            onChange={(e) =>
                                form.setData('price', e.target.value)
                            }
                        />
                    </Field>
                    <Field id="terms-ref" label={t('Contract reference')}>
                        <Input
                            id="terms-ref"
                            value={form.data.contract_reference}
                            onChange={(e) =>
                                form.setData(
                                    'contract_reference',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <label className="flex items-center gap-2 self-end text-sm">
                        <Checkbox
                            checked={form.data.auto_renew}
                            onCheckedChange={(v) =>
                                form.setData('auto_renew', v === true)
                            }
                        />
                        {t('Issue renewal invoices automatically')}
                    </label>
                    <div className="sm:col-span-2">
                        <Field id="terms-notes" label={t('Contract notes')}>
                            <textarea
                                id="terms-notes"
                                className={textareaClass}
                                value={form.data.contract_notes}
                                onChange={(e) =>
                                    form.setData(
                                        'contract_notes',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            {t('Save terms')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function PeriodForm({ id }: { id: string }) {
    const { t } = useTrans();
    const form = useForm({ start: '', end: '', reason: '' });

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Set a paid period')}</CardTitle>
                <CardDescription>
                    {t(
                        'Activates the academy for these dates, e.g. under a signed contract.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    className="grid gap-3 sm:grid-cols-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(periodRoute.url(id), {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }}
                >
                    <Field
                        id="p-start"
                        label={t('From')}
                        error={form.errors.start}
                    >
                        <Input
                            id="p-start"
                            type="date"
                            value={form.data.start}
                            onChange={(e) =>
                                form.setData('start', e.target.value)
                            }
                        />
                    </Field>
                    <Field id="p-end" label={t('To')} error={form.errors.end}>
                        <Input
                            id="p-end"
                            type="date"
                            value={form.data.end}
                            onChange={(e) =>
                                form.setData('end', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="p-reason"
                        label={t('Reason')}
                        error={form.errors.reason}
                    >
                        <Input
                            id="p-reason"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                        />
                    </Field>
                    <div>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            {t('Set period')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function TrialForm({ id }: { id: string }) {
    const { t } = useTrans();
    const form = useForm({ until: '' });

    return (
        <form
            className="flex flex-wrap items-end gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(trial.url(id), { preserveScroll: true });
            }}
        >
            <Field
                id="trial-until"
                label={t('Extend the free trial until')}
                error={form.errors.until}
            >
                <Input
                    id="trial-until"
                    type="date"
                    value={form.data.until}
                    onChange={(e) => form.setData('until', e.target.value)}
                />
            </Field>
            <Button type="submit" variant="outline" disabled={form.processing}>
                {t('Extend trial')}
            </Button>
        </form>
    );
}

function LockForm({ id, locked }: { id: string; locked: boolean }) {
    const { t } = useTrans();
    const form = useForm({ locked: !locked, reason: '' });

    return (
        <form
            className="flex flex-wrap items-end gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(lock.url(id), { preserveScroll: true });
            }}
        >
            {!locked && (
                <Field
                    id="lock-reason"
                    label={t('Reason for locking')}
                    error={form.errors.reason}
                >
                    <Input
                        id="lock-reason"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                </Field>
            )}
            <Button
                type="submit"
                variant={locked ? 'outline' : 'destructive'}
                disabled={form.processing}
            >
                {locked ? t('Unlock academy') : t('Lock academy')}
            </Button>
        </form>
    );
}

function OverrideForm({ id, keys }: { id: string; keys: string[] }) {
    const { t } = useTrans();
    const form = useForm({
        key: keys[0] ?? '',
        unlimited: false,
        value: '',
        reason: '',
        expires_at: '',
    });

    return (
        <form
            className="grid gap-3 border-t pt-3 sm:grid-cols-5"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({
                    key: d.key,
                    unlimited: d.unlimited,
                    value:
                        d.unlimited || d.value === '' ? null : Number(d.value),
                    reason: d.reason,
                    expires_at: d.expires_at || null,
                }));
                form.post(storeOverride.url(id), {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <Field id="o-key" label={t('Limit')} error={form.errors.key}>
                <select
                    id="o-key"
                    className={selectClass}
                    value={form.data.key}
                    onChange={(e) => form.setData('key', e.target.value)}
                >
                    {keys.map((k) => (
                        <option key={k} value={k}>
                            {t(entitlementLabels[k] ?? k)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field id="o-value" label={t('Value')} error={form.errors.value}>
                <Input
                    id="o-value"
                    type="number"
                    min={0}
                    dir="ltr"
                    disabled={form.data.unlimited}
                    value={form.data.value}
                    onChange={(e) => form.setData('value', e.target.value)}
                />
                <label className="flex items-center gap-2 text-xs">
                    <Checkbox
                        checked={form.data.unlimited}
                        onCheckedChange={(v) =>
                            form.setData('unlimited', v === true)
                        }
                    />
                    {t('Unlimited')}
                </label>
            </Field>
            <Field id="o-reason" label={t('Reason')} error={form.errors.reason}>
                <Input
                    id="o-reason"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            <Field
                id="o-exp"
                label={t('Until (optional)')}
                error={form.errors.expires_at}
            >
                <Input
                    id="o-exp"
                    type="date"
                    value={form.data.expires_at}
                    onChange={(e) => form.setData('expires_at', e.target.value)}
                />
            </Field>
            <div className="self-end">
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    {t('Add override')}
                </Button>
            </div>
        </form>
    );
}

function IssueInvoiceForm({
    id,
    plans,
}: {
    id: string;
    plans: Props['plans'];
}) {
    const { t, locale } = useTrans();
    const form = useForm({
        purpose: 'new_period' as 'new_period' | 'renewal' | 'service',
        plan_id: plans[0]?.id ?? '',
        interval: 'month',
        description: '',
        amount: '',
        due_at: '',
        notes: '',
    });

    return (
        <form
            className="grid gap-3 border-t pt-3 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({
                    purpose: d.purpose,
                    plan_id: d.purpose === 'service' ? null : d.plan_id,
                    interval: d.purpose === 'service' ? null : d.interval,
                    lines:
                        d.purpose === 'service'
                            ? [
                                  {
                                      description: d.description,
                                      amount_minor: toMinor(d.amount) ?? 0,
                                      quantity: 1,
                                  },
                              ]
                            : undefined,
                    due_at: d.due_at,
                    notes: d.notes || null,
                }));
                form.post(storeInvoice.url(id), {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <p className="font-medium sm:col-span-4">{t('Issue an invoice')}</p>
            <Field id="i-purpose" label={t('For')}>
                <select
                    id="i-purpose"
                    className={selectClass}
                    value={form.data.purpose}
                    onChange={(e) =>
                        form.setData(
                            'purpose',
                            e.target.value as typeof form.data.purpose,
                        )
                    }
                >
                    <option value="new_period">{t('Plan')}</option>
                    <option value="renewal">{t('Renewal')}</option>
                    <option value="service">{t('Services')}</option>
                </select>
            </Field>
            {form.data.purpose === 'service' ? (
                <>
                    <Field
                        id="i-desc"
                        label={t('Description')}
                        error={form.errors['lines.0.description' as 'notes']}
                    >
                        <Input
                            id="i-desc"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="i-amount"
                        label={t('Amount')}
                        error={form.errors['lines.0.amount_minor' as 'notes']}
                    >
                        <Input
                            id="i-amount"
                            type="number"
                            min={0}
                            step="0.01"
                            dir="ltr"
                            value={form.data.amount}
                            onChange={(e) =>
                                form.setData('amount', e.target.value)
                            }
                        />
                    </Field>
                </>
            ) : (
                <>
                    <Field
                        id="i-plan"
                        label={t('Plan')}
                        error={form.errors.plan_id}
                    >
                        <select
                            id="i-plan"
                            className={selectClass}
                            value={form.data.plan_id}
                            onChange={(e) =>
                                form.setData('plan_id', e.target.value)
                            }
                        >
                            {plans.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {(locale === 'ar'
                                        ? p.name.ar
                                        : p.name.en) || p.code}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field id="i-interval" label={t('Billing period')}>
                        <select
                            id="i-interval"
                            className={selectClass}
                            value={form.data.interval}
                            onChange={(e) =>
                                form.setData('interval', e.target.value)
                            }
                        >
                            <option value="month">{t('Monthly')}</option>
                            <option value="year">{t('Yearly')}</option>
                        </select>
                    </Field>
                </>
            )}
            <Field id="i-due" label={t('Due')} error={form.errors.due_at}>
                <Input
                    id="i-due"
                    type="date"
                    value={form.data.due_at}
                    onChange={(e) => form.setData('due_at', e.target.value)}
                />
            </Field>
            <div className="sm:col-span-3">
                <Field id="i-notes" label={t('Notes on the invoice')}>
                    <Input
                        id="i-notes"
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                    />
                </Field>
            </div>
            <div className="self-end">
                <Button type="submit" disabled={form.processing}>
                    {t('Issue invoice')}
                </Button>
            </div>
        </form>
    );
}

function InvoiceActions({
    id,
    invoice,
    onDone,
}: {
    id: string;
    invoice: Invoice;
    onDone: () => void;
}) {
    const { t } = useTrans();
    const args = { tenantId: id, invoice: invoice.id };
    const pay = useForm({
        method: 'bank_transfer',
        reference: '',
        amount: String(invoice.total / 100),
        received_at: new Date().toISOString().slice(0, 10),
    });
    const other = useForm({ reason: '', note: '', amount: '', memo: '' });
    const done = { preserveScroll: true, onSuccess: onDone };

    return (
        <div
            className="grid gap-3 rounded-md border p-3 text-sm"
            data-test="invoice-actions"
        >
            <p className="font-medium">
                {t('Invoice')} <span dir="ltr">{invoice.number}</span>
            </p>
            {invoice.status === 'open' && (
                <form
                    className="grid gap-2 sm:grid-cols-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        pay.transform((d) => ({
                            method: d.method,
                            reference: d.reference,
                            amount_minor: toMinor(d.amount),
                            received_at: d.received_at,
                        }));
                        pay.post(paymentsRoute.url(args), done);
                    }}
                >
                    <Field id="pay-method" label={t('Received by')}>
                        <select
                            id="pay-method"
                            className={selectClass}
                            value={pay.data.method}
                            onChange={(e) =>
                                pay.setData('method', e.target.value)
                            }
                        >
                            <option value="bank_transfer">
                                {t('Bank transfer')}
                            </option>
                            <option value="cash">{t('Cash')}</option>
                        </select>
                    </Field>
                    <Field
                        id="pay-ref"
                        label={t('Reference')}
                        error={pay.errors.reference}
                    >
                        <Input
                            id="pay-ref"
                            dir="ltr"
                            value={pay.data.reference}
                            onChange={(e) =>
                                pay.setData('reference', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="pay-amount"
                        label={t('Amount')}
                        error={pay.errors['amount_minor' as 'amount']}
                    >
                        <Input
                            id="pay-amount"
                            type="number"
                            step="0.01"
                            dir="ltr"
                            value={pay.data.amount}
                            onChange={(e) =>
                                pay.setData('amount', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="pay-at"
                        label={t('Received on')}
                        error={pay.errors.received_at}
                    >
                        <Input
                            id="pay-at"
                            type="date"
                            value={pay.data.received_at}
                            onChange={(e) =>
                                pay.setData('received_at', e.target.value)
                            }
                        />
                    </Field>
                    <div className="self-end">
                        <Button type="submit" disabled={pay.processing}>
                            {t('Record payment')}
                        </Button>
                    </div>
                </form>
            )}
            <div className="flex flex-wrap items-end gap-2">
                <Field
                    id="act-text"
                    label={t('Reason or note')}
                    error={
                        other.errors.reason ??
                        other.errors.note ??
                        other.errors.memo
                    }
                >
                    <Input
                        id="act-text"
                        value={other.data.reason}
                        onChange={(e) => {
                            other.setData((d) => ({
                                ...d,
                                reason: e.target.value,
                                note: e.target.value,
                                memo: e.target.value,
                            }));
                        }}
                    />
                </Field>
                {invoice.status === 'open' && (
                    <Button
                        variant="outline"
                        onClick={() => {
                            other.transform((d) => d);
                            other.post(voidMethod.url(args), done);
                        }}
                    >
                        {t('Cancel invoice')}
                    </Button>
                )}
                {invoice.review && (
                    <Button
                        variant="outline"
                        onClick={() => {
                            other.transform((d) => d);
                            other.post(review.url(args), done);
                        }}
                    >
                        {t('Mark reviewed')}
                    </Button>
                )}
                {invoice.status === 'paid' && (
                    <>
                        <Field
                            id="act-amount"
                            label={t('Refund amount')}
                            error={other.errors['amount_minor' as 'amount']}
                        >
                            <Input
                                id="act-amount"
                                type="number"
                                step="0.01"
                                dir="ltr"
                                value={other.data.amount}
                                onChange={(e) =>
                                    other.setData('amount', e.target.value)
                                }
                            />
                        </Field>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                other.transform((d) => ({
                                    amount_minor: toMinor(d.amount),
                                    memo: d.memo,
                                }));
                                other.post(refunds.url(args), done);
                            }}
                        >
                            {t('Record refund')}
                        </Button>
                    </>
                )}
                <Button variant="ghost" onClick={onDone}>
                    {t('Close')}
                </Button>
            </div>
        </div>
    );
}

AcademyBilling.layout = {
    breadcrumbs: [{ title: 'Academy subscriptions', href: index() }],
};
