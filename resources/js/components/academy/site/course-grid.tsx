import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import { courses as coursesRoute } from '@/routes/site';
import { AcademyCourseCard } from './course-card';
import type { CourseCardData, PageBlock } from './types';

/** A responsive grid of course cards: 1, 2, 3 then 4 columns (3 at most beside a sidebar). */
export function CourseGrid({
    courses,
    narrow = false,
}: {
    courses: CourseCardData[];
    narrow?: boolean;
}) {
    return (
        <ul
            className={
                narrow
                    ? 'grid gap-5 sm:grid-cols-2 xl:grid-cols-3'
                    : 'grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'
            }
        >
            {courses.map((course) => (
                <li key={course.id}>
                    <AcademyCourseCard course={course} />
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
