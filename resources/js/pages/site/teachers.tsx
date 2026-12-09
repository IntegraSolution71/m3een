import { Head, Link } from '@inertiajs/react';
import { TeacherCard } from '@/components/people/teacher-card';
import type { TeacherCardData } from '@/components/people/teacher-card';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/site/courses';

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
            <Head title={t('Our teachers')} />
            <section className="mx-auto grid w-full max-w-5xl gap-6 px-4 py-10">
                <h1 className="text-3xl font-bold">{t('Our teachers')}</h1>
                {teachers.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t('Teacher profiles will appear here soon.')}
                    </p>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {teachers.map((teacher) => (
                            <TeacherCard key={teacher.id} teacher={teacher}>
                                {teacher.courses.length > 0 && (
                                    <ul className="mt-2 flex flex-wrap gap-2 text-sm">
                                        {teacher.courses.map((c) => (
                                            <li key={c.slug}>
                                                <Link
                                                    href={show(c.slug)}
                                                    className="rounded-full bg-muted px-3 py-1 hover:underline"
                                                >
                                                    {c.title}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </TeacherCard>
                        ))}
                    </div>
                )}
            </section>
        </>
    );
}
