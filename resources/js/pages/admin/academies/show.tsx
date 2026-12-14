import { Form, Head, Link, router } from '@inertiajs/react';
import { Field, textareaClass } from '@/components/academy/field';
import type { AcademyRow } from '@/pages/admin/academies';
import {
    Cell,
    Flash,
    Section,
    Status,
    Table,
    When,
} from '@/components/admin/ui';
import { entitlementLabels, statusLabels } from '@/components/billing/labels';
import type { SubscriptionStatus } from '@/components/billing/labels';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { index, status, supportView } from '@/routes/admin/academies';
import { check } from '@/routes/admin/academies/domains';
import {
    request as requestAccess,
    withdraw,
} from '@/routes/admin/academies/support-access';
import { show as showTicket } from '@/routes/admin/academies/tickets';
import { show as billingShow } from '@/routes/admin/billing/academies';

type Domain = {
    id: string;
    host: string;
    kind: string;
    dns_status: string;
    cert_status: string;
    is_primary: boolean;
    last_error: string | null;
    verified_at: string | null;
};

type UsageRow = {
    key: string;
    type: string;
    unit: string | null;
    limit: number | null;
    used: number | null;
    percent: number | null;
    warning: boolean;
};

type Props = {
    academy: AcademyRow;
    domains: Domain[];
    subscription: {
        plan: string;
        status: string;
        kind: string;
        locked: boolean;
        lock_reason: string | null;
        current_period_end: string | null;
        trial_ends_at: string | null;
    } | null;
    usage: UsageRow[] | null;
    tickets: {
        id: string;
        number: string;
        subject: string;
        status: string;
        priority: string;
        last_message_at: string;
    }[];
    grants: {
        id: string;
        reason: string;
        hours: number;
        status: string;
        expires_at: string | null;
        created_at: string;
        mine: boolean;
    }[];
    inForce: string | null;
    pending: string | null;
    maxHours: number;
    can: {
        manage: boolean;
        access: boolean;
        billing: boolean;
        domains: boolean;
    };
};

function formatUsage(row: UsageRow): string {
    const gb = (bytes: number) => (bytes / 1024 ** 3).toFixed(2);
    const used =
        row.used === null ? '—' : row.unit === 'gb' ? gb(row.used) : row.used;

    return `${used} / ${row.limit ?? '∞'}`;
}

