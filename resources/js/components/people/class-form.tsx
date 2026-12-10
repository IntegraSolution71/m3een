import { Field, selectClass } from '@/components/academy/field';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';

export type ClassOptions = {
    ownOnly: boolean;
    teachers: { id: string; name: string }[];
    courses: { id: string; title: string }[];
    branches: { id: string; name: string | Record<string, string> }[];
};

type Values = {
    name?: string;
    course_id?: string | null;
    branch_id?: string | null;
    teacher_membership_id?: string | null;
    location?: string | null;
};

/** The fields of a class; used inside a <Form>. */
export function ClassFields({
    options,
    values = {},
    errors,
}: {
    options: ClassOptions;
    values?: Values;
    errors: Record<string, string>;
}) {
    const { t, locale } = useTrans();
    const label = (n: string | Record<string, string>) =>
        typeof n === 'string' ? n : (n[locale] ?? Object.values(n)[0] ?? '');

    return (
        <>
            <Field id="name" label={t('Class name')} error={errors.name}>
                <Input
                    id="name"
                    name="name"
                    defaultValue={values.name ?? ''}
                    required
                />
            </Field>
            <Field
                id="location"
                label={t('Room or place')}
                error={errors.location}
            >
                <Input
                    id="location"
                    name="location"
                    defaultValue={values.location ?? ''}
                />
            </Field>
            <Field
                id="course_id"
                label={t('Course (optional)')}
                error={errors.course_id}
            >
                <select
                    id="course_id"
                    name="course_id"
                    defaultValue={values.course_id ?? ''}
                    className={selectClass}
                >
                    <option value="">—</option>
                    {options.courses.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.title}
                        </option>
                    ))}
                </select>
            </Field>
            {!options.ownOnly && (
                <Field
                    id="teacher_membership_id"
                    label={t('Teacher')}
                    error={errors.teacher_membership_id}
                >
                    <select
                        id="teacher_membership_id"
                        name="teacher_membership_id"
                        defaultValue={values.teacher_membership_id ?? ''}
                        className={selectClass}
                    >
                        <option value="">—</option>
                        {options.teachers.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.name}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            {options.branches.length > 0 && (
                <Field
                    id="branch_id"
                    label={t('Branch')}
                    error={errors.branch_id}
                >
                    <select
                        id="branch_id"
                        name="branch_id"
                        defaultValue={values.branch_id ?? ''}
                        className={selectClass}
                    >
                        <option value="">—</option>
                        {options.branches.map((b) => (
                            <option key={b.id} value={b.id}>
                                {label(b.name)}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
        </>
    );
}
