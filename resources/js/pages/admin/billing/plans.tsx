import { Head, useForm } from '@inertiajs/react';
import { Field, selectClass } from '@/components/academy/field';
import { entitlementLabels } from '@/components/billing/labels';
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
import { useTrans } from '@/lib/i18n';
import { update as updateAddon } from '@/routes/admin/billing/addons';
import { index, store, update } from '@/routes/admin/billing/plans';
import { update as updateSettings } from '@/routes/admin/billing/settings';

type Name = { ar: string; en: string };
type EntitlementKey = {
    key: string;
    type: 'limit' | 'feature';
    unit: string | null;
};
type Plan = {
    id: string;
    code: string;
    name: Name;
    tenantType: 'individual' | 'institution' | null;
    isPublic: boolean;
    isTrial: boolean;
    isCustom: boolean;
    status: 'active' | 'archived';
    sortOrder: number;
    prices: Record<string, number | null>;
    entitlements: Record<string, number | null>;
};
type Addon = {
    id: string;
    code: string;
    name: Name;
    key: string;
    increment: number;
    planCodes: string[];
    maxQuantity: number;
    status: 'active' | 'archived';
    prices: Record<string, number>;
};
type Props = {
    plans: Plan[];
    addons: Addon[];
    settings: Record<string, number | string>;
    entitlementKeys: EntitlementKey[];
    canManage: boolean;
};

/** Minor units (piastres) to the amount people type, and back. */
const toMajor = (minor: number | null | undefined) =>
    minor === null || minor === undefined ? '' : String(minor / 100);
const toMinor = (major: string) =>
    major.trim() === '' ? null : Math.round(Number(major) * 100);

/**
 * admin.m3een.io: M3een's plan catalogue. Prices are drafts until Bedaya
 * approves them, so all of them are edited here, never in code.
 */
export default function Plans(props: Props) {
    const { t } = useTrans();
    const currency = String(props.settings.currency ?? 'EGP');

    return (
        <>
            <Head title={t('Plans')} />
            <div className="grid max-w-6xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">{t('Plans')}</h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Changes apply to the next invoice of each academy. Issued invoices never change. Empty limit means unlimited.',
                        )}
                    </p>
                </div>

                <SettingsForm
                    settings={props.settings}
                    disabled={!props.canManage}
                />

                {props.plans.map((p) => (
                    <PlanForm
                        key={p.id}
                        plan={p}
                        keys={props.entitlementKeys}
                        currency={currency}
                        disabled={!props.canManage}
                    />
                ))}

                {props.canManage && <NewPlan />}

                <h2 className="text-lg font-semibold">{t('Add-ons')}</h2>
                {props.addons.map((a) => (
                    <AddonForm
                        key={a.id}
                        addon={a}
                        plans={props.plans}
                        currency={currency}
                        disabled={!props.canManage}
                    />
                ))}
            </div>
        </>
    );
}

