import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useSiteTemplate } from '@/hooks/use-site-template';
import { useTrans } from '@/lib/i18n';
import { courses as coursesRoute } from '@/routes/site';
import { AcademyCourseCard, AcademyCourseRow } from './course-card';
import type { CourseCardData, PageBlock } from './types';

/** A responsive grid of course cards: 1, 2, 3 then 4 columns (3 at most beside a sidebar). */
export function CourseGrid({
    courses,
    narrow = false,
}: {
    courses: CourseCardData[];
    narrow?: boolean;
}) {
    const template = useSiteTemplate();

    // School lists courses as rows; Creator shows fewer, bigger cards.
    if (template === 'school') {
        return (
            <ul className="grid gap-3">
                {courses.map((course) => (
                    <li key={course.id}>
                        <AcademyCourseRow course={course} />
                    </li>
                ))}
            </ul>
        );
    }

    const large = template === 'creator';

    return (
        <ul
            className={
                large
                    ? 'grid gap-6 md:grid-cols-2'
                    : narrow
                      ? 'grid gap-5 sm:grid-cols-2 xl:grid-cols-3'
                      : 'grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'
            }
        >
            {courses.map((course) => (
                <li key={course.id}>
                    <AcademyCourseCard course={course} large={large} />
                </li>
            ))}
        </ul>
    );
}

/** The homepage's featured courses section. */
export function AcademyCourseGrid({
    block,
    courses,
}: {
    block: PageBlock;
    courses: CourseCardData[];
}) {
    const { t, isRtl } = useTrans();
    const Arrow = isRtl ? ArrowLeft : ArrowRight;

    if (courses.length === 0) {
        return null;
    }

    return (
        <section data-block="courses" className="site-container site-section">
            <SectionHeading
                title={block.heading || t('Featured courses')}
                description={block.body}
                action={
                    <Link
                        href={coursesRoute(
                            block.source === 'category' && block.category
                                ? { query: { category: block.category } }
                                : undefined,
                        )}
                        className="inline-flex items-center gap-1 font-semibold text-brand-secondary hover:underline"
                    >
                        {t('All courses')}
                        <Arrow className="size-4" aria-hidden="true" />
                    </Link>
                }
            />
            <CourseGrid courses={courses} />
        </section>
    );
}
