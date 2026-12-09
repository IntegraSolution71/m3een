import { Form, Head, Link } from '@inertiajs/react';
import { Package, Plus } from 'lucide-react';
import { Field } from '@/components/academy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { edit, index, store } from '@/routes/manage/bundles';

type Props = {
    bundles: {
        id: string;
        slug: string;
        title: string;
        status: string;
        price_minor: number;
        currency: string;
        courses_count: number;
        students_count: number;
    }[];
};

/** Course bundles (packages). */
export default function Bundles({ bundles }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Bundles')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Bundles')}</h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'A bundle groups several courses under one price. Enrolling in a bundle enrolls the student in each of its courses.',
                    )}
                </p>
                <Form
                    {...store.form()}
                    className="flex flex-wrap items-end gap-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <Field
                                id="title"
                                label={t('New bundle title')}
                                error={errors.title}
                            >
                                <Input
                                    id="title"
                                    name="title"
                                    required
                                    className="w-72"
                                />
                            </Field>
                            <Button type="submit" disabled={processing}>
                                <Plus className="size-4" />
                                {t('Create bundle')}
                            </Button>
                        </>
                    )}
                </Form>

                {bundles.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <Package className="size-10" />
                        <p>{t('No bundles yet.')}</p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="p-3 text-start font-medium">
                                        {t('Bundle')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Status')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Price')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Courses')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Students')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {bundles.map((b) => (
                                    <tr key={b.id} className="border-t">
                                        <td className="p-3">
                                            <Link
                                                href={edit(b.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {b.title}
                                            </Link>
                                        </td>
                                        <td className="p-3">
                                            <Badge
                                                variant={
                                                    b.status === 'published'
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {t(`course_status.${b.status}`)}
                                            </Badge>
                                        </td>
                                        <td className="p-3">
                                            {b.price_minor === 0
                                                ? t('Free')
                                                : formatPrice(
                                                      b.price_minor,
                                                      b.currency,
                                                      locale,
                                                  )}
                                        </td>
                                        <td className="p-3 tabular-nums">
                                            {b.courses_count}
                                        </td>
                                        <td className="p-3 tabular-nums">
                                            {b.students_count}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

Bundles.layout = {
    breadcrumbs: [{ title: 'Bundles', href: index() }],
};