/** One academy: state, owner, domains, usage, support and support access. */
export default function AcademyShow(props: Props) {
    const { t } = useTrans();
    const { academy, subscription, can } = props;

    return (
        <>
            <Head title={academy.name} />
            <div className="grid max-w-5xl gap-4 p-4">
                <Flash
                    messages={{
                        'academy-suspended': 'The academy is suspended.',
                        'academy-reactivated': 'The academy is active again.',
                        'support-access-requested':
                            'Request sent. The academy decides.',
                        'domain-check-queued':
                            'The domain will be checked now.',
                    }}
                />
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">{academy.name}</h1>
                    <Status value={academy.status} />
                    <Badge variant="secondary">
                        {t(
                            academy.type === 'individual'
                                ? 'Individual teacher'
                                : 'Institution',
                        )}
                    </Badge>
                    {props.inForce && (
                        <Badge variant="destructive">
                            {t('Support access in force')}
                        </Badge>
                    )}
                </div>
                <p className="text-sm text-muted-foreground" dir="ltr">
                    {academy.address}
                </p>

                <Section title={t('Overview')}>
                    <dl className="grid grid-cols-2 gap-2 text-sm md:grid-cols-4">
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Owner')}
                            </dt>
                            <dd>
                                {academy.owner?.name ?? '—'}
                                <div dir="ltr" className="text-xs">
                                    {academy.owner?.email}
                                </div>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Students')}
                            </dt>
                            <dd>{academy.students}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Staff')}
                            </dt>
                            <dd>{academy.staff}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Courses')}
                            </dt>
                            <dd>
                                {academy.publishedCourses} / {academy.courses}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Plan')}
                            </dt>
                            <dd dir="ltr">{subscription?.plan ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Subscription')}
                            </dt>
                            <dd>
                                {subscription
                                    ? t(
                                          statusLabels[
                                              subscription.status as SubscriptionStatus
                                          ] ?? subscription.status,
                                      )
                                    : '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Paid until')}
                            </dt>
                            <dd>
                                <When
                                    at={
                                        subscription?.current_period_end ??
                                        subscription?.trial_ends_at
                                    }
                                />
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                {t('Created')}
                            </dt>
                            <dd>
                                <When at={academy.createdAt} />
                            </dd>
                        </div>
                    </dl>
                    {can.billing && (
                        <Link
                            href={billingShow.url(academy.id)}
                            className="mt-3 inline-block text-sm underline"
                        >
                            {t('Open subscription and invoices')}
                        </Link>
                    )}
                </Section>

                {can.manage && (
                    <Section
                        title={t('Academy status')}
                        description={t(
                            'Suspending blocks the academy for everyone. Nothing is deleted, and the owner can still reach billing and support.',
                        )}
                    >
                        {subscription?.locked ? (
                            <div className="grid gap-2">
                                <p className="text-sm">
                                    {t('Suspended by M3een')}:{' '}
                                    {subscription.lock_reason}
                                </p>
                                <Button
                                    className="justify-self-start"
                                    onClick={() =>
                                        router.post(
                                            status.url(academy.id),
                                            { suspended: false },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {t('Reactivate academy')}
                                </Button>
                            </div>
                        ) : (
                            <Form
                                {...status.form(academy.id)}
                                options={{ preserveScroll: true }}
                                className="flex flex-wrap items-end gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="suspended"
                                            value="1"
                                        />
                                        <div className="min-w-64 flex-1">
                                            <Field
                                                id="reason"
                                                label={t('Reason')}
                                                error={errors.reason}
                                            >
                                                <Input
                                                    id="reason"
                                                    name="reason"
                                                    required
                                                />
                                            </Field>
                                        </div>
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            {t('Suspend academy')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                    </Section>
                )}

                <Section title={t('Domains')}>
                    <Table
                        headers={['Address', 'DNS', 'Certificate', '']}
                        empty={props.domains.length === 0}
                    >
                        {props.domains.map((d) => (
                            <tr key={d.id} className="border-t">
                                <Cell ltr>
                                    {d.host}
                                    {d.is_primary && ' ★'}
                                    {d.last_error && (
                                        <div className="text-xs text-red-600">
                                            {d.last_error}
                                        </div>
                                    )}
                                </Cell>
                                <Cell>
                                    <Status value={d.dns_status} />
                                </Cell>
                                <Cell>
                                    <Status value={d.cert_status} />
                                </Cell>
                                <Cell end>
                                    {can.domains && d.kind === 'custom' && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    check.url([
                                                        academy.id,
                                                        d.id,
                                                    ]),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t('Check now')}
                                        </Button>
                                    )}
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                {props.usage && (
                    <Section title={t('Usage against the plan')}>
                        <ul className="grid gap-1 text-sm md:grid-cols-2">
                            {props.usage.map((u) => (
                                <li
                                    key={u.key}
                                    className="flex justify-between gap-2"
                                >
                                    <span>
                                        {t(entitlementLabels[u.key] ?? u.key)}
                                    </span>
                                    <span
                                        dir="ltr"
                                        className={
                                            u.warning ? 'text-red-600' : ''
                                        }
                                    >
                                        {u.type === 'feature'
                                            ? u.limit
                                                ? '✓'
                                                : '✗'
                                            : formatUsage(u)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Section>
                )}

                {props.tickets.length > 0 && (
                    <Section title={t('Support tickets')}>
                        <Table
                            headers={[
                                'Ticket',
                                'Subject',
                                'Status',
                                'Last message',
                            ]}
                        >
                            {props.tickets.map((k) => (
                                <tr key={k.id} className="border-t">
                                    <Cell ltr>
                                        <Link
                                            href={showTicket.url([
                                                academy.id,
                                                k.id,
                                            ])}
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
                    </Section>
                )}

                {can.access && (
                    <Section
                        title={t('Support access')}
                        description={t(
                            "M3een staff can read an academy's data only while the academy allows it. Every page you open is shown in the academy's audit log.",
                        )}
                    >
                        <div className="grid gap-4">
                            {props.inForce ? (
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    <span>
                                        {t('Access until')}{' '}
                                        <When at={props.inForce} />
                                    </span>
                                    {[
                                        'members',
                                        'courses',
                                        'orders',
                                        'gateways',
                                        'audit',
                                    ].map((s) => (
                                        <Button
                                            key={s}
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link
                                                href={supportView.url([
                                                    academy.id,
                                                    s,
                                                ])}
                                            >
                                                {t(`support.section.${s}`)}
                                            </Link>
                                        </Button>
                                    ))}
                                </div>
                            ) : props.pending ? (
                                <p className="text-sm">
                                    {t(
                                        'A request is waiting for the academy to answer.',
                                    )}
                                </p>
                            ) : (
                                <Form
                                    {...requestAccess.form(academy.id)}
                                    options={{ preserveScroll: true }}
                                    className="grid max-w-xl gap-3"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <Field
                                                id="access-reason"
                                                label={t(
                                                    'Why do you need access?',
                                                )}
                                                error={errors.reason}
                                            >
                                                <textarea
                                                    id="access-reason"
                                                    name="reason"
                                                    className={textareaClass}
                                                    required
                                                    minLength={10}
                                                />
                                            </Field>
                                            <div className="flex flex-wrap gap-3">
                                                <Field
                                                    id="access-hours"
                                                    label={t('Hours')}
                                                    error={errors.hours}
                                                >
                                                    <Input
                                                        id="access-hours"
                                                        name="hours"
                                                        type="number"
                                                        min={1}
                                                        max={props.maxHours}
                                                        defaultValue={4}
                                                        className="w-28"
                                                    />
                                                </Field>
                                                <Field
                                                    id="access-ticket"
                                                    label={t(
                                                        'Ticket (optional)',
                                                    )}
                                                    error={errors.ticket}
                                                >
                                                    <Input
                                                        id="access-ticket"
                                                        name="ticket"
                                                        dir="ltr"
                                                        className="w-40"
                                                    />
                                                </Field>
                                            </div>
                                            <Button
                                                type="submit"
                                                className="justify-self-start"
                                                disabled={processing}
                                            >
                                                {t(
                                                    'Ask the academy for access',
                                                )}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}

                            {props.grants.length > 0 && (
                                <Table
                                    headers={[
                                        'Asked',
                                        'Reason',
                                        'Hours',
                                        'Status',
                                        'Ends',
                                        '',
                                    ]}
                                >
                                    {props.grants.map((g) => (
                                        <tr key={g.id} className="border-t">
                                            <Cell>
                                                <When at={g.created_at} />
                                            </Cell>
                                            <Cell>{g.reason}</Cell>
                                            <Cell>{g.hours}</Cell>
                                            <Cell>
                                                <Status value={g.status} />
                                            </Cell>
                                            <Cell>
                                                <When at={g.expires_at} />
                                            </Cell>
                                            <Cell end>
                                                {g.mine &&
                                                    g.status ===
                                                        'requested' && (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                router.post(
                                                                    withdraw.url(
                                                                        [
                                                                            academy.id,
                                                                            g.id,
                                                                        ],
                                                                    ),
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            {t('Withdraw')}
                                                        </Button>
                                                    )}
                                            </Cell>
                                        </tr>
                                    ))}
                                </Table>
                            )}
                        </div>
                    </Section>
                )}
            </div>
        </>
    );
}

AcademyShow.layout = {
    breadcrumbs: [{ title: 'Academies', href: index() }],
};
