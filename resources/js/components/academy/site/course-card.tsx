import { Link } from '@inertiajs/react';
import { BookOpen, Clock, PlayCircle } from 'lucide-react';
import { discountPercent, PriceTag } from '@/components/ui/price-tag';
import { RatingSummary } from '@/components/academy/site/stars';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { show } from '@/routes/site/courses';
import type { CourseCardData } from './types';

/** Hours and minutes in words ("3 h 20 min"), for course lengths. */
export function useLength() {
    const { t } = useTrans();

    return (seconds?: number | null) => {
        if (!seconds) {
            return null;
        }

        const h = Math.floor(seconds / 3600);
        const m = Math.round((seconds % 3600) / 60);

        return h > 0
            ? m > 0
                ? t(':h h :m min', { h, m })
                : t(':h h', { h })
            : t(':m min', { m: Math.max(1, m) });
    };
}

/**
 * A course in the academy's catalogue: cover, category, title, teacher,
 * lessons, length and price. The whole card is one link; the "view"
 * label is part of it, so keyboard users meet one tab stop per course.
 */
export function AcademyCourseCard({
    course,
    headingLevel: H = 'h3',
    large = false,
}: {
    course: CourseCardData;
    headingLevel?: 'h2' | 'h3';
    /** Creator's bigger cards: two to a row, larger title. */
    large?: boolean;
}) {
    const { t } = useTrans();
    const length = useLength()(course.duration_seconds);
    const off = discountPercent(course.price_minor, course.compare_price_minor);

    return (
        <Link
            href={show(course.slug)}
            data-test="course-card"
            className="group flex h-full flex-col overflow-hidden rounded-2xl border bg-card shadow-xs transition hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring"
        >
            <div className="relative aspect-video overflow-hidden bg-muted">
                {course.cover_url ? (
                    <img
                        src={course.cover_url}
                        alt=""
                        className="size-full object-cover transition duration-300 group-hover:scale-[1.03]"
                        loading="lazy"
                        decoding="async"
                    />
                ) : (
                    <div className="flex size-full items-center justify-center bg-linear-to-br from-brand/10 to-brand-accent/10 text-brand">
                        <BookOpen className="size-10" aria-hidden="true" />
                    </div>
                )}
                {off !== null && (
                    <span className="absolute start-3 top-3 rounded-full bg-brand-accent px-2.5 py-1 text-xs font-bold text-brand-accent-foreground">
                        {t(':percent% off', { percent: off })}
                    </span>
                )}
            </div>
            <div
                className={cn(
                    'flex flex-1 flex-col gap-2',
                    large ? 'p-6' : 'p-4',
                )}
            >
                {course.category && (
                    <span className="text-xs font-semibold text-brand-accent">
                        {course.category.name}
                    </span>
                )}
                <H
                    data-brand-heading=""
                    className={cn(
                        'line-clamp-2 leading-snug font-semibold group-hover:text-brand',
                        large ? 'text-xl' : 'text-base',
                    )}
                >
                    {course.title}
                </H>
                {large && course.subtitle && (
                    <p className="line-clamp-2 text-muted-foreground">
                        {course.subtitle}
                    </p>
                )}
                {course.teachers && course.teachers.length > 0 && (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <span
                            aria-hidden="true"
                            className="flex size-6 items-center justify-center rounded-full bg-brand/10 text-xs font-bold text-brand"
                        >
                            {course.teachers[0].trim().charAt(0)}
                        </span>
                        <span className="truncate">
                            {course.teachers.join('، ')}
                        </span>
                    </p>
                )}
                <RatingSummary rating={course.rating} />
                <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                    <span className="inline-flex items-center gap-1">
                        <PlayCircle className="size-4" aria-hidden="true" />
                        {t(':count lessons', { count: course.lessons_count })}
                    </span>
                    {length && (
                        <span className="inline-flex items-center gap-1">
                            <Clock className="size-4" aria-hidden="true" />
                            {length}
                        </span>
                    )}
                </p>
                <div className="mt-auto flex items-center justify-between gap-2 border-t pt-3">
                    <PriceTag
                        priceMinor={course.price_minor}
                        compareMinor={course.compare_price_minor}
                        currency={course.currency}
                        isFree={course.is_free}
                    />
                    <span className="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-brand-foreground transition group-hover:bg-brand/90">
                        {course.is_free ? t('Start free') : t('Enroll now')}
                    </span>
                </div>
            </div>
        </Link>
    );
}

/**
 * School's catalogue row: a small cover beside the title, details and
 * price, like a timetable or prospectus listing. One link per course.
 */
export function AcademyCourseRow({
    course,
    headingLevel: H = 'h3',
}: {
    course: CourseCardData;
    headingLevel?: 'h2' | 'h3';
}) {
    const { t } = useTrans();
    const length = useLength()(course.duration_seconds);
    const off = discountPercent(course.price_minor, course.compare_price_minor);

    return (
        <Link
            href={show(course.slug)}
            data-test="course-card"
            data-variant="row"
            className="group grid grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-4 rounded-lg border bg-card p-3 transition hover:border-brand/40 focus-visible:ring-2 focus-visible:ring-ring sm:grid-cols-[10rem_minmax(0,1fr)_auto] sm:gap-5"
        >
            <div className="relative aspect-video overflow-hidden rounded-md bg-muted">
                {course.cover_url ? (
                    <img
                        src={course.cover_url}
                        alt=""
                        className="size-full object-cover"
                        loading="lazy"
                        decoding="async"
                    />
                ) : (
                    <div className="flex size-full items-center justify-center bg-brand/10 text-brand">
                        <BookOpen className="size-7" aria-hidden="true" />
                    </div>
                )}
            </div>
            <div className="grid min-w-0 gap-1">
                {course.category && (
                    <span className="text-xs font-semibold text-brand-secondary">
                        {course.category.name}
                    </span>
                )}
                <H
                    data-brand-heading=""
                    className="truncate text-base font-semibold group-hover:text-brand"
                >
                    {course.title}
                </H>
                <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                    {course.teachers && course.teachers.length > 0 && (
                        <span className="truncate">
                            {course.teachers.join('، ')}
                        </span>
                    )}
                    <span className="inline-flex items-center gap-1">
                        <PlayCircle className="size-4" aria-hidden="true" />
                        {t(':count lessons', { count: course.lessons_count })}
                    </span>
                    {length && (
                        <span className="hidden items-center gap-1 sm:inline-flex">
                            <Clock className="size-4" aria-hidden="true" />
                            {length}
                        </span>
                    )}
                </p>
            </div>
            <div className="col-span-2 flex items-center justify-between gap-3 border-t pt-3 sm:col-span-1 sm:grid sm:justify-items-end sm:border-t-0 sm:pt-0">
                <span className="flex items-center gap-2">
                    {off !== null && (
                        <span className="rounded bg-brand-accent px-1.5 py-0.5 text-xs font-bold text-brand-accent-foreground">
                            {t(':percent% off', { percent: off })}
                        </span>
                    )}
                    <PriceTag
                        priceMinor={course.price_minor}
                        compareMinor={course.compare_price_minor}
                        currency={course.currency}
                        isFree={course.is_free}
                    />
                </span>
                <span className="rounded-md bg-brand px-3 py-1.5 text-sm font-semibold text-brand-foreground">
                    {course.is_free ? t('Start free') : t('Enroll now')}
                </span>
            </div>
        </Link>
    );
}
