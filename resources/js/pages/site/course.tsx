import { Link, router, usePage } from '@inertiajs/react';
import {
    Award,
    BarChart3,
    BookOpen,
    CalendarDays,
    CheckCircle2,
    Clock,
    GraduationCap,
    Languages,
    ListChecks,
    PlayCircle,
    UserRound,
    Users,
} from 'lucide-react';
import { useLength } from '@/components/academy/site/course-card';
import { CourseGrid } from '@/components/academy/site/course-grid';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type { CourseCardData } from '@/components/academy/site/types';
import { RatingSummary } from '@/components/academy/site/stars';
import { CourseOutline } from '@/components/courses/course-outline';
import type { CourseReviewsData } from '@/components/courses/course-reviews';
import { CourseReviews } from '@/components/courses/course-reviews';
import InputError from '@/components/input-error';
import { TeacherCard } from '@/components/people/teacher-card';
import type { TeacherCardData } from '@/components/people/teacher-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { discountPercent, PriceTag } from '@/components/ui/price-tag';
import { SectionHeading } from '@/components/ui/section-heading';
import type { OutlineSection } from '@/lib/course';
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { ShareButtons } from '@/components/academy/site/share-buttons';
import { login, register } from '@/routes';
import { lesson as lessonRoute } from '@/routes/learn';
import { show as showBundle } from '@/routes/site/bundles';
import { BuyButtons } from '@/components/payments/order-status';
import { courses as coursesRoute } from '@/routes/site';
import { buy, enroll, show } from '@/routes/site/courses';
import { show as teacherRoute } from '@/routes/site/teachers';

