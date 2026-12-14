import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, selectClass } from '@/components/academy/field';
import {
    Cell,
    Flash,
    Section,
    Status,
    Table,
    When,
    localName,
} from '@/components/admin/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { index, invite, status } from '@/routes/manage/staff';
import { destroy as revokeInvitation } from '@/routes/manage/staff/invitations';
import {
    destroy as removeRole,
    store as giveRole,
} from '@/routes/manage/staff/roles';

type Name = Record<string, string>;
type BranchOption = {
    id: string;
    name: Name;
    departments: { id: string; name: Name }[];
};

type Props = {
    members: {
        id: string;
        name: string | null;
        email: string | null;
        status: string;
        self: boolean;
        assignments: {
            id: string;
            role: string;
            roleName: string;
            branch_id: string | null;
            department_id: string | null;
        }[];
    }[];
    invitations: {
        id: string;
        email: string;
        role: string;
        branch_id: string | null;
        department_id: string | null;
        state: string;
        expires_at: string;
    }[];
    roles: { key: string; name: string; system: boolean }[];
    branches: BranchOption[];
    everywhere: boolean;
    isOwner: boolean;
};

/** Role, branch and department pickers shared by "invite" and "give a role". */
function PlacePicker({
    roles,
    branches,
    everywhere,
    errors,
    prefix,
}: {
    roles: Props['roles'];
    branches: BranchOption[];
    everywhere: boolean;
    errors: Record<string, string>;
    prefix: string;
}) {
    const { t, locale } = useTrans();
    const [branch, setBranch] = useState(
        everywhere ? '' : (branches[0]?.id ?? ''),
    );
    const departments =
        branches.find((b) => b.id === branch)?.departments ?? [];

    return (
        <div className="grid gap-3 sm:grid-cols-3">
            <Field id={`${prefix}-role`} label={t('Role')} error={errors.role}>
                <select
                    id={`${prefix}-role`}
                    name="role"
                    className={selectClass}
                    required
                >
                    {roles.map((r) => (
                        <option key={r.key} value={r.key}>
                            {r.name}
                        </option>
                    ))}
                </select>
            </Field>
            {branches.length > 0 && (
                <Field
                    id={`${prefix}-branch`}
                    label={t('Branch')}
                    error={errors.branch_id}
                >
                    <select
                        id={`${prefix}-branch`}
                        name="branch_id"
                        className={selectClass}
                        value={branch}
                        onChange={(e) => setBranch(e.target.value)}
                    >
                        {everywhere && (
                            <option value="">{t('Whole academy')}</option>
                        )}
                        {branches.map((b) => (
                            <option key={b.id} value={b.id}>
                                {localName(b.name, locale)}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            {departments.length > 0 && (
                <Field
                    id={`${prefix}-department`}
                    label={t('Department')}
                    error={errors.department_id}
                >
                    <select
                        id={`${prefix}-department`}
                        name="department_id"
                        className={selectClass}
                        defaultValue=""
                    >
                        <option value="">{t('Whole branch')}</option>
                        {departments.map((d) => (
                            <option key={d.id} value={d.id}>
                                {localName(d.name, locale)}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
        </div>
    );
}

/** Staff: who works here, in which role and branch, and invitations. */
export default function Staff({
    members,
    invitations,
    roles,
    branches,
    everywhere,
}: Props) {
    const { t, locale } = useTrans();
    const [giving, setGiving] = useState<string | null>(null);
    const place = (branchId: string | null, departmentId: string | null) => {
        if (!branchId) {
            return t('Whole academy');
        }

        const b = branches.find((x) => x.id === branchId);
        const d = b?.departments.find((x) => x.id === departmentId);

        return [
            b ? localName(b.name, locale) : '…',
            d ? localName(d.name, locale) : null,
        ]
            .filter(Boolean)
            .join(' / ');
    };

    return (
        <>
            <Head title={t('Staff')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <Flash
                    messages={{
                        'invitation-sent': 'Invitation sent.',
                        'role-given': 'Role given.',
                        'role-removed': 'Role removed.',
                    }}
                />
                <h1 className="text-xl font-semibold">{t('Staff')}</h1>

                <Table
                    headers={['Name', 'Roles', 'Status', '']}
                    empty={members.length === 0}
                >
                    {members.map((m) => (
                        <tr
                            key={m.id}
                            className="border-t"
                            data-test={`member-${m.email}`}
                        >
                            <Cell>
                                {m.name}
                                <div
                                    className="text-xs text-muted-foreground"
                                    dir="ltr"
                                >
                                    {m.email}
                                </div>
                            </Cell>
                            <Cell>
                                <div className="flex flex-wrap gap-1">
                                    {m.assignments.map((a) => (
                                        <Badge
                                            key={a.id}
                                            variant="secondary"
                                            className="gap-1"
                                        >
                                            {a.roleName} ·{' '}
                                            {place(
                                                a.branch_id,
                                                a.department_id,
                                            )}
                                            <button
                                                type="button"
                                                aria-label={t('Remove')}
                                                className="ms-1"
                                                onClick={() =>
                                                    router.delete(
                                                        removeRole.url([
                                                            m.id,
                                                            a.id,
                                                        ]),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                ×
                                            </button>
                                        </Badge>
                                    ))}
                                </div>
                                {giving === m.id && (
                                    <Form
                                        {...giveRole.form(m.id)}
                                        options={{ preserveScroll: true }}
                                        onSuccess={() => setGiving(null)}
                                        className="mt-2 grid gap-2"
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <PlacePicker
                                                    roles={roles}
                                                    branches={branches}
                                                    everywhere={everywhere}
                                                    errors={errors}
                                                    prefix={`give-${m.id}`}
                                                />
                                                <Button
                                                    size="sm"
                                                    type="submit"
                                                    disabled={processing}
                                                    className="justify-self-start"
                                                >
                                                    {t('Give role')}
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                )}
                            </Cell>
                            <Cell>
                                <Status value={m.status} />
                            </Cell>
                            <Cell end>
                                <div className="flex flex-wrap justify-end gap-1">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setGiving(
                                                giving === m.id ? null : m.id,
                                            )
                                        }
                                    >
                                        {t('Add role')}
                                    </Button>
                                    {everywhere && !m.self && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.put(
                                                    status.url(m.id),
                                                    {
                                                        suspended:
                                                            m.status !==
                                                            'suspended',
                                                    },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t(
                                                m.status === 'suspended'
                                                    ? 'Restore'
                                                    : 'Suspend',
                                            )}
                                        </Button>
                                    )}
                                </div>
                            </Cell>
                        </tr>
                    ))}
                </Table>

                <Section
                    title={t('Invite someone')}
                    description={t(
                        'They get an e-mail with a link that works for 7 days.',
                    )}
                >
                    <Form
                        {...invite.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="grid gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    id="invite-email"
                                    label={t('E-mail')}
                                    error={errors.email}
                                >
                                    <Input
                                        id="invite-email"
                                        name="email"
                                        type="email"
                                        dir="ltr"
                                        required
                                    />
                                </Field>
                                <PlacePicker
                                    roles={roles}
                                    branches={branches}
                                    everywhere={everywhere}
                                    errors={errors}
                                    prefix="invite"
                                />
                                {errors.billing && (
                                    <p className="text-sm text-red-600">
                                        {errors.billing}
                                    </p>
                                )}
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="justify-self-start"
                                >
                                    {t('Send invitation')}
                                </Button>
                            </>
                        )}
                    </Form>
                </Section>

                {invitations.length > 0 && (
                    <Section title={t('Invitations')}>
                        <Table
                            headers={[
                                'E-mail',
                                'Role',
                                'Where',
                                'Status',
                                'Ends',
                                '',
                            ]}
                        >
                            {invitations.map((i) => (
                                <tr key={i.id} className="border-t">
                                    <Cell ltr>{i.email}</Cell>
                                    <Cell>{i.role}</Cell>
                                    <Cell>
                                        {place(i.branch_id, i.department_id)}
                                    </Cell>
                                    <Cell>
                                        <Status value={i.state} />
                                    </Cell>
                                    <Cell>
                                        <When at={i.expires_at} />
                                    </Cell>
                                    <Cell end>
                                        {i.state === 'pending' && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.delete(
                                                        revokeInvitation.url(
                                                            i.id,
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {t('Cancel')}
                                            </Button>
                                        )}
                                    </Cell>
                                </tr>
                            ))}
                        </Table>
                    </Section>
                )}
            </div>
        </>
    );
}

Staff.layout = {
    breadcrumbs: [{ title: 'Staff', href: index() }],
};
