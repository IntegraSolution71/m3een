import { Head, Link, router, usePage } from '@inertiajs/react';
import { BookOpen, GraduationCap, PlayCircle } from 'lucide-react';
import { CourseOutline } from '@/components/courses/course-outline';
import type { CourseCardData } from '@/components/courses/course-card';
import InputError from '@/components/input-error';
import { TeacherCard } from '@/components/people/teacher-card';
import type { TeacherCardData } from '@/components/people/teacher-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { OutlineSection } from '@/lib/course';
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { login, register } from '@/routes';
import { lesson as lessonRoute } from '@/routes/learn';
import { show as showBundle } from '@/routes/site/bundles';
import { BuyButtons } from '@/components/payments/order-status';
import { buy, enroll, show } from '@/routes/site/courses';

type Props = {
    course: CourseCardData & {
        description: string | null;
        language: string;
        sequential: boolean;
        access_days: number | null;
        status: string;
    };
    instructors: string[];
    outline: OutlineSection[];
    enrollment: {
        status: string;
        has_access: boolean;
        progress_percent: number;
        expires_at: string | null;
        last_lesson_id: string | null;
    } | null;
    missingPrerequisites: string[];
    prerequisites: { title: string; slug: string }[];
    isStaff: boolean;
    teachers: TeacherCardData[];
    paymentOptions: string[];
    bundles: {
        title: string;
        slug: string;
        price_minor: number;
        currency: string;
    }[];
};

