import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Field, selectClass } from '@/components/academy/field';
import { Cell, Section, Status, Table, When } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { index, show, store } from '@/routes/admin/academies';

export type AcademyRow = {
    id: string;
    slug: string;
    name: string;
    type: 'individual' | 'institution';
    status: string;
    createdAt: string;
    locale: string;
    plan: string | null;
    subscriptionStatus: string | null;
    members: number;
    students: number;
    staff: number;
    courses: number;
    publishedCourses: number;
    customDomains: number;
    openTickets: number;
    supportAccessUntil: string | null;
    owner: { name: string; email: string } | null;
    address: string;
};

/** Every academy on M3een: individual teachers and institutions. */
export default function Academies({
    academies,
    canCreate,
}: {
    academies: AcademyRow[];
    canCreate: boolean;
}) {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const [type, setType] = useState('');
    const [status, setStatus] = useState('');
    const rows = academies.filter(
        (a) =>
            (q === '' ||
                `${a.name} ${a.slug} ${a.owner?.email ?? ''}`
                    .toLowerCase()
                    .includes(q.toLowerCase())) &&
            (type === '' || a.type === type) &&
            (status === '' || a.status === status),
    );

    return (
        <>
            <Head title={t('Academies')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Academies')}</h1>
                <div className="flex flex-wrap gap-4 text-sm">
                    <span>
                        {t('Total')}: <b>{academies.length}</b>
                    </span>
                    <span>
                        {t('Individual teachers')}:{' '}
                        <b>
                            {
                                academies.filter((a) => a.type === 'individual')
                                    .length
                            }
                        </b>
                    </span>
                    <span>
                        {t('Institutions')}:{' '}
                        <b>
                            {
                                academies.filter(
                                    (a) => a.type === 'institution',
                                ).length
                            }
                        </b>
                    </span>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Input
                        className="max-w-xs"
                        placeholder={t('Search by name, address or owner')}
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                    />
                    <select
                        className={`${selectClass} max-w-48`}
                        value={type}
                        onChange={(e) => setType(e.target.value)}
                        aria-label={t('Type')}
                    >
                        <option value="">{t('All types')}</option>
                        <option value="individual">
                            {t('Individual teacher')}
                        </option>
                        <option value="institution">{t('Institution')}</option>
                    </select>
                    <select
                        className={`${selectClass} max-w-48`}
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        aria-label={t('Status')}
                    >
                        <option value="">{t('All statuses')}</option>
                        {[
                            'trial',
                            'active',
                            'past_due',
                            'read_only',
                            'suspended',
                            'cancelled',
                        ].map((s) => (
                            <option key={s} value={s}>
                                {t(`status.${s}`)}
                            </option>
                        ))}
                    </select>
                </div>
                <Table
                    headers={[
                        'Academy',
                        'Type',
                        'Status',
                        'Plan',
                        'Owner',
                        'Students',
                        'Staff',
                        'Courses',
                        'Open tickets',
                        'Created',
                    ]}
                    empty={rows.length === 0}
                >
                    {rows.map((a) => (
                        <tr
                            key={a.id}
                            className="border-t"
                            data-test={`academy-${a.slug}`}
                        >
                            <Cell>
                                <Link
                                    href={show.url(a.id)}
                                    className="underline"
                                >
                                    {a.name}
                                </Link>
                                <div
                                    className="text-xs text-muted-foreground"
                                    dir="ltr"
                                >
                                    {a.address}
                                </div>
                            </Cell>
                            <Cell>
                                {t(
                                    a.type === 'individual'
                                        ? 'Individual teacher'
                                        : 'Institution',
                                )}
                            </Cell>
                            <Cell>
                                <Status value={a.status} />
                            </Cell>
                            <Cell ltr>{a.plan ?? '—'}</Cell>
                            <Cell>
                                {a.owner?.name ?? '—'}
                                <div
                                    className="text-xs text-muted-foreground"
                                    dir="ltr"
                                >
                                    {a.owner?.email}
                                </div>
                            </Cell>
                            <Cell>{a.students}</Cell>
                            <Cell>{a.staff}</Cell>
                            <Cell>
                                {a.publishedCourses} / {a.courses}
                            </Cell>
                            <Cell>{a.openTickets}</Cell>
                            <Cell>
                                <When at={a.createdAt} />
                            </Cell>
                        </tr>
                    ))}
                </Table>

                {canCreate && (
                    <Section
                        title={t('Create an academy for a customer')}
                        description={t(
                            'The customer must already have an M3een account. They become the owner.',
                        )}
                    >
                        <Form
                            {...store.form()}
                            className="grid max-w-xl gap-3"
                            resetOnSuccess
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="owner_email"
                                        label={t("Owner's e-mail")}
                                        error={errors.owner_email}
                                    >
                                        <Input
                                            id="owner_email"
                                            name="owner_email"
                                            type="email"
                                            dir="ltr"
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="name"
                                        label={t('Academy name')}
                                        error={errors.name}
                                    >
                                        <Input id="name" name="name" required />
                                    </Field>
                                    <Field
                                        id="slug"
                                        label={t('Address')}
                                        error={errors.slug}
                                        hint="name.m3een.io"
                                    >
                                        <Input
                                            id="slug"
                                            name="slug"
                                            dir="ltr"
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="type"
                                        label={t('Type')}
                                        error={errors.type}
                                    >
                                        <select
                                            id="type"
                                            name="type"
                                            className={selectClass}
                                            defaultValue="institution"
                                        >
                                            <option value="individual">
                                                {t('Individual teacher')}
                                            </option>
                                            <option value="institution">
                                                {t('Institution')}
                                            </option>
                                        </select>
                                    </Field>
                                    <Field
                                        id="default_locale"
                                        label={t('Language')}
                                        error={errors.default_locale}
                                    >
                                        <select
                                            id="default_locale"
                                            name="default_locale"
                                            className={selectClass}
                                            defaultValue="ar"
                                        >
                                            <option value="ar">العربية</option>
                                            <option value="en">English</option>
                                        </select>
                                    </Field>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="justify-self-start"
                                    >
                                        {t('Create academy')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </Section>
                )}
            </div>
        </>
    );
}

Academies.layout = {
    breadcrumbs: [{ title: 'Academies', href: index() }],
};