type Props = {
    course: CourseCardData & {
        description: string | null;
        language: string;
        sequential: boolean;
        access_days: number | null;
        status: string;
        outcomes: string[];
        promo_video: string | null;
        requirements: string[];
        audience: string[];
        certificate_enabled?: boolean;
    };
    related: CourseCardData[];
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
    buyFor: { id: string; name: string }[];
    bundles: {
        title: string;
        slug: string;
        price_minor: number;
        currency: string;
    }[];
    /** Null when the academy turned reviews off. */
    reviews: CourseReviewsData | null;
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
    buyFor,
    related,
    reviews,
}: Props) {
    const { t, locale } = useTrans();
    const { auth, brand, errors } = usePage<{
        errors: Record<string, string>;
    }>().props;
    const lengthOf = useLength();
    const off = discountPercent(course.price_minor, course.compare_price_minor);
    const lessons = outline.flatMap((s) => s.lessons);
    const firstOpen =
        lessons.find((l) => l.id === enrollment?.last_lesson_id) ??
        lessons.find((l) => l.state === 'available') ??
        lessons[0];

    const action = () => {
        if (enrollment?.has_access || isStaff) {
            return firstOpen ? (
                <Button asChild size="xl" variant="brand" className="w-full">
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
                <div className="grid gap-2">
                    <Button asChild size="xl" variant="brand">
                        <Link href={register()}>
                            {course.is_free
                                ? t('Sign up to enroll')
                                : t('Sign up to buy')}
                        </Link>
                    </Button>
                    <Button asChild size="lg" variant="brand-outline">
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
                    buyFor={buyFor}
                />
            );
        }

        return (
            <Button
                size="xl"
                variant="brand"
                className="w-full"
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

    const length = lengthOf(course.duration_seconds);
    const lists = [
        {
            key: 'outcomes',
            title: t('What you will learn'),
            items: course.outcomes,
            icon: CheckCircle2,
        },
        {
            key: 'requirements',
            title: t('Requirements'),
            items: course.requirements,
            icon: ListChecks,
        },
        {
            key: 'audience',
            title: t('Who this course is for'),
            items: course.audience,
            icon: Users,
        },
    ].filter((l) => l.items.length > 0);

    const facts = [
        {
            icon: PlayCircle,
            label: t('Lessons'),
            value: String(lessons.length),
        },
        length
            ? { icon: Clock, label: t('Total length'), value: length }
            : null,
        {
            icon: BarChart3,
            label: t('Level'),
            value: t(`level.${course.level}`),
        },
        {
            icon: Languages,
            label: t('Language'),
            value: course.language === 'ar' ? 'العربية' : 'English',
        },
        course.access_days
            ? {
                  icon: CalendarDays,
                  label: t('Access'),
                  value: t(':count days', { count: course.access_days }),
              }
            : {
                  icon: CalendarDays,
                  label: t('Access'),
                  value: t('Lifetime access'),
              },
        course.certificate_enabled
            ? {
                  icon: Award,
                  label: t('Certificate'),
                  value: t('On completion'),
              }
            : null,
    ].filter((f) => f !== null);

    const enrolCard = (
        <div className="grid gap-4 rounded-2xl border bg-card p-5 shadow-md">
            <div className="aspect-video overflow-hidden rounded-xl bg-muted">
                {course.promo_video ? (
                    <iframe
                        src={course.promo_video}
                        title={t('Course video')}
                        className="size-full"
                        loading="lazy"
                        allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                        allowFullScreen
                        referrerPolicy="strict-origin-when-cross-origin"
                        data-test="promo-video"
                    />
                ) : course.cover_url ? (
                    <img
                        src={course.cover_url}
                        alt=""
                        className="size-full object-cover"
                        fetchPriority="high"
                    />
                ) : (
                    <div className="flex size-full items-center justify-center bg-linear-to-br from-brand/10 to-brand-accent/10 text-brand">
                        <BookOpen className="size-12" aria-hidden="true" />
                    </div>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <PriceTag
                    size="lg"
                    priceMinor={course.price_minor}
                    compareMinor={course.compare_price_minor}
                    currency={course.currency}
                    isFree={course.is_free}
                />
                {off !== null && (
                    <Badge variant="accent">
                        {t(':percent% off', { percent: off })}
                    </Badge>
                )}
            </div>
            {action()}
            <InputError message={errors.course} />
            {missingPrerequisites.length > 0 && !enrollment?.has_access && (
                <p className="text-sm text-muted-foreground">
                    {t('Complete these courses first: :courses', {
                        courses: missingPrerequisites.join('، '),
                    })}
                </p>
            )}
            <ul className="grid gap-2 border-t pt-4 text-sm">
                {facts.map((f) => (
                    <li
                        key={f.label}
                        className="flex items-center justify-between gap-3"
                    >
                        <span className="flex items-center gap-2 text-muted-foreground">
                            <f.icon className="size-4" aria-hidden="true" />
                            {f.label}
                        </span>
                        <span className="font-medium">{f.value}</span>
                    </li>
                ))}
            </ul>
            <div className="border-t pt-4">
                <ShareButtons title={course.title} />
            </div>
        </div>
    );

    return (
        <>
            <SiteMeta
                title={course.title}
                description={course.subtitle || course.description}
                image={course.cover_url}
                jsonLd={{
                    '@context': 'https://schema.org',
                    '@type': 'Course',
                    name: course.title,
                    description: (
                        course.subtitle ||
                        course.description ||
                        course.title
                    ).slice(0, 300),
                    inLanguage: course.language,
                    provider: brand
                        ? {
                              '@type': 'EducationalOrganization',
                              name: brand.name,
                          }
                        : undefined,
                    offers: {
                        '@type': 'Offer',
                        category: course.is_free ? 'Free' : 'Paid',
                        price: (course.price_minor / 100).toFixed(2),
                        priceCurrency: course.currency,
                    },
                }}
            />
            <section className="bg-brand text-brand-foreground">
                <div className="site-container grid gap-8 py-10 md:py-14 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid content-start gap-4">
                        <nav
                            aria-label={t('Breadcrumb')}
                            className="flex flex-wrap items-center gap-2 text-sm opacity-80"
                        >
                            <Link
                                href={coursesRoute()}
                                className="hover:underline"
                            >
                                {t('Courses')}
                            </Link>
                            {course.category && (
                                <>
                                    <span aria-hidden="true">/</span>
                                    <Link
                                        href={coursesRoute({
                                            query: {
                                                category: course.category.slug,
                                            },
                                        })}
                                        className="hover:underline"
                                    >
                                        {course.category.name}
                                    </Link>
                                </>
                            )}
                        </nav>
                        {course.status !== 'published' && (
                            <Badge
                                variant="outline"
                                className="w-fit border-white/40 text-inherit"
                            >
                                {t(`course_status.${course.status}`)}
                            </Badge>
                        )}
                        <h1
                            data-brand-heading=""
                            className="text-3xl leading-tight font-bold md:text-4xl"
                        >
                            {course.title}
                        </h1>
                        {course.subtitle && (
                            <p className="max-w-2xl text-lg opacity-90">
                                {course.subtitle}
                            </p>
                        )}
                        <RatingSummary rating={course.rating} />
                        {instructors.length > 0 && (
                            <p className="flex items-center gap-2 text-sm opacity-90">
                                <UserRound
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('Teacher')}:{' '}
                                <span className="font-semibold">
                                    {instructors.join('، ')}
                                </span>
                            </p>
                        )}
                        {enrollment?.has_access && (
                            <div className="grid max-w-sm gap-1">
                                <div className="flex justify-between text-sm">
                                    <span>{t('Your progress')}</span>
                                    <span>{enrollment.progress_percent}%</span>
                                </div>
                                <div
                                    className="h-2 overflow-hidden rounded-full bg-white/20"
                                    role="progressbar"
                                    aria-label={t('Your progress')}
                                    aria-valuenow={enrollment.progress_percent}
                                    aria-valuemin={0}
                                    aria-valuemax={100}
                                >
                                    <div
                                        className="h-full bg-brand-accent"
                                        style={{
                                            width: `${enrollment.progress_percent}%`,
                                        }}
                                    />
                                </div>
                                {enrollment.expires_at && (
                                    <p className="text-xs opacity-80">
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
                    {/* On wide screens the enrol card sits in the header band. */}
                    <aside className="relative hidden text-foreground lg:block">
                        <div className="absolute inset-x-0 top-0 z-10">
                            {enrolCard}
                        </div>
                    </aside>
                </div>
            </section>

            <div className="site-container grid gap-10 py-10 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <aside className="lg:hidden">{enrolCard}</aside>
                <div className="grid min-w-0 content-start gap-10">
                    {lists.length > 0 && lists[0].key === 'outcomes' && (
                        <ListBlock
                            title={lists[0].title}
                            items={lists[0].items}
                            icon={lists[0].icon}
                            boxed
                        />
                    )}
                    {course.description && (
                        <div className="grid gap-3">
                            <h2 className="text-2xl font-bold text-brand">
                                {t('About this course')}
                            </h2>
                            <p className="leading-relaxed whitespace-pre-line">
                                {course.description}
                            </p>
                        </div>
                    )}
                    <div className="grid gap-3">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 className="text-2xl font-bold text-brand">
                                {t('Course content')}
                            </h2>
                            <span className="text-sm text-muted-foreground">
                                {t(':count lessons', { count: lessons.length })}
                                {length && ` · ${length}`}
                            </span>
                        </div>
                        <CourseOutline
                            courseSlug={course.slug}
                            outline={outline}
                        />
                    </div>
                    {lists
                        .filter((l) => l.key !== 'outcomes')
                        .map((l) => (
                            <ListBlock
                                key={l.key}
                                title={l.title}
                                items={l.items}
                                icon={l.icon}
                            />
                        ))}
                    {teachers.length > 0 && (
                        <div className="grid gap-3">
                            <h2 className="text-2xl font-bold text-brand">
                                {t('Your teachers')}
                            </h2>
                            {teachers.map((teacher) => (
                                <TeacherCard key={teacher.id} teacher={teacher}>
                                    <Link
                                        href={teacherRoute(teacher.id)}
                                        className="text-sm font-semibold text-brand-secondary hover:underline"
                                    >
                                        {t('View profile')}
                                    </Link>
                                </TeacherCard>
                            ))}
                        </div>
                    )}
                    {reviews && (
                        <CourseReviews
                            slug={course.slug}
                            rating={course.rating ?? null}
                            data={reviews}
                        />
                    )}
                    {bundles.length > 0 && (
                        <div className="grid gap-3 rounded-2xl border bg-card p-5">
                            <h2 className="font-semibold">
                                {t('Also in these bundles')}
                            </h2>
                            <ul className="grid gap-2 text-sm">
                                {bundles.map((b) => (
                                    <li
                                        key={b.slug}
                                        className="flex justify-between gap-2"
                                    >
                                        <Link
                                            href={showBundle(b.slug)}
                                            className="font-medium text-brand-secondary hover:underline"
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
                        <div className="grid gap-2">
                            <h2 className="text-xl font-semibold">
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
                        </div>
                    )}
                </div>
                {/* Keeps the content column clear of the enrol card above it. */}
                <div
                    aria-hidden="true"
                    className="hidden lg:block lg:min-h-[30rem]"
                />
            </div>

            {related.length > 0 && (
                <section className="site-container site-section border-t">
                    <SectionHeading title={t('Related courses')} />
                    <CourseGrid courses={related} />
                </section>
            )}
        </>
    );
}

function ListBlock({
    title,
    items,
    icon: Icon,
    boxed = false,
}: {
    title: string;
    items: string[];
    icon: typeof CheckCircle2;
    boxed?: boolean;
}) {
    return (
        <div
            className={
                boxed
                    ? 'grid gap-4 rounded-2xl border bg-card p-6 shadow-xs'
                    : 'grid gap-3'
            }
        >
            <h2 className="text-2xl font-bold text-brand">{title}</h2>
            <ul className={boxed ? 'grid gap-3 sm:grid-cols-2' : 'grid gap-2'}>
                {items.map((item, i) => (
                    <li key={i} className="flex items-start gap-3">
                        <Icon
                            className="mt-1 size-5 shrink-0 text-brand-accent"
                            aria-hidden="true"
                        />
                        <span>{item}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