function SettingsForm({
    settings,
    disabled,
}: {
    settings: Props['settings'];
    disabled: boolean;
}) {
    const { t } = useTrans();
    const fields: [string, string][] = [
        ['trial_days', 'Free trial days'],
        ['grace_days', 'Grace days after an unpaid renewal'],
        ['read_only_days', 'Read-only days before suspension'],
        ['renewal_notice_days', 'Renewal invoice, days before the period ends'],
        ['invoice_due_days', 'Days to pay an invoice'],
        ['limit_warning_percent', 'Warn at this percent of a limit'],
    ];
    const form = useForm(
        Object.fromEntries(
            fields.map(([k]) => [k, String(settings[k] ?? '')]),
        ) as Record<string, string>,
    );

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Billing rules')}</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="grid gap-3 sm:grid-cols-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(updateSettings.url(), {
                            preserveScroll: true,
                        });
                    }}
                >
                    {fields.map(([key, label]) => (
                        <Field
                            key={key}
                            id={key}
                            label={t(label)}
                            error={form.errors[key]}
                        >
                            <Input
                                id={key}
                                type="number"
                                min={0}
                                value={form.data[key]}
                                disabled={disabled}
                                onChange={(e) =>
                                    form.setData(key, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                    {!disabled && (
                        <div className="sm:col-span-3">
                            <Button type="submit" disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        </div>
                    )}
                </form>
            </CardContent>
        </Card>
    );
}

function PlanForm({
    plan,
    keys,
    currency,
    disabled,
}: {
    plan: Plan;
    keys: EntitlementKey[];
    currency: string;
    disabled: boolean;
}) {
    const { t } = useTrans();
    const form = useForm({
        name: plan.name,
        tenant_type: plan.tenantType ?? '',
        is_public: plan.isPublic,
        is_custom: plan.isCustom,
        status: plan.status,
        sort_order: plan.sortOrder,
        month: toMajor(plan.prices[`${currency}.month`]),
        year: toMajor(plan.prices[`${currency}.year`]),
        entitlements: Object.fromEntries(
            keys.map((k) => [
                k.key,
                plan.entitlements[k.key] === null ||
                plan.entitlements[k.key] === undefined
                    ? ''
                    : String(plan.entitlements[k.key]),
            ]),
        ) as Record<string, string>,
    });

    return (
        <Card data-test={`plan-${plan.code}`}>
            <CardHeader>
                <CardTitle className="flex flex-wrap items-center gap-2">
                    <span dir="ltr">{plan.code}</span>
                    {plan.isTrial && (
                        <Badge variant="secondary">{t('Free trial')}</Badge>
                    )}
                    {plan.status === 'archived' && (
                        <Badge variant="outline">{t('Archived')}</Badge>
                    )}
                    {!plan.isPublic && (
                        <Badge variant="outline">{t('Hidden')}</Badge>
                    )}
                </CardTitle>
                <CardDescription>
                    {t('Prices in :currency, per month and per year.', {
                        currency,
                    })}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    className="grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({
                            name: d.name,
                            tenant_type: d.tenant_type || null,
                            is_public: d.is_public,
                            is_custom: d.is_custom,
                            status: d.status,
                            sort_order: Number(d.sort_order),
                            prices: {
                                month: toMinor(d.month),
                                year: toMinor(d.year),
                            },
                            entitlements: Object.fromEntries(
                                Object.entries(d.entitlements).map(([k, v]) => [
                                    k,
                                    v.trim() === '' ? null : Number(v),
                                ]),
                            ),
                        }));
                        form.put(update.url(plan.id), { preserveScroll: true });
                    }}
                >
                    <div className="grid gap-3 sm:grid-cols-4">
                        <Field
                            id={`${plan.id}-ar`}
                            label={t('Name in Arabic')}
                            error={form.errors['name.ar' as 'name']}
                        >
                            <Input
                                id={`${plan.id}-ar`}
                                dir="rtl"
                                value={form.data.name.ar}
                                disabled={disabled}
                                onChange={(e) =>
                                    form.setData('name', {
                                        ...form.data.name,
                                        ar: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            id={`${plan.id}-en`}
                            label={t('Name in English')}
                            error={form.errors['name.en' as 'name']}
                        >
                            <Input
                                id={`${plan.id}-en`}
                                dir="ltr"
                                value={form.data.name.en}
                                disabled={disabled}
                                onChange={(e) =>
                                    form.setData('name', {
                                        ...form.data.name,
                                        en: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            id={`${plan.id}-month`}
                            label={t('Monthly price')}
                            hint={t('Empty: not sold monthly')}
                            error={form.errors['prices.month' as 'month']}
                        >
                            <Input
                                id={`${plan.id}-month`}
                                type="number"
                                min={0}
                                step="0.01"
                                dir="ltr"
                                value={form.data.month}
                                disabled={disabled || plan.isTrial}
                                onChange={(e) =>
                                    form.setData('month', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id={`${plan.id}-year`}
                            label={t('Yearly price')}
                            hint={t('Empty: not sold yearly')}
                            error={form.errors['prices.year' as 'year']}
                        >
                            <Input
                                id={`${plan.id}-year`}
                                type="number"
                                min={0}
                                step="0.01"
                                dir="ltr"
                                value={form.data.year}
                                disabled={disabled || plan.isTrial}
                                onChange={(e) =>
                                    form.setData('year', e.target.value)
                                }
                            />
                        </Field>
                        <Field id={`${plan.id}-type`} label={t('For')}>
                            <select
                                id={`${plan.id}-type`}
                                className={selectClass}
                                value={form.data.tenant_type}
                                disabled={disabled}
                                onChange={(e) =>
                                    form.setData('tenant_type', e.target.value)
                                }
                            >
                                <option value="">{t('All academies')}</option>
                                <option value="individual">
                                    {t('Individual teachers')}
                                </option>
                                <option value="institution">
                                    {t('Institutions')}
                                </option>
                            </select>
                        </Field>
                        <Field
                            id={`${plan.id}-status`}
                            label={t('Status')}
                            error={form.errors.status}
                        >
                            <select
                                id={`${plan.id}-status`}
                                className={selectClass}
                                value={form.data.status}
                                disabled={disabled}
                                onChange={(e) =>
                                    form.setData(
                                        'status',
                                        e.target.value as Plan['status'],
                                    )
                                }
                            >
                                <option value="active">{t('Active')}</option>
                                <option value="archived">
                                    {t('Archived')}
                                </option>
                            </select>
                        </Field>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_public}
                                disabled={disabled}
                                onCheckedChange={(v) =>
                                    form.setData('is_public', v === true)
                                }
                            />
                            {t('Shown to academies')}
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_custom}
                                disabled={disabled}
                                onCheckedChange={(v) =>
                                    form.setData('is_custom', v === true)
                                }
                            />
                            {t('Price by agreement')}
                        </label>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-4">
                        {keys.map((k) =>
                            k.type === 'feature' ? (
                                <label
                                    key={k.key}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={
                                            form.data.entitlements[k.key] !==
                                                '0' &&
                                            form.data.entitlements[k.key] !== ''
                                        }
                                        disabled={disabled}
                                        onCheckedChange={(v) =>
                                            form.setData('entitlements', {
                                                ...form.data.entitlements,
                                                [k.key]: v === true ? '1' : '0',
                                            })
                                        }
                                    />
                                    {t(entitlementLabels[k.key] ?? k.key)}
                                </label>
                            ) : (
                                <Field
                                    key={k.key}
                                    id={`${plan.id}-${k.key}`}
                                    label={
                                        t(entitlementLabels[k.key] ?? k.key) +
                                        (k.unit === 'gb' ? ` (${t('GB')})` : '')
                                    }
                                >
                                    <Input
                                        id={`${plan.id}-${k.key}`}
                                        type="number"
                                        min={0}
                                        dir="ltr"
                                        placeholder={t('Unlimited')}
                                        value={form.data.entitlements[k.key]}
                                        disabled={disabled}
                                        onChange={(e) =>
                                            form.setData('entitlements', {
                                                ...form.data.entitlements,
                                                [k.key]: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            ),
                        )}
                    </div>

                    {!disabled && (
                        <div>
                            <Button type="submit" disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        </div>
                    )}
                </form>
            </CardContent>
        </Card>
    );
}

function NewPlan() {
    const { t } = useTrans();
    const form = useForm({ code: '', name: { ar: '', en: '' } });

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('New plan')}</CardTitle>
                <CardDescription>
                    {t(
                        'A new plan starts hidden, with every limit at zero. Set it up before showing it.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    className="grid gap-3 sm:grid-cols-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(store.url(), {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }}
                >
                    <Field
                        id="new-code"
                        label={t('Code')}
                        error={form.errors.code}
                    >
                        <Input
                            id="new-code"
                            dir="ltr"
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="new-ar"
                        label={t('Name in Arabic')}
                        error={form.errors['name.ar' as 'code']}
                    >
                        <Input
                            id="new-ar"
                            dir="rtl"
                            value={form.data.name.ar}
                            onChange={(e) =>
                                form.setData('name', {
                                    ...form.data.name,
                                    ar: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field
                        id="new-en"
                        label={t('Name in English')}
                        error={form.errors['name.en' as 'code']}
                    >
                        <Input
                            id="new-en"
                            dir="ltr"
                            value={form.data.name.en}
                            onChange={(e) =>
                                form.setData('name', {
                                    ...form.data.name,
                                    en: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <div className="self-end">
                        <Button type="submit" disabled={form.processing}>
                            {t('Add plan')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function AddonForm({
    addon,
    plans,
    currency,
    disabled,
}: {
    addon: Addon;
    plans: Plan[];
    currency: string;
    disabled: boolean;
}) {
    const { t } = useTrans();
    const form = useForm({
        name: addon.name,
        increment: String(addon.increment),
        plan_codes: addon.planCodes,
        max_quantity: String(addon.maxQuantity),
        status: addon.status,
        month: toMajor(addon.prices[`${currency}.month`]),
        year: toMajor(addon.prices[`${currency}.year`]),
    });

    return (
        <Card data-test={`addon-${addon.code}`}>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <span dir="ltr">{addon.code}</span>
                    <Badge variant="outline">
                        {t(entitlementLabels[addon.key] ?? addon.key)}
                    </Badge>
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="grid gap-3 sm:grid-cols-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({
                            name: d.name,
                            increment: Number(d.increment),
                            plan_codes: d.plan_codes,
                            max_quantity: Number(d.max_quantity),
                            status: d.status,
                            prices: {
                                month: toMinor(d.month) ?? 0,
                                year: toMinor(d.year) ?? 0,
                            },
                        }));
                        form.put(updateAddon.url(addon.id), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <Field id={`${addon.id}-ar`} label={t('Name in Arabic')}>
                        <Input
                            id={`${addon.id}-ar`}
                            dir="rtl"
                            value={form.data.name.ar}
                            disabled={disabled}
                            onChange={(e) =>
                                form.setData('name', {
                                    ...form.data.name,
                                    ar: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field id={`${addon.id}-en`} label={t('Name in English')}>
                        <Input
                            id={`${addon.id}-en`}
                            dir="ltr"
                            value={form.data.name.en}
                            disabled={disabled}
                            onChange={(e) =>
                                form.setData('name', {
                                    ...form.data.name,
                                    en: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field id={`${addon.id}-month`} label={t('Monthly price')}>
                        <Input
                            id={`${addon.id}-month`}
                            type="number"
                            min={0}
                            step="0.01"
                            dir="ltr"
                            value={form.data.month}
                            disabled={disabled}
                            onChange={(e) =>
                                form.setData('month', e.target.value)
                            }
                        />
                    </Field>
                    <Field id={`${addon.id}-year`} label={t('Yearly price')}>
                        <Input
                            id={`${addon.id}-year`}
                            type="number"
                            min={0}
                            step="0.01"
                            dir="ltr"
                            value={form.data.year}
                            disabled={disabled}
                            onChange={(e) =>
                                form.setData('year', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id={`${addon.id}-inc`}
                        label={t('Each unit adds')}
                        error={form.errors.increment}
                    >
                        <Input
                            id={`${addon.id}-inc`}
                            type="number"
                            min={1}
                            dir="ltr"
                            value={form.data.increment}
                            disabled={disabled}
                            onChange={(e) =>
                                form.setData('increment', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id={`${addon.id}-max`}
                        label={t('Most units per academy')}
                    >
                        <Input
                            id={`${addon.id}-max`}
                            type="number"
                            min={1}
                            dir="ltr"
                            value={form.data.max_quantity}
                            disabled={disabled}
                            onChange={(e) =>
                                form.setData('max_quantity', e.target.value)
                            }
                        />
                    </Field>
                    <Field id={`${addon.id}-status`} label={t('Status')}>
                        <select
                            id={`${addon.id}-status`}
                            className={selectClass}
                            value={form.data.status}
                            disabled={disabled}
                            onChange={(e) =>
                                form.setData(
                                    'status',
                                    e.target.value as Addon['status'],
                                )
                            }
                        >
                            <option value="active">{t('Active')}</option>
                            <option value="archived">{t('Archived')}</option>
                        </select>
                    </Field>
                    <div className="grid gap-1 text-sm">
                        <span className="font-medium">{t('Offered on')}</span>
                        {plans
                            .filter((p) => !p.isTrial)
                            .map((p) => (
                                <label
                                    key={p.code}
                                    className="flex items-center gap-2"
                                >
                                    <Checkbox
                                        checked={form.data.plan_codes.includes(
                                            p.code,
                                        )}
                                        disabled={disabled}
                                        onCheckedChange={(v) =>
                                            form.setData(
                                                'plan_codes',
                                                v === true
                                                    ? [
                                                          ...form.data
                                                              .plan_codes,
                                                          p.code,
                                                      ]
                                                    : form.data.plan_codes.filter(
                                                          (c) => c !== p.code,
                                                      ),
                                            )
                                        }
                                    />
                                    <span dir="ltr">{p.code}</span>
                                </label>
                            ))}
                    </div>
                    {!disabled && (
                        <div className="sm:col-span-4">
                            <Button type="submit" disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        </div>
                    )}
                </form>
            </CardContent>
        </Card>
    );
}

Plans.layout = {
    breadcrumbs: [{ title: 'Plans', href: index() }],
};
