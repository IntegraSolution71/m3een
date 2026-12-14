import { Link } from '@inertiajs/react';
import { BookOpen, Clock, PlayCircle } from 'lucide-react';
import { discountPercent, PriceTag } from '@/components/ui/price-tag';
import { useTrans } from '@/lib/i18n';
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
            <div className="flex flex-1 flex-col gap-2 p-4">
                {course.category && (
                    <span className="text-xs font-semibold text-brand-accent">
                        {course.category.name}
                    </span>
                )}
                <H
                    data-brand-heading=""
                    className="line-clamp-2 text-base leading-snug font-semibold group-hover:text-brand"
                >
                    {course.title}
                </H>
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
