import { GraduationCap } from 'lucide-react';
import { AcademyInstructorCard } from '@/components/academy/site/instructor-card';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type { TeacherCardData } from '@/components/academy/site/types';
import { EmptyState } from '@/components/ui/empty-state';
import { useTrans } from '@/lib/i18n';

type Props = {
    teachers: (TeacherCardData & {
        courses: { title: string; slug: string }[];
    })[];
};

/** The academy's teachers, as the academy chose to show them. */
export default function SiteTeachers({ teachers }: Props) {
    const { t } = useTrans();

    return (
        <>
            <SiteMeta title={t('Our teachers')} />
            <section className="border-b bg-card">
                <div className="site-container py-8 md:py-10">
                    <h1
                        data-brand-heading=""
                        className="text-3xl font-bold text-brand md:text-4xl"
                    >
                        {t('Our teachers')}
                    </h1>
                </div>
            </section>
            <section className="site-container site-section">
                {teachers.length === 0 ? (
                    <EmptyState
                        icon={GraduationCap}
                        title={t('Teacher profiles will appear here soon.')}
                    />
                ) : (
                    <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {teachers.map((teacher) => (
                            <li key={teacher.id}>
                                <AcademyInstructorCard
                                    teacher={{
                                        ...teacher,
                                        courses_count: teacher.courses.length,
                                    }}
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </>
    );
}
