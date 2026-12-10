import { Head, Link } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/lib/i18n';
import { edit, index } from '@/routes/manage/teachers';

type Props = {
    teachers: {
        id: string;
        name: string;
        email: string;
        roles: string[];
        headline: string | null;
        is_public: boolean;
        photo_url: string | null;
        courses_count: number;
    }[];
};

/** Everyone who teaches in the academy, with their public profile state. */
export default function Teachers({ teachers }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Teachers')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Teachers')}</h1>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {teachers.map((teacher) => (
                        <Link
                            key={teacher.id}
                            href={edit(teacher.id)}
                            className="flex gap-3 rounded-xl border bg-card p-4 hover:border-[var(--brand-primary)]"
                        >
                            {teacher.photo_url ? (
                                <img
                                    src={teacher.photo_url}
                                    alt=""
                                    className="size-14 rounded-full object-cover"
                                />
                            ) : (
                                <div className="flex size-14 shrink-0 items-center justify-center rounded-full bg-muted">
                                    <UserRound className="size-6 text-muted-foreground" />
                                </div>
                            )}
                            <div className="grid min-w-0 gap-1">
                                <span className="font-semibold">
                                    {teacher.name}
                                </span>
                                {teacher.headline && (
                                    <span className="truncate text-sm text-muted-foreground">
                                        {teacher.headline}
                                    </span>
                                )}
                                <div className="flex flex-wrap gap-1">
                                    {teacher.roles.map((r) => (
                                        <Badge key={r} variant="secondary">
                                            {t(`role.${r}`)}
                                        </Badge>
                                    ))}
                                    <Badge
                                        variant={
                                            teacher.is_public
                                                ? 'default'
                                                : 'outline'
                                        }
                                    >
                                        {teacher.is_public
                                            ? t('Shown on site')
                                            : t('Hidden')}
                                    </Badge>
                                </div>
                                <span className="text-xs text-muted-foreground">
                                    {t(':count courses', {
                                        count: teacher.courses_count,
                                    })}
                                </span>
                            </div>
                        </Link>
                    ))}
                </div>
            </div>
        </>
    );
}

Teachers.layout = {
    breadcrumbs: [{ title: 'Teachers', href: index() }],
};