/** A course's public page: description, outline and how to join. */
export default function SiteCourse({
    course,
    instructors,
    outline,
    enrollment,
    missingPrerequisites,
    prerequisites,
    isStaff,
    teachers,
    bundles,
    paymentOptions,
}: Props) {
    const { t, locale } = useTrans();
    const { auth, errors } = usePage<{ errors: Record<string, string> }>()
        .props;
    const lessons = outline.flatMap((s) => s.lessons);
    const firstOpen =
        lessons.find((l) => l.id === enrollment?.last_lesson_id) ??
        lessons.find((l) => l.state === 'available') ??
        lessons[0];

    const action = () => {
        if (enrollment?.has_access || isStaff) {
            return firstOpen ? (
                <Button asChild size="lg">
                    <Link
                        href={lessonRoute({
                            course: course.slug,
                            lesson: firstOpen.id,
                        })}
                    >
                        <PlayCircle className="size-5" />
                        {enrollment && enrollment.progress_percent > 0
                            ? t('Continue learning')
                            : t('Start learning')}
                    </Link>
                </Button>
            ) : null;
        }

        if (enrollment?.status === 'revoked') {
            return (
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Your access to this course was ended by the academy. Please contact them.',
                    )}
                </p>
            );
        }

        if (!auth.user) {
            return (
                <div className="flex flex-wrap gap-2">
                    <Button asChild size="lg">
                        <Link href={register()}>
                            {course.is_free
                                ? t('Sign up to enroll')
                                : t('Sign up to buy')}
                        </Link>
                    </Button>
                    <Button asChild size="lg" variant="outline">
                        <Link href={login()}>{t('Log in')}</Link>
                    </Button>
                </div>
            );
        }

        if (!course.is_free) {
            return missingPrerequisites.length > 0 ? null : (
                <BuyButtons
                    url={buy.url(course.slug)}
                    options={paymentOptions}
                    error={errors.payment}
                    couponError={errors.coupon}
                />
            );
        }

        return (
            <Button
                size="lg"
                disabled={missingPrerequisites.length > 0}
                onClick={() =>
                    router.post(
                        enroll.url(course.slug),
                        {},
                        { preserveScroll: true },
                    )
                }
            >
                <GraduationCap className="size-5" />
                {t('Enroll for free')}
            </Button>
        );
    };

    return (
        <>
            <Head title={course.title} />
            <section className="border-b bg-muted/40">
                <div className="mx-auto grid max-w-6xl gap-8 px-4 py-10 md:grid-cols-[1fr_20rem]">
                    <div className="grid content-start gap-4">
                        {course.status !== 'published' && (
                            <Badge variant="outline" className="w-fit">
                                {t(`course_status.${course.status}`)}
                            </Badge>
                        )}
                        <h1 className="text-3xl font-bold">{course.title}</h1>
                        {course.subtitle && (
                            <p className="text-lg text-muted-foreground">
                                {course.subtitle}
                            </p>
                        )}
                        <dl className="flex flex-wrap gap-x-6 gap-y-1 text-sm text-muted-foreground">
                            {instructors.length > 0 && (
                                <div className="flex gap-1">
                                    <dt>{t('Teacher')}:</dt>
                                    <dd>{instructors.join('، ')}</dd>
                                </div>
                            )}
                            <div className="flex gap-1">
                                <dt>{t('Level')}:</dt>
                                <dd>{t(`level.${course.level}`)}</dd>
                            </div>
                            <div className="flex gap-1">
                                <dt>{t('Lessons')}:</dt>
                                <dd>{lessons.length}</dd>
                            </div>
                            {course.access_days && (
                                <div className="flex gap-1">
                                    <dt>{t('Access')}:</dt>
                                    <dd>
                                        {t(':count days', {
                                            count: course.access_days,
                                        })}
                                    </dd>
                                </div>
                            )}
                        </dl>
                        {enrollment?.has_access && (
                            <div className="grid max-w-sm gap-1">
                                <div className="flex justify-between text-sm">
                                    <span>{t('Your progress')}</span>
                                    <span>{enrollment.progress_percent}%</span>
                                </div>
                                <div
                                    className="h-2 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    aria-valuenow={enrollment.progress_percent}
                                    aria-valuemin={0}
                                    aria-valuemax={100}
                                >
                                    <div
                                        className="h-full bg-[var(--brand-primary)]"
                                        style={{
                                            width: `${enrollment.progress_percent}%`,
                                        }}
                                    />
                                </div>
                                {enrollment.expires_at && (
                                    <p className="text-xs text-muted-foreground">
                                        {t('Access until :date', {
                                            date: formatDate(
                                                enrollment.expires_at,
                                                locale,
                                            ),
                                        })}
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                    <aside className="grid content-start gap-4 rounded-xl border bg-card p-4 shadow-xs">
                        <div className="aspect-video overflow-hidden rounded-lg bg-muted">
                            {course.cover_url ? (
                                <img
                                    src={course.cover_url}
                                    alt=""
                                    className="size-full object-cover"
                                />
                            ) : (
                                <div className="flex size-full items-center justify-center text-[var(--brand-primary)]">
                                    <BookOpen className="size-12" />
                                </div>
                            )}
                        </div>
                        <p className="text-2xl font-bold">
                            {course.is_free
                                ? t('Free')
                                : formatPrice(
                                      course.price_minor,
                                      course.currency,
                                      locale,
                                  )}
                        </p>
                        {action()}
                        <InputError message={errors.course} />
                        {missingPrerequisites.length > 0 &&
                            !enrollment?.has_access && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Complete these courses first: :courses',
                                        {
                                            courses:
                                                missingPrerequisites.join('، '),
                                        },
                                    )}
                                </p>
                            )}
                    </aside>
                </div>
            </section>
            <section className="mx-auto grid max-w-6xl gap-10 px-4 py-10 md:grid-cols-[1fr_20rem]">
                <div className="grid content-start gap-8">
                    {course.description && (
                        <div className="grid gap-2">
                            <h2 className="text-xl font-semibold">
                                {t('About this course')}
                            </h2>
                            <p className="leading-relaxed whitespace-pre-line">
                                {course.description}
                            </p>
                        </div>
                    )}
                    <div className="grid gap-3">
                        <h2 className="text-xl font-semibold">
                            {t('Course content')}
                        </h2>
                        <CourseOutline
                            courseSlug={course.slug}
                            outline={outline}
                        />
                    </div>
                    {teachers.length > 0 && (
                        <div className="grid gap-3">
                            <h2 className="text-xl font-semibold">
                                {t('Your teachers')}
                            </h2>
                            {teachers.map((teacher) => (
                                <TeacherCard
                                    key={teacher.id}
                                    teacher={teacher}
                                />
                            ))}
                        </div>
                    )}
                </div>
                {(prerequisites.length > 0 || bundles.length > 0) && (
                    <aside className="grid content-start gap-2">
                        {bundles.length > 0 && (
                            <div className="mb-4 grid gap-2 rounded-xl border p-4">
                                <h2 className="font-semibold">
                                    {t('Also in these bundles')}
                                </h2>
                                <ul className="grid gap-1 text-sm">
                                    {bundles.map((b) => (
                                        <li
                                            key={b.slug}
                                            className="flex justify-between gap-2"
                                        >
                                            <Link
                                                href={showBundle(b.slug)}
                                                className="underline"
                                            >
                                                {b.title}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {b.price_minor === 0
                                                    ? t('Free')
                                                    : formatPrice(
                                                          b.price_minor,
                                                          b.currency,
                                                          locale,
                                                      )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {prerequisites.length > 0 && (
                            <>
                                <h2 className="font-semibold">
                                    {t('Before you start')}
                                </h2>
                                <ul className="list-disc ps-5 text-sm">
                                    {prerequisites.map((p) => (
                                        <li key={p.slug}>
                                            <Link
                                                href={show(p.slug)}
                                                className="underline"
                                            >
                                                {p.title}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </aside>
                )}
            </section>
        </>
    );
}
