/**
 * Shared words for M3een subscriptions. Texts are English keys, translated
 * where they are shown (lang/ar.json).
 */
export type SubscriptionStatus =
    | 'trialing'
    | 'active'
    | 'past_due'
    | 'read_only'
    | 'suspended'
    | 'cancelled';

export const statusLabels: Record<SubscriptionStatus, string> = {
    trialing: 'Free trial',
    active: 'Active',
    past_due: 'Payment overdue',
    read_only: 'Read-only',
    suspended: 'Suspended',
    cancelled: 'Cancelled',
};

export const statusVariant = (
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' =>
    status === 'active'
        ? 'default'
        : status === 'trialing'
          ? 'secondary'
          : status === 'past_due'
            ? 'outline'
            : 'destructive';

export const invoiceStatusLabels: Record<string, string> = {
    open: 'Unpaid',
    paid: 'Paid',
    void: 'Cancelled',
};

export const purposeLabels: Record<string, string> = {
    new_period: 'Plan',
    renewal: 'Renewal',
    addon: 'Add-ons',
    service: 'Services',
};

export const intervalLabels: Record<string, string> = {
    month: 'Monthly',
    year: 'Yearly',
};

export const reviewLabels: Record<string, string> = {
    amount_mismatch: 'Amount does not match',
    currency_mismatch: 'Currency does not match',
    paid_twice: 'Paid twice',
    paid_after_void: 'Paid after it was cancelled',
};

export const eventLabels: Record<string, string> = {
    trial_started: 'Free trial started',
    trial_ended: 'Trial ended without a plan',
    trial_extended: 'Trial extended',
    plan_chosen: 'Plan chosen',
    activated: 'Plan activated',
    plan_changed: 'Plan changed',
    renewed: 'Renewed',
    reactivated: 'Reactivated',
    invoice_issued: 'Invoice issued',
    invoice_voided: 'Invoice cancelled',
    invoice_reviewed: 'Invoice reviewed',
    past_due: 'Payment overdue, grace period started',
    grace_ended: 'Grace period ended',
    suspended: 'Suspended',
    cancelled: 'Cancelled',
    cancel_scheduled: 'Cancellation at period end',
    cancel_withdrawn: 'Cancellation withdrawn',
    downgrade_scheduled: 'Change scheduled for the next period',
    change_withdrawn: 'Scheduled change withdrawn',
    addon_scheduled: 'Add-on change scheduled',
    addons_added: 'Add-ons added',
    terms_changed: 'Terms changed by M3een',
    period_set_by_staff: 'Period set by M3een',
    locked: 'Locked by M3een',
    unlocked: 'Unlocked by M3een',
};

export const entitlementLabels: Record<string, string> = {
    max_active_students: 'Active students',
    max_published_courses: 'Published courses',
    max_teachers: 'Teachers',
    max_staff: 'Other staff seats',
    storage_gb: 'Storage',
    bandwidth_gb: 'Streaming bandwidth per month',
    live_sessions_per_month: 'Live sessions per month',
    custom_domains: 'Custom domains',
    advanced_reports: 'Advanced reports and exports',
    marketing_tools: 'Marketing tools',
    api_access: 'API access',
    hide_powered_by: 'Hide "Powered by M3een"',
};

export const featureKeys = [
    'advanced_reports',
    'marketing_tools',
    'api_access',
    'hide_powered_by',
];

const GB = 1024 * 1024 * 1024;

/** A limit as people read it: "Unlimited", "50 GB", "300". */
export function formatLimit(
    key: string,
    value: number | null,
    t: (k: string, r?: Record<string, string | number>) => string,
    locale: string,
): string {
    if (featureKeys.includes(key)) {
        return value ? t('Included') : t('Not included');
    }

    if (value === null) {
        return t('Unlimited');
    }

    const n = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-US');

    if (key === 'storage_gb' || key === 'bandwidth_gb') {
        return value >= 1024 && value % 1024 === 0
            ? t(':n TB', { n: n.format(value / 1024) })
            : t(':n GB', { n: n.format(value) });
    }

    return n.format(value);
}

/** Usage in the unit of its limit (bytes are shown as GB). */
export function formatUsage(
    unit: string | null,
    used: number,
    t: (k: string, r?: Record<string, string | number>) => string,
    locale: string,
): string {
    const n = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-US', {
        maximumFractionDigits: 2,
    });

    return unit === 'gb'
        ? t(':n GB', { n: n.format(used / GB) })
        : n.format(used);
}

export function formatDate(iso: string | null, locale: string): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
        dateStyle: 'medium',
    }).format(new Date(iso));
}
