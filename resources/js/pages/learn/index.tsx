import { Head, Link } from '@inertiajs/react';
import { Award, BookOpen, GraduationCap } from 'lucide-react';
import { Flash } from '@/components/admin/ui';
import { CourseSuggestions } from '@/components/learning/course-suggestions';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index as examsIndex } from '@/routes/exams';
import { index as learnIndex, lesson as lessonRoute } from '@/routes/learn';
import { courses } from '@/routes/site';
import { show } from '@/routes/site/courses';

type Props = {
    enrollments: {
        id: string;
        status: string;
        has_access: boolean;
        progress_percent: number;
        expires_at: string | null;
        last_lesson_id: string | null;
        course: { title: string; slug: string; cover_url: string | null };
    }[];
    certificates: {
        serial: string;
        course_title: string;
        issued_at: string;
        url: string;
    }[];
};

/** The student's courses with their progress. */
export default function MyCourses({ enrollments, certificates }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('My courses')} />
            <div className="grid gap-4 p-4">
                <Flash
                    messages={{
                        'enrolled-with-coupon':
                            'You are enrolled. The coupon covered the whole price.',
                    }}
                />
                {enrollments.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <GraduationCap className="size-10" />
                        <p>{t('You are not enrolled in any course yet.')}</p>
                        <Button asChild variant="outline">
                            <Link href={courses()}>{t('Browse courses')}</Link>
                        </Button>
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {enrollments.map((e) => (
                            <div
                                key={e.id}
                                className="flex flex-col overflow-hidden rounded-xl border bg-card"
                            >
                                <div className="aspect-video bg-muted">
                                    {e.course.cover_url ? (
                                        <img
                                            src={e.course.cover_url}
                                            alt=""
                                            className="size-full object-cover"
                                        />
                                    ) : (
                                        <div className="flex size-full items-center justify-center text-[var(--brand-primary)]">
                                            <BookOpen className="size-10" />
                                        </div>
                                    )}
                                </div>
                                <div className="grid flex-1 gap-3 p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <h2 className="font-semibold">
                                            {e.course.title}
                                        </h2>
                                        {e.status === 'completed' && (
                                            <Badge>{t('Completed')}</Badge>
                                        )}
                                        {!e.has_access &&
                                            e.status !== 'completed' && (
                                                <Badge variant="outline">
                                                    {t('Access ended')}
                                                </Badge>
                                            )}
                                    </div>
                                    <div className="grid gap-1">
                                        <div className="flex justify-between text-xs text-muted-foreground">
                                            <span>{t('Progress')}</span>
                                            <span>{e.progress_percent}%</span>
                                        </div>
                                        <div
                                            className="h-2 overflow-hidden rounded-full bg-muted"
                                            role="progressbar"
                                            aria-valuenow={e.progress_percent}
                                            aria-valuemin={0}
                                            aria-valuemax={100}
                                        >
                                            <div
                                                className="h-full bg-[var(--brand-primary)]"
                                                style={{
                                                    width: `${e.progress_percent}%`,
                                                }}
                                            />
                                        </div>
                                        {e.expires_at && (
                                            <p className="text-xs text-muted-foreground">
                                                {t('Access until :date', {
                                                    date: formatDate(
                                                        e.expires_at,
                                                        locale,
                                                    ),
                                                })}
                                            </p>
                                        )}
                                    </div>
                                    <Button
                                        asChild
                                        variant={
                                            e.has_access ? 'default' : 'outline'
                                        }
                                        className="mt-auto"
                                    >
                                        <Link
                                            href={
                                                e.has_access && e.last_lesson_id
                                                    ? lessonRoute({
                                                          course: e.course.slug,
                                                          lesson: e.last_lesson_id,
                                                      })
                                                    : show(e.course.slug)
                                            }
                                        >
                                            {e.has_access
                                                ? e.progress_percent > 0
                                                    ? t('Continue learning')
                                                    : t('Start learning')
                                                : t('View course')}
                                        </Link>
                                    </Button>
                                    {e.has_access && (
                                        <Link
                                            href={examsIndex(e.course.slug)}
                                            className="text-center text-sm text-muted-foreground hover:underline"
                                        >
                                            {t('Exams')}
                                        </Link>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {enrollments.length > 0 && <CourseSuggestions />}

                {certificates.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            <Award className="size-5 text-[var(--brand-primary)]" />
                            {t('My certificates')}
                        </h2>
                        <ul className="grid gap-2 sm:grid-cols-2">
                            {certificates.map((c) => (
                                <li key={c.serial}>
                                    <a
                                        href={c.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="flex items-center justify-between gap-2 rounded-xl border bg-card p-3 hover:border-[var(--brand-primary)]"
                                    >
                                        <span className="font-medium">
                                            {c.course_title}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {formatDate(c.issued_at, locale)}
                                        </span>
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

MyCourses.layout = {
    breadcrumbs: [{ title: 'My courses', href: learnIndex() }],
};
