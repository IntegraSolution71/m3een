import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { Field } from '@/components/academy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { edit, index as courses } from '@/routes/manage/courses';
import { reinstate, revoke, store } from '@/routes/manage/courses/students';
import {
    issue as issueCertificate,
    revoke as revokeCertificate,
} from '@/routes/manage/courses/students/certificate';

type Props = {
    course: {
        id: string;
        title: string;
        price_minor: number;
        currency: string;
        certificate_enabled: boolean;
    };
    canManage: boolean;
    enrollments: {
        id: string;
        name: string;
        email: string;
        source: string;
        status: 'active' | 'completed' | 'expired' | 'revoked';
        progress_percent: number;
        starts_at: string;
        expires_at: string | null;
        completed_at: string | null;
        last_activity_at: string | null;
        from_bundle: boolean;
        certificate: { serial: string; valid: boolean; url: string } | null;
    }[];
};

/** A course's students, their progress, and manual enrollment. */
export default function CourseStudents({
    course,
    canManage,
    enrollments,
}: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;

    return (
        <>
            <Head title={`${t('Students')} - ${course.title}`} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    <Link href={edit(course.id)} className="hover:underline">
                        {course.title}
                    </Link>
                    {' · '}
                    {t('Students')}
                </h1>
                {canManage && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Enroll a student')}</CardTitle>
                            <CardDescription>
                                {course.price_minor > 0
                                    ? t(
                                          'Online payment arrives soon. Until then, enroll students who paid you directly.',
                                      )
                                    : t(
                                          'Students can also enroll themselves from the course page.',
                                      )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {flash.status === 'student-enrolled' && (
                                <p
                                    role="status"
                                    className="mb-3 text-sm text-green-700 dark:text-green-300"
                                >
                                    {t('The student is enrolled.')}
                                </p>
                            )}
                            <Form
                                {...store.form(course.id)}
                                options={{ preserveScroll: true }}
                                resetOnSuccess
                                className="grid items-end gap-3 sm:grid-cols-[1fr_12rem_auto]"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="email"
                                            label={t("Student's email")}
                                            error={errors.email}
                                        >
                                            <Input
                                                id="email"
                                                name="email"
                                                type="email"
                                                dir="ltr"
                                                required
                                            />
                                        </Field>
                                        <Field
                                            id="expires_at"
                                            label={t('Access until (optional)')}
                                            error={errors.expires_at}
                                        >
                                            <Input
                                                id="expires_at"
                                                name="expires_at"
                                                type="date"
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
                        </CardContent>
                    </Card>
                )}

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="p-3 text-start font-medium">
                                    {t('Student')}
                                </th>
                                <th className="p-3 text-start font-medium">
                                    {t('Status')}
                                </th>
                                <th className="p-3 text-start font-medium">
                                    {t('Progress')}
                                </th>
                                <th className="p-3 text-start font-medium">
                                    {t('Enrolled')}
                                </th>
                                <th className="p-3 text-start font-medium">
                                    {t('Last activity')}
                                </th>
                                <th className="p-3 text-start font-medium">
                                    {t('Certificate')}
                                </th>
                                {canManage && <th className="p-3" />}
                            </tr>
                        </thead>
                        <tbody>
                            {enrollments.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="p-6 text-center text-muted-foreground"
                                    >
                                        {t('No students yet.')}
                                    </td>
                                </tr>
                            )}
                            {enrollments.map((e) => (
                                <tr key={e.id} className="border-t">
                                    <td className="p-3">
                                        <div className="font-medium">
                                            {e.name}
                                        </div>
                                        <div
                                            dir="ltr"
                                            className="text-start text-xs text-muted-foreground"
                                        >
                                            {e.email}
                                        </div>
                                    </td>
                                    <td className="p-3">
                                        <Badge
                                            variant={
                                                e.status === 'revoked'
                                                    ? 'outline'
                                                    : 'secondary'
                                            }
                                        >
                                            {t(`enrollment_status.${e.status}`)}
                                        </Badge>
                                        <div className="mt-1 text-xs text-muted-foreground">
                                            {t(`enrollment_source.${e.source}`)}
                                            {e.from_bundle &&
                                                ` · ${t('via a bundle')}`}
                                        </div>
                                    </td>
                                    <td className="p-3 tabular-nums">
                                        {e.progress_percent}%
                                    </td>
                                    <td className="p-3">
                                        {formatDate(e.starts_at, locale)}
                                        {e.expires_at && (
                                            <div className="text-xs text-muted-foreground">
                                                {t('Until :date', {
                                                    date: formatDate(
                                                        e.expires_at,
                                                        locale,
                                                    ),
                                                })}
                                            </div>
                                        )}
                                    </td>
                                    <td className="p-3">
                                        {formatDate(e.last_activity_at, locale)}
                                    </td>
                                    <td className="p-3">
                                        {e.certificate ? (
                                            <div className="flex flex-wrap items-center gap-2">
                                                <a
                                                    href={e.certificate.url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    dir="ltr"
                                                    className="font-mono text-xs hover:underline"
                                                >
                                                    {e.certificate.serial}
                                                </a>
                                                {!e.certificate.valid && (
                                                    <Badge variant="outline">
                                                        {t('Revoked')}
                                                    </Badge>
                                                )}
                                                {canManage &&
                                                    (e.certificate.valid ? (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() => {
                                                                if (
                                                                    window.confirm(
                                                                        t(
                                                                            'Revoke this certificate? Its page will show it as revoked.',
                                                                        ),
                                                                    )
                                                                ) {
                                                                    router.delete(
                                                                        revokeCertificate.url(
                                                                            {
                                                                                course: course.id,
                                                                                enrollment:
                                                                                    e.id,
                                                                            },
                                                                        ),
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    );
                                                                }
                                                            }}
                                                        >
                                                            {t('Revoke')}
                                                        </Button>
                                                    ) : (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                router.post(
                                                                    issueCertificate.url(
                                                                        {
                                                                            course: course.id,
                                                                            enrollment:
                                                                                e.id,
                                                                        },
                                                                    ),
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            {t('Restore')}
                                                        </Button>
                                                    ))}
                                            </div>
                                        ) : (
                                            canManage &&
                                            e.status !== 'revoked' && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            issueCertificate.url(
                                                                {
                                                                    course: course.id,
                                                                    enrollment:
                                                                        e.id,
                                                                },
                                                            ),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {t('Issue')}
                                                </Button>
                                            )
                                        )}
                                    </td>
                                    {canManage && (
                                        <td className="p-3 text-end">
                                            {e.status === 'revoked' ||
                                            e.status === 'expired' ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            reinstate.url({
                                                                course: course.id,
                                                                enrollment:
                                                                    e.id,
                                                            }),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {t('Restore access')}
                                                </Button>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        router.post(
                                                            revoke.url({
                                                                course: course.id,
                                                                enrollment:
                                                                    e.id,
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
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

CourseStudents.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
