import { Form, Head, Link } from '@inertiajs/react';
import { BookOpen, Plus, Tags, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { index as categories } from '@/routes/manage/categories';
import { edit, index, store } from '@/routes/manage/courses';
import { index as students } from '@/routes/manage/courses/students';

type Props = {
    courses: {
        id: string;
        title: string;
        slug: string;
        status: 'draft' | 'published' | 'archived';
        visibility: string;
        price_minor: number;
        currency: string;
        lessons_count: number;
        students_count: number;
        cover_url: string | null;
    }[];
};

const statusVariant = {
    published: 'default',
    draft: 'outline',
    archived: 'secondary',
} as const;

/** The courses this person may manage. */
export default function ManageCourses({ courses }: Props) {
    const { t, locale } = useTrans();
    const permissions = usePage().props.auth.membership?.permissions ?? [];

    return (
        <>
            <Head title={t('Courses')} />
            <div className="grid gap-4 p-4">
                <Card>
                    <CardHeader>
                        <CardTitle>{t('New course')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...store.form()}
                            className="flex flex-wrap items-start gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid flex-1 gap-1">
                                        <Input
                                            name="title"
                                            required
                                            maxLength={200}
                                            placeholder={t('Course title')}
                                            aria-label={t('Course title')}
                                        />
                                        <InputError message={errors.title} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        <Plus className="size-4" />
                                        {t('Create course')}
                                    </Button>
                                    {permissions.includes(
                                        'courses.publish',
                                    ) && (
                                        <Button asChild variant="outline">
                                            <Link href={categories()}>
                                                <Tags className="size-4" />
                                                {t('Categories and subjects')}
                                            </Link>
                                        </Button>
                                    )}
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                {courses.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <BookOpen className="size-10" />
                        <p>
                            {t(
                                'No courses yet. Create your first course above.',
                            )}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-start text-muted-foreground">
                                <tr>
                                    <th className="p-3 text-start font-medium">
                                        {t('Course')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Status')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Price')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Lessons')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Students')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {courses.map((c) => (
                                    <tr key={c.id} className="border-t">
                                        <td className="p-3">
                                            <Link
                                                href={edit(c.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {c.title}
                                            </Link>
                                        </td>
                                        <td className="p-3">
                                            <Badge
                                                variant={
                                                    statusVariant[c.status]
                                                }
                                            >
                                                {t(`course_status.${c.status}`)}
                                            </Badge>
                                        </td>
                                        <td className="p-3">
                                            {c.price_minor === 0
                                                ? t('Free')
                                                : formatPrice(
                                                      c.price_minor,
                                                      c.currency,
                                                      locale,
                                                  )}
                                        </td>
                                        <td className="p-3 tabular-nums">
                                            {c.lessons_count}
                                        </td>
                                        <td className="p-3">
                                            <Link
                                                href={students(c.id)}
                                                className="inline-flex items-center gap-1 hover:underline"
                                            >
                                                <Users className="size-4" />
                                                <span className="tabular-nums">
                                                    {c.students_count}
                                                </span>
                                            </Link>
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

ManageCourses.layout = {
    breadcrumbs: [{ title: 'Courses', href: index() }],
};
