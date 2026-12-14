import { Form, Head, router } from '@inertiajs/react';
import { Field } from '@/components/academy/field';
import {
    Cell,
    Flash,
    Section,
    Status,
    Table,
    When,
} from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import {
    approve,
    decline,
    index,
    offer,
    revoke,
} from '@/routes/manage/support-access';

type Grant = {
    id: string;
    reason: string;
    hours: number;
    status: string;
    offered: boolean;
    requester: string | null;
    ticket: string | null;
    decided_at: string | null;
    expires_at: string | null;
    revoked_at: string | null;
    created_at: string;
};

/**
 * Who at M3een may look at this academy's data, and until when. Nothing
 * is visible to M3een support without a yes here.
 */
export default function SupportAccessPage({
    grants,
    maxHours,
    views,
}: {
    grants: Grant[];
    maxHours: number;
    views: { section: string | null; at: string }[];
}) {
    const { t } = useTrans();
    const pending = grants.filter((g) => g.status === 'requested');
    const active = grants.filter((g) => g.status === 'active');

    return (
        <>
            <Head title={t('Support access')} />
            <div className="grid max-w-4xl gap-4 p-4">
                <Flash
                    messages={{
                        'support-access-given':
                            'M3een support can now read your academy until the time shown.',
                        'support-access-revoked': 'Support access has ended.',
                    }}
                />
                <h1 className="text-xl font-semibold">{t('Support access')}</h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'M3een support cannot see your students, courses or orders unless you allow it here. Access is read-only, ends by itself, and every page they open is listed below and in your audit log.',
                    )}
                </p>

                {pending.map((g) => (
                    <Section
                        key={g.id}
                        title={t('M3een support asks for access')}
                        description={`${g.requester ?? ''} · ${g.hours} ${t('hours')}`}
                    >
                        <p className="mb-3 text-sm whitespace-pre-wrap">
                            {g.reason}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                onClick={() =>
                                    router.post(
                                        approve.url(g.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t('Allow')}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        decline.url(g.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t('Decline')}
                            </Button>
                        </div>
                    </Section>
                ))}

                {active.map((g) => (
                    <Section
                        key={g.id}
                        title={t('Access in force')}
                        description={g.reason}
                    >
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <span>
                                {t('Ends')} <When at={g.expires_at} />
                            </span>
                            <Button
                                variant="destructive"
                                size="sm"
                                onClick={() =>
                                    router.post(
                                        revoke.url(g.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t('End access now')}
                            </Button>
                        </div>
                    </Section>
                ))}

                {active.length === 0 && (
                    <Section
                        title={t('Give M3een support access')}
                        description={t(
                            'For example while support works on a ticket you opened.',
                        )}
                    >
                        <Form
                            {...offer.form()}
                            options={{ preserveScroll: true }}
                            className="grid max-w-xl gap-3"
                        >
                            {({ errors, processing }) => (
                                <>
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
                                    <div className="flex flex-wrap gap-3">
                                        <Field
                                            id="hours"
                                            label={t('Hours')}
                                            error={errors.hours}
                                            hint={t('At most :max hours', {
                                                max: maxHours,
                                            })}
                                        >
                                            <Input
                                                id="hours"
                                                name="hours"
                                                type="number"
                                                min={1}
                                                max={maxHours}
                                                defaultValue={24}
                                                className="w-28"
                                            />
                                        </Field>
                                        <Field
                                            id="ticket"
                                            label={t('Ticket (optional)')}
                                            error={errors.ticket}
                                        >
                                            <Input
                                                id="ticket"
                                                name="ticket"
                                                dir="ltr"
                                                className="w-40"
                                            />
                                        </Field>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="justify-self-start"
                                    >
                                        {t('Give access')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </Section>
                )}

                <Section title={t('History')}>
                    <Table
                        headers={['Asked', 'Reason', 'Hours', 'Status', 'Ends']}
                        empty={grants.length === 0}
                    >
                        {grants.map((g) => (
                            <tr key={g.id} className="border-t">
                                <Cell>
                                    <When at={g.created_at} />
                                </Cell>
                                <Cell>
                                    {g.reason}
                                    {g.offered && (
                                        <div className="text-xs text-muted-foreground">
                                            {t('Offered by the academy')}
                                        </div>
                                    )}
                                </Cell>
                                <Cell>{g.hours}</Cell>
                                <Cell>
                                    <Status value={g.status} />
                                </Cell>
                                <Cell>
                                    <When at={g.revoked_at ?? g.expires_at} />
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>

                <Section title={t('Pages opened by M3een support')}>
                    <Table
                        headers={['When', 'Page']}
                        empty={views.length === 0}
                    >
                        {views.map((v, i) => (
                            <tr key={i} className="border-t">
                                <Cell>
                                    <When at={v.at} />
                                </Cell>
                                <Cell>
                                    {v.section
                                        ? t(`support.section.${v.section}`)
                                        : '—'}
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>
            </div>
        </>
    );
}

SupportAccessPage.layout = {
    breadcrumbs: [{ title: 'Support access', href: index() }],
};
