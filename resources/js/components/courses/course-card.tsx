import { Link } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/site/courses';

export type CourseCardData = {
    id: string;
    slug: string;
    title: string;
    subtitle: string | null;
    level: string;
    price_minor: number;
    currency: string;
    is_free: boolean;
    cover_url: string | null;
    lessons_count: number;
    category: { name: string; slug: string } | null;
};

export function CourseCard({ course }: { course: CourseCardData }) {
    const { t, locale } = useTrans();

    return (
        <Link
            href={show(course.slug)}
            className="group flex flex-col overflow-hidden rounded-xl border bg-card shadow-xs transition hover:shadow-md"
        >
            <div className="aspect-video bg-muted">
                {course.cover_url ? (
                    <img
                        src={course.cover_url}
                        alt=""
                        className="size-full object-cover"
                        loading="lazy"
                    />
                ) : (
                    <div className="flex size-full items-center justify-center text-[var(--brand-primary)]">
                        <BookOpen className="size-10" />
                    </div>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-2 p-4">
                {course.category && (
                    <span className="text-xs text-muted-foreground">
                        {course.category.name}
                    </span>
                )}
                <h2 className="font-semibold group-hover:underline">
                    {course.title}
                </h2>
                {course.subtitle && (
                    <p className="line-clamp-2 text-sm text-muted-foreground">
                        {course.subtitle}
                    </p>
                )}
                <div className="mt-auto flex items-center justify-between gap-2 pt-2 text-sm">
                    <span className="text-muted-foreground">
                        {t(':count lessons', { count: course.lessons_count })}
                    </span>
                    {course.is_free ? (
                        <Badge>{t('Free')}</Badge>
                    ) : (
                        <span className="font-semibold">
                            {formatPrice(
                                course.price_minor,
                                course.currency,
                                locale,
                            )}
                        </span>
                    )}
                </div>
            </div>
        </Link>
    );
}
