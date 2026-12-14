import { Link } from '@inertiajs/react';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/site/teachers';
import type { TeacherCardData } from './types';

/** A teacher's card: photo (or initial), name, specialty, short bio, courses. */
export function AcademyInstructorCard({
    teacher,
}: {
    teacher: TeacherCardData;
}) {
    const { t } = useTrans();

    return (
        <Link
            href={show(teacher.id)}
            data-test="teacher-card"
            className="group flex h-full flex-col items-center gap-2 rounded-2xl border bg-card p-6 text-center shadow-xs transition hover:-translate-y-0.5 hover:shadow-md"
        >
            {teacher.photo_url ? (
                <img
                    src={teacher.photo_url}
                    alt=""
                    className="size-24 rounded-full object-cover ring-4 ring-brand/10"
                    loading="lazy"
                />
            ) : (
                <span
                    aria-hidden="true"
                    className="flex size-24 items-center justify-center rounded-full bg-brand/10 text-3xl font-bold text-brand"
                >
                    {teacher.name.trim().charAt(0)}
                </span>
            )}
            <h3
                data-brand-heading=""
                className="mt-2 text-lg font-semibold group-hover:text-brand"
            >
                {teacher.name}
            </h3>
            {(teacher.headline || teacher.specialties) && (
                <p className="text-sm font-semibold text-brand-accent">
                    {teacher.headline || teacher.specialties}
                </p>
            )}
            {teacher.bio && (
                <p className="line-clamp-3 text-sm text-muted-foreground">
                    {teacher.bio}
                </p>
            )}
            {!!teacher.courses_count && (
                <p className="mt-auto pt-2 text-sm text-muted-foreground">
                    {t(':count courses', { count: teacher.courses_count })}
                </p>
            )}
        </Link>
    );
}
