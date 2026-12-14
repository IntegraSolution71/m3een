import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, selectClass } from '@/components/academy/field';
import { Flash, Section } from '@/components/admin/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { destroy, index, store, update } from '@/routes/manage/roles';

type Role = {
    id: string;
    key: string;
    name: Record<string, string>;
    label: string;
    system: boolean;
    editable: boolean;
    people: number;
    permissions: Record<string, string>;
};

type Props = {
    roles: Role[];
    catalog: { key: string; module: string; label: string; locked: boolean }[];
    scopes: string[];
};

function RoleEditor({
    role,
    catalog,
    scopes,
}: {
    role: Role;
    catalog: Props['catalog'];
    scopes: string[];
}) {
    const { t } = useTrans();
    const [perms, setPerms] = useState<Record<string, string>>(
        role.permissions,
    );
    const modules = [...new Set(catalog.map((c) => c.module))];

    return (
        <div className="grid gap-3">
            {modules.map((m) => (
                <fieldset key={m} className="grid gap-1">
                    <legend className="text-xs font-medium text-muted-foreground uppercase">
                        {t(`module.${m}`)}
                    </legend>
                    {catalog
                        .filter((c) => c.module === m)
                        .map((c) => (
                            <div
                                key={c.key}
                                className="flex flex-wrap items-center justify-between gap-2 text-sm"
                            >
                                <label className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        disabled={!role.editable || c.locked}
                                        checked={c.key in perms}
                                        onChange={(e) => {
                                            const next = { ...perms };
                                            if (e.target.checked) {
                                                next[c.key] = 'all';
                                            } else {
                                                delete next[c.key];
                                            }
                                            setPerms(next);
                                        }}
                                    />
                                    {c.label}
                                    {c.locked && (
                                        <Badge variant="outline">
                                            {t('Owner only')}
                                        </Badge>
                                    )}
                                </label>
                                {c.key in perms && (
                                    <select
                                        className={`${selectClass} max-w-44`}
                                        disabled={!role.editable || c.locked}
                                        value={perms[c.key]}
                                        onChange={(e) =>
                                            setPerms({
                                                ...perms,
                                                [c.key]: e.target.value,
                                            })
                                        }
                                        aria-label={t('Where')}
                                    >
                                        {scopes.map((s) => (
                                            <option key={s} value={s}>
                                                {t(`scope.${s}`)}
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </div>
                        ))}
                </fieldset>
            ))}
            {role.editable && (
                <div className="flex gap-2">
                    <Button
                        onClick={() =>
                            router.put(
                                update.url(role.id),
                                { permissions: perms },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {t('Save role')}
                    </Button>
                    {!role.system && role.people === 0 && (
                        <Button
                            variant="ghost"
                            onClick={() =>
                                router.delete(destroy.url(role.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {t('Remove role')}
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}

/** What each role may do, and where; and the academy's own roles. */
export default function Roles({ roles, catalog, scopes }: Props) {
    const { t } = useTrans();
    const [open, setOpen] = useState<string | null>(null);

    return (
        <>
            <Head title={t('Roles and permissions')} />
            <div className="grid max-w-4xl gap-4 p-4">
                <Flash
                    messages={{
                        'role-saved': 'Role saved.',
                        'role-removed': 'Role removed.',
                    }}
                />
                <h1 className="text-xl font-semibold">
                    {t('Roles and permissions')}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        '"Where" limits a permission: the whole academy, the branch the person is assigned to, their own courses, courses they assist, their own record, or their children.',
                    )}
                </p>
                {roles.map((r) => (
                    <Section
                        key={r.id}
                        title={r.label}
                        description={`${r.people} ${t('people')}${r.system ? '' : ` · ${t('Custom role')}`}`}
                        actions={
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    setOpen(open === r.id ? null : r.id)
                                }
                            >
                                {t(
                                    open === r.id
                                        ? 'Hide'
                                        : r.editable
                                          ? 'Edit'
                                          : 'View',
                                )}
                            </Button>
                        }
                    >
                        {open === r.id && (
                            <RoleEditor
                                role={r}
                                catalog={catalog}
                                scopes={scopes}
                            />
                        )}
                    </Section>
                ))}
                <Section title={t('New role')}>
                    <Form
                        {...store.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="grid gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <Field
                                        id="role-key"
                                        label={t('Code')}
                                        error={errors.key}
                                        hint="exam_coordinator"
                                    >
                                        <Input
                                            id="role-key"
                                            name="key"
                                            dir="ltr"
                                            required
                                            pattern="[a-z][a-z0-9_]{2,40}"
                                        />
                                    </Field>
                                    <Field
                                        id="role-ar"
                                        label={t('Name in Arabic')}
                                        error={errors['name.ar']}
                                    >
                                        <Input
                                            id="role-ar"
                                            name="name[ar]"
                                            dir="rtl"
                                        />
                                    </Field>
                                    <Field
                                        id="role-en"
                                        label={t('Name in English')}
                                        error={errors['name.en']}
                                    >
                                        <Input
                                            id="role-en"
                                            name="name[en]"
                                            dir="ltr"
                                        />
                                    </Field>
                                </div>
                                <Field
                                    id="copy_from"
                                    label={t('Start from')}
                                    error={errors.copy_from}
                                >
                                    <select
                                        id="copy_from"
                                        name="copy_from"
                                        className={selectClass}
                                        defaultValue=""
                                    >
                                        <option value="">
                                            {t('No permissions')}
                                        </option>
                                        {roles
                                            .filter((r) => r.key !== 'owner')
                                            .map((r) => (
                                                <option
                                                    key={r.key}
                                                    value={r.key}
                                                >
                                                    {r.label}
                                                </option>
                                            ))}
                                    </select>
                                </Field>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="justify-self-start"
                                >
                                    {t('Create role')}
                                </Button>
                            </>
                        )}
                    </Form>
                </Section>
            </div>
        </>
    );
}

Roles.layout = {
    breadcrumbs: [{ title: 'Roles and permissions', href: index() }],
};
