import { Form, Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { destroy, index, status, update } from '@/routes/manage/bundles';
import { revoke, store as enroll } from '@/routes/manage/bundles/students';
import { edit as editCourse } from '@/routes/manage/courses';

type Props = {
    bundle: {
        id: string;
        slug: string;
        title: string;
        description: string | null;
        status: 'draft' | 'published' | 'archived';
        price_minor: number;
        currency: string;
        access_days: number | null;
        renews: boolean;
        public_url: string;
    };
    courseIds: string[];
    courses: {
        id: string;
        title: string;
        status: string;
        price_minor: number;
        currency: string;
    }[];
    canEnroll: boolean;
    students: {
        id: string;
        name: string;
        email: string;
        active: boolean;
        courses: number;
        until: string | null;
    }[];
};

const currencies = [
    'EGP',
    'SAR',
    'AED',
    'KWD',
    'QAR',
    'BHD',
    'OMR',
    'JOD',
    'USD',
    'EUR',
];

/** Editing a bundle: details, courses, price, status and students. */
export default function BundleEdit({
    bundle,
    courseIds,
    courses,
    canEnroll,
    students,
}: Props) {
    const { t, locale } = useTrans();
    const [selected, setSelected] = useState<string[]>(courseIds);
    const byId = Object.fromEntries(courses.map((c) => [c.id, c]));
    const separate = selected.reduce(
        (sum, id) =>
            sum +
            (byId[id]?.currency === bundle.currency ? byId[id].price_minor : 0),
        0,
    );

    return (
        <>
            <Head title={bundle.title} />
            <div className="grid max-w-4xl gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{bundle.title}</h1>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant={
                                bundle.status === 'published'
                                    ? 'default'
                                    : 'secondary'
                            }
                        >
                            {t(`course_status.${bundle.status}`)}
                        </Badge>
                        {bundle.status === 'published' && (
                            <Button asChild variant="outline" size="sm">
                                <a
                                    href={bundle.public_url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <ExternalLink className="size-4" />
                                    {t('View on site')}
                                </a>
                            </Button>
                        )}
                        {bundle.status !== 'published' ? (
                            <Button
                                size="sm"
                                onClick={() =>
                                    router.put(
                                        status.url(bundle.id),
                                        { status: 'published' },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t('Publish')}
                            </Button>
                        ) : (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.put(
                                        status.url(bundle.id),
                                        { status: 'draft' },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t('Unpublish')}
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        t(
                                            'Delete this bundle? Students keep the courses they were enrolled in.',
                                        ),
                                    )
                                ) {
                                    router.delete(destroy.url(bundle.id));
                                }
                            }}
                        >
                            <Trash2 className="size-4" />
                            {t('Delete')}
                        </Button>
                    </div>
                </div>
                <StatusNote
                    messages={{
                        'bundle-saved': 'Saved.',
                        'bundle-created': 'Bundle created.',
                        'student-enrolled': 'The student is enrolled.',
                        'enrollment-revoked': 'Access ended.',
                    }}
                />

                <Card>
                    <CardContent className="pt-6">
                        <Form
                            {...update.form(bundle.id)}
                            options={{ preserveScroll: true }}
                            className="grid gap-4 sm:grid-cols-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <InputError
                                        message={
                                            (errors as Record<string, string>)
                                                .status
                                        }
                                        className="sm:col-span-2"
                                    />
                                    <Field
                                        id="title"
                                        label={t('Title')}
                                        error={errors.title}
                                    >
                                        <Input
                                            id="title"
                                            name="title"
                                            defaultValue={bundle.title}
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="slug"
                                        label={t('Address (slug)')}
                                        error={errors.slug}
                                    >
                                        <Input
                                            id="slug"
                                            name="slug"
                                            defaultValue={bundle.slug}
                                            dir="ltr"
                                            required
                                        />
                                    </Field>
                                    <div className="sm:col-span-2">
                                        <Field
                                            id="description"
                                            label={t('Description')}
                                            error={errors.description}
                                        >
                                            <textarea
                                                id="description"
                                                name="description"
                                                defaultValue={
                                                    bundle.description ?? ''
                                                }
                                                className={textareaClass}
                                            />
                                        </Field>
                                    </div>
                                    <Field
                                        id="price"
                                        label={t('Price')}
                                        hint={t('0 makes the bundle free.')}
                                        error={errors.price}
                                    >
                                        <Input
                                            id="price"
                                            name="price"
                                            type="number"
                                            min={0}
                                            step="0.01"
                                            defaultValue={
                                                bundle.price_minor / 100
                                            }
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="currency"
                                        label={t('Currency')}
                                        error={errors.currency}
                                    >
                                        <select
                                            id="currency"
                                            name="currency"
                                            defaultValue={bundle.currency}
                                            className={selectClass}
                                        >
                                            {currencies.map((c) => (
                                                <option key={c} value={c}>
                                                    {c}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field
                                        id="access_days"
                                        label={t(
                                            'Access period in days (optional)',
                                        )}
                                        hint={t(
                                            "Overrides each course's own access period.",
                                        )}
                                        error={errors.access_days}
                                    >
                                        <Input
                                            id="access_days"
                                            name="access_days"
                                            type="number"
                                            min={1}
                                            max={3650}
                                            defaultValue={
                                                bundle.access_days ?? ''
                                            }
                                        />
                                    </Field>
                                    <div className="grid gap-1 sm:col-span-2">
                                        <input
                                            type="hidden"
                                            name="renews"
                                            value="0"
                                        />
                                        <label className="flex items-start gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                name="renews"
                                                value="1"
                                                className="mt-0.5 size-4"
                                                data-test="bundle-renews"
                                                defaultChecked={bundle.renews}
                                            />
                                            <span>
                                                <span className="font-medium">
                                                    {t(
                                                        'Sell as a monthly membership',
                                                    )}
                                                </span>
                                                <span className="block text-muted-foreground">
                                                    {t(
                                                        'Students pay the price for each access period above (for example 30 days). They can renew in the last week of a period, and the new period starts when the current one ends. They get a reminder three days before the end.',
                                                    )}
                                                </span>
                                            </span>
                                        </label>
                                        <InputError message={errors.renews} />
                                    </div>
                                    <fieldset className="grid gap-2 sm:col-span-2">
                                        <legend className="mb-2 text-sm font-medium">
                                            {t('Courses in this bundle')}
                                        </legend>
                                        {courses.length === 0 && (
                                            <p className="text-sm text-muted-foreground">
                                                {t('Create courses first.')}
                                            </p>
                                        )}
                                        {courses.map((c) => (
                                            <label
                                                key={c.id}
                                                className="flex items-center justify-between gap-2 rounded-md border p-2 text-sm"
                                            >
                                                <span className="flex items-center gap-2">
                                                    <input
                                                        type="checkbox"
                                                        name="course_ids[]"
                                                        value={c.id}
                                                        checked={selected.includes(
                                                            c.id,
                                                        )}
                                                        onChange={(e) =>
                                                            setSelected((s) =>
                                                                e.target.checked
                                                                    ? [
                                                                          ...s,
                                                                          c.id,
                                                                      ]
                                                                    : s.filter(
                                                                          (
                                                                              id,
                                                                          ) =>
                                                                              id !==
                                                                              c.id,
                                                                      ),
                                                            )
                                                        }
                                                        className="size-4 accent-[var(--brand-primary)]"
                                                    />
                                                    <Link
                                                        href={editCourse(c.id)}
                                                        className="hover:underline"
                                                    >
                                                        {c.title}
                                                    </Link>
                                                    {c.status !==
                                                        'published' && (
                                                        <Badge variant="outline">
                                                            {t(
                                                                `course_status.${c.status}`,
                                                            )}
                                                        </Badge>
                                                    )}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {c.price_minor === 0
                                                        ? t('Free')
                                                        : formatPrice(
                                                              c.price_minor,
                                                              c.currency,
                                                              locale,
                                                          )}
                                                </span>
                                            </label>
                                        ))}
                                        <InputError
                                            message={
                                                errors.course_ids ??
                                                (
                                                    errors as Record<
                                                        string,
                                                        string
                                                    >
                                                )['course_ids.0']
                                            }
                                        />
                                        {separate > 0 && (
                                            <p className="text-xs text-muted-foreground">
                                                {t(
                                                    'Bought separately: :price',
                                                    {
                                                        price: formatPrice(
                                                            separate,
                                                            bundle.currency,
                                                            locale,
                                                        ),
                                                    },
                                                )}
                                            </p>
                                        )}
                                    </fieldset>
                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Save')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Students')}</CardTitle>
                        {bundle.price_minor > 0 && (
                            <CardDescription>
                                {t(
                                    'Online payment arrives soon. Until then, enroll students who paid you directly.',
                                )}
                            </CardDescription>
                        )}
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {canEnroll && (
                            <Form
                                {...enroll.form(bundle.id)}
                                options={{ preserveScroll: true }}
                                resetOnSuccess
                                className="flex flex-wrap items-end gap-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="email"
                                            label={t("Student's email")}
                                            error={
                                                errors.email ??
                                                (
                                                    errors as Record<
                                                        string,
                                                        string
                                                    >
                                                ).bundle
                                            }
                                        >
                                            <Input
                                                id="email"
                                                name="email"
                                                type="email"
                                                dir="ltr"
                                                required
                                                className="w-72"
                                            />
                                        </Field>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            <UserPlus className="size-4" />
                                            {t('Enroll')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                        {students.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No students yet.')}
                            </p>
                        ) : (
                            <ul className="grid gap-2">
                                {students.map((s) => (
                                    <li
                                        key={s.id}
                                        className="flex items-center justify-between gap-2 text-sm"
                                    >
                                        <span>
                                            <span className="font-medium">
                                                {s.name}
                                            </span>
                                            <span
                                                dir="ltr"
                                                className="ms-2 text-xs text-muted-foreground"
                                            >
                                                {s.email}
                                            </span>
                                            {s.active && s.until && (
                                                <span className="ms-2 text-xs text-muted-foreground">
                                                    {t('Until :date', {
                                                        date: formatDate(
                                                            s.until,
                                                            locale,
                                                        ),
                                                    })}
                                                </span>
                                            )}
                                            {!s.active && (
                                                <Badge
                                                    variant="outline"
                                                    className="ms-2"
                                                >
                                                    {t('Access ended')}
                                                </Badge>
                                            )}
                                        </span>
                                        {canEnroll && s.active && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        revoke.url({
                                                            bundle: bundle.id,
                                                            student: s.id,
                                                        }),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {t('End access')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

BundleEdit.layout = {
    breadcrumbs: [{ title: 'Bundles', href: index() }],
};
