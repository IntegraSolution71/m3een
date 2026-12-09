import { UserRound } from 'lucide-react';

export type TeacherCardData = {
    id: string;
    name: string;
    headline: string | null;
    bio: string | null;
    specialties: string | null;
    photo_url: string | null;
};

/** A teacher's public card on the academy site. */
export function TeacherCard({
    teacher,
    children,
}: {
    teacher: TeacherCardData;
    children?: React.ReactNode;
}) {
    return (
        <article className="flex gap-4 rounded-xl border bg-card p-4">
            {teacher.photo_url ? (
                <img
                    src={teacher.photo_url}
                    alt=""
                    className="size-20 shrink-0 rounded-full object-cover"
                />
            ) : (
                <div className="flex size-20 shrink-0 items-center justify-center rounded-full bg-muted">
                    <UserRound className="size-8 text-muted-foreground" />
                </div>
            )}
            <div className="grid min-w-0 content-start gap-1">
                <h3 className="font-semibold">{teacher.name}</h3>
                {teacher.headline && (
                    <p className="text-sm text-[var(--brand-primary)]">
                        {teacher.headline}
                    </p>
                )}
                {teacher.specialties && (
                    <p className="text-xs text-muted-foreground">
                        {teacher.specialties}
                    </p>
                )}
                {teacher.bio && (
                    <p className="text-sm whitespace-pre-line text-muted-foreground">
                        {teacher.bio}
                    </p>
                )}
                {children}
            </div>
        </article>
    );
}
