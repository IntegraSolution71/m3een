import { Form, Head, router } from '@inertiajs/react';
import { Field, selectClass } from '@/components/academy/field';
import { Flash, Section, localName } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/manage/organization';
import {
    destroy as destroyBranch,
    store as storeBranch,
    update as updateBranch,
} from '@/routes/manage/organization/branches';
import {
    destroy as destroyDepartment,
    store as storeDepartment,
} from '@/routes/manage/organization/departments';

type Name = { ar?: string; en?: string };

type Branch = {
    id: string;
    name: Name;
    address: string | null;
    phone: string | null;
    manager_membership_id: string | null;
    manager: string | null;
    staff: number;
    departments: { id: string; name: Name }[];
};

type Props = {
    branches: Branch[];
    canCreate: boolean;
    people: { id: string; name: string | null; email: string | null }[];
};

function NameFields({
    prefix,
    name,
    errors,
}: {
    prefix: string;
    name?: Name;
    errors: Record<string, string>;
}) {
    const { t } = useTrans();

    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <Field
                id={`${prefix}-ar`}
                label={t('Name in Arabic')}
                error={errors['name.ar']}
            >
                <Input
                    id={`${prefix}-ar`}
                    name="name[ar]"
                    dir="rtl"
                    defaultValue={name?.ar ?? ''}
                />
            </Field>
            <Field
                id={`${prefix}-en`}
                label={t('Name in English')}
                error={errors['name.en']}
            >
                <Input
                    id={`${prefix}-en`}
                    name="name[en]"
                    dir="ltr"
                    defaultValue={name?.en ?? ''}
                />
            </Field>
        </div>
    );
}

/** An institution's branches and departments. */
export default function Organization({ branches, canCreate, people }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Branches and departments')} />
            <div className="grid max-w-4xl gap-4 p-4">
                <Flash
                    messages={{
                        'branch-saved': 'Branch saved.',
                        'branch-removed': 'Branch removed.',
                        'department-saved': 'Department saved.',
                        'department-removed': 'Department removed.',
                    }}
                />
                <h1 className="text-xl font-semibold">
                    {t('Branches and departments')}
                </h1>

                {branches.map((b) => (
                    <Section
                        key={b.id}
                        title={localName(
                            b.name as Record<string, string>,
                            locale,
                        )}
                        description={`${t('Staff')}: ${b.staff}${b.manager ? ` · ${t('Manager')}: ${b.manager}` : ''}`}
                        actions={
                            canCreate && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        router.delete(destroyBranch.url(b.id), {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    {t('Remove branch')}
                                </Button>
                            )
                        }
                    >
                        <div className="grid gap-4">
                            <Form
                                {...updateBranch.form(b.id)}
                                options={{ preserveScroll: true }}
                                className="grid gap-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <NameFields
                                            prefix={`branch-${b.id}`}
                                            name={b.name}
                                            errors={errors}
                                        />
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <Field
                                                id={`address-${b.id}`}
                                                label={t('Address')}
                                                error={errors.address}
                                            >
                                                <Input
                                                    id={`address-${b.id}`}
                                                    name="address"
                                                    defaultValue={
                                                        b.address ?? ''
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                id={`phone-${b.id}`}
                                                label={t('Phone')}
                                                error={errors.phone}
                                            >
                                                <Input
                                                    id={`phone-${b.id}`}
                                                    name="phone"
                                                    dir="ltr"
                                                    defaultValue={b.phone ?? ''}
                                                />
                                            </Field>
                                        </div>
                                        {canCreate && (
                                            <Field
                                                id={`manager-${b.id}`}
                                                label={t('Branch manager')}
                                                error={
                                                    errors.manager_membership_id
                                                }
                                            >
                                                <select
                                                    id={`manager-${b.id}`}
                                                    name="manager_membership_id"
                                                    className={selectClass}
                                                    defaultValue={
                                                        b.manager_membership_id ??
                                                        ''
                                                    }
                                                >
                                                    <option value="">
                                                        {t('Nobody')}
                                                    </option>
                                                    {people.map((p) => (
                                                        <option
                                                            key={p.id}
                                                            value={p.id}
                                                        >
                                                            {p.name} ({p.email})
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                        )}
                                        {errors.branch && (
                                            <p className="text-sm text-red-600">
                                                {errors.branch}
                                            </p>
                                        )}
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={processing}
                                            className="justify-self-start"
                                        >
                                            {t('Save branch')}
                                        </Button>
                                    </>
                                )}
                            </Form>

                            <div className="grid gap-2">
                                <h3 className="text-sm font-medium">
                                    {t('Departments')}
                                </h3>
                                <ul className="grid gap-1 text-sm">
                                    {b.departments.map((d) => (
                                        <li
                                            key={d.id}
                                            className="flex items-center justify-between gap-2 border-t pt-1"
                                        >
                                            <span>
                                                {localName(
                                                    d.name as Record<
                                                        string,
                                                        string
                                                    >,
                                                    locale,
                                                )}
                                            </span>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.delete(
                                                        destroyDepartment.url(
                                                            d.id,
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {t('Remove')}
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                                <Form
                                    {...storeDepartment.form(b.id)}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="grid gap-2"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <NameFields
                                                prefix={`dept-${b.id}`}
                                                errors={errors}
                                            />
                                            {errors.department && (
                                                <p className="text-sm text-red-600">
                                                    {errors.department}
                                                </p>
                                            )}
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                                className="justify-self-start"
                                            >
                                                {t('Add department')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </div>
                        </div>
                    </Section>
                ))}

                {canCreate && (
                    <Section title={t('New branch')}>
                        <Form
                            {...storeBranch.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="grid gap-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <NameFields
                                        prefix="new-branch"
                                        errors={errors}
                                    />
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field
                                            id="new-address"
                                            label={t('Address')}
                                            error={errors.address}
                                        >
                                            <Input
                                                id="new-address"
                                                name="address"
                                            />
                                        </Field>
                                        <Field
                                            id="new-phone"
                                            label={t('Phone')}
                                            error={errors.phone}
                                        >
                                            <Input
                                                id="new-phone"
                                                name="phone"
                                                dir="ltr"
                                            />
                                        </Field>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="justify-self-start"
                                    >
                                        {t('Add branch')}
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

Organization.layout = {
    breadcrumbs: [{ title: 'Branches and departments', href: index() }],
};
