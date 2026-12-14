import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import { teachers as teachersRoute } from '@/routes/site';
import { AcademyInstructorCard } from './instructor-card';
import type { PageBlock, TeacherCardData } from './types';

export function AcademyInstructorSection({
    block,
    teachers,
}: {
    block: PageBlock;
    teachers: TeacherCardData[];
}) {
    const { t, isRtl } = useTrans();
    const Arrow = isRtl ? ArrowLeft : ArrowRight;

    if (teachers.length === 0) {
        return null;
    }

    return (
        <section data-block="teachers" className="site-container site-section">
            <SectionHeading
                title={block.heading || t('Our teachers')}
                description={block.body}
                action={
                    <Link
                        href={teachersRoute()}
                        className="inline-flex items-center gap-1 font-semibold text-brand-secondary hover:underline"
                    >
                        {t('All teachers')}
                        <Arrow className="size-4" aria-hidden="true" />
                    </Link>
                }
            />
            <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                {teachers.map((teacher) => (
                    <li key={teacher.id}>
                        <AcademyInstructorCard teacher={teacher} />
                    </li>
                ))}
            </ul>
        </section>
    );
}
