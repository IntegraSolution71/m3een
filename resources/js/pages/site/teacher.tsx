import { Link } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { CourseGrid } from '@/components/academy/site/course-grid';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type {
    CourseCardData,
    TeacherCardData,
} from '@/components/academy/site/types';
import { EmptyState } from '@/components/ui/empty-state';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import { teachers as teachersRoute } from '@/routes/site';

type Props = {
    teacher: TeacherCardData;
    courses: CourseCardData[];
};

/** One teacher's public profile and their courses. */
export default function SiteTeacher({ teacher, courses }: Props) {
    const { t } = useTrans();

    return (
        <>
            <SiteMeta
                title={teacher.name}
                description={teacher.headline || teacher.bio}
                image={teacher.photo_url}
                jsonLd={{
                    '@context': 'https://schema.org',
                    '@type': 'Person',
                    name: teacher.name,
                    jobTitle: teacher.headline ?? undefined,
                    description: teacher.bio ?? undefined,
                }}
            />
            <section className="border-b bg-card">
                <div className="site-container grid gap-6 py-10 md:grid-cols-[auto_minmax(0,1fr)] md:items-center">
                    {teacher.photo_url ? (
                        <img
                            src={teacher.photo_url}
                            alt=""
                            className="size-32 rounded-full object-cover ring-4 ring-brand/10 md:size-40"
                        />
                    ) : (
                        <span
                            aria-hidden="true"
                            className="flex size-32 items-center justify-center rounded-full bg-brand/10 text-5xl font-bold text-brand md:size-40"
                        >
                            {teacher.name.trim().charAt(0)}
                        </span>
                    )}
                    <div className="grid gap-2">
                        <Link
                            href={teachersRoute()}
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            {t('Our teachers')}
                        </Link>
                        <h1
                            data-brand-heading=""
                            className="text-3xl font-bold text-brand md:text-4xl"
                        >
                            {teacher.name}
                        </h1>
                        {teacher.headline && (
                            <p className="text-lg font-semibold text-brand-accent">
                                {teacher.headline}
                            </p>
                        )}
                        {teacher.specialties && (
                            <p className="text-muted-foreground">
                                {teacher.specialties}
                            </p>
                        )}
                        {teacher.bio && (
                            <p className="max-w-3xl leading-relaxed whitespace-pre-line">
                                {teacher.bio}
                            </p>
                        )}
                    </div>
                </div>
            </section>
            <section className="site-container site-section">
                <SectionHeading
                    title={t('Courses by :name', { name: teacher.name })}
                />
                {courses.length === 0 ? (
                    <EmptyState
                        icon={BookOpen}
                        title={t('New courses are coming soon.')}
                    />
                ) : (
                    <CourseGrid courses={courses} />
                )}
            </section>
        </>
    );
}
