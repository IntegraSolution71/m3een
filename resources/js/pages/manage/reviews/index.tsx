import { Head, Link, router } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { selectClass } from '@/components/academy/field';
import { Stars } from '@/components/academy/site/stars';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index, settings, visibility } from '@/routes/manage/reviews';
import { show as courseShow } from '@/routes/site/courses';

type Review = {
    id: string;
    rating: number;
    body: string | null;
    course: { title: string; slug: string };
    student: string;
    hidden: boolean;
    hidden_reason: string | null;
    created_at: string;
};

type Props = {
    reviews: Review[];
    filters: { status?: string; rating?: string };
    enabled: boolean;
    canConfigure: boolean;
};

/** Students' reviews of the courses this staff member manages. */
export default function Reviews({
    reviews,
    filters,
    enabled,
    canConfigure,
}: Props) {
    const { t, locale } = useTrans();
    const filter = (patch: Record<string, string | undefined>) =>
        router.get(
            index.url({ query: { ...filters, ...patch } }),
            {},
            { preserveScroll: true, preserveState: true },
        );

    return (
        <>
            <Head title={t('Reviews')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">{t('Reviews')}</h1>
                    {canConfigure && (
                        <label className="ms-auto flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={enabled}
                                data-test="reviews-enabled"
                                onChange={(e) =>
                                    router.put(
                                        settings.url(),
                                        { enabled: e.target.checked },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                            {t('Students can review courses')}
                        </label>
                    )}
                </div>
                <StatusNote
                    messages={{
                        'review-hidden':
                            'Review hidden. It no longer counts in the average.',
                        'review-shown': 'Review shown again.',
                        'reviews-settings-saved': 'Saved.',
                    }}
                />
                {!enabled && (
                    <p className="rounded-lg border bg-muted/40 p-3 text-sm">
                        {t(
                            'Reviews are turned off: students cannot write them and course pages do not show them.',
                        )}
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <select
                        aria-label={t('Status')}
                        className={`${selectClass} w-auto`}
                        value={filters.status ?? ''}
                        onChange={(e) =>
                            filter({ status: e.target.value || undefined })
                        }
                    >
                        <option value="">{t('All reviews')}</option>
                        <option value="visible">{t('Shown')}</option>
                        <option value="hidden">{t('Hidden')}</option>
                    </select>
                    <select
                        aria-label={t('Stars')}
                        className={`${selectClass} w-auto`}
                        value={filters.rating ?? ''}
                        onChange={(e) =>
                            filter({ rating: e.target.value || undefined })
                        }
                    >
                        <option value="">{t('Any rating')}</option>
                        {[5, 4, 3, 2, 1].map((n) => (
                            <option key={n} value={n}>
                                {t(':count stars', { count: String(n) })}
                            </option>
                        ))}
                    </select>
                </div>
                {reviews.length === 0 ? (
                    <EmptyState title={t('No reviews yet.')} />
                ) : (
                    <div className="grid gap-3">
                        {reviews.map((r) => (
                            <Card key={r.id} data-test="review-row">
                                <CardContent className="grid gap-2 pt-6">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Stars value={r.rating} />
                                        <span className="font-semibold">
                                            {r.student}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            ·{' '}
                                            <Link
                                                href={courseShow(r.course.slug)}
                                                className="hover:underline"
                                            >
                                                {r.course.title}
                                            </Link>
                                        </span>
                                        {r.hidden && (
                                            <Badge variant="outline">
                                                {t('Hidden')}
                                            </Badge>
                                        )}
                                        <span className="ms-auto text-xs text-muted-foreground">
                                            {formatDateTime(
                                                r.created_at,
                                                locale,
                                            )}
                                        </span>
                                    </div>
                                    {r.body && (
                                        <p className="text-sm whitespace-pre-line">
                                            {r.body}
                                        </p>
                                    )}
                                    {r.hidden && r.hidden_reason && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('Reason')}: {r.hidden_reason}
                                        </p>
                                    )}
                                    <div>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                if (r.hidden) {
                                                    router.put(
                                                        visibility.url(r.id),
                                                        { hidden: false },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );

                                                    return;
                                                }

                                                const reason = prompt(
                                                    t(
                                                        'Why hide it? (optional, only staff see this)',
                                                    ),
                                                );
                                                if (reason !== null) {
                                                    router.put(
                                                        visibility.url(r.id),
                                                        {
                                                            hidden: true,
                                                            reason,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            {r.hidden ? (
                                                <Eye className="size-4" />
                                            ) : (
                                                <EyeOff className="size-4" />
                                            )}
                                            {r.hidden ? t('Show') : t('Hide')}
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

Reviews.layout = {
    breadcrumbs: [{ title: 'Reviews', href: index() }],
};
