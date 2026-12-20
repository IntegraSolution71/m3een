import { Form, router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useState } from 'react';
import { textareaClass } from '@/components/academy/field';
import { RatingSummary, Stars } from '@/components/academy/site/stars';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { review } from '@/routes/site/courses';
import { destroy } from '@/routes/site/courses/review';

export type CourseReviewsData = {
    items: {
        id: string;
        rating: number;
        body: string | null;
        name: string;
        created_at: string;
    }[];
    breakdown: Record<string, number>;
    canReview: boolean;
    mine: { rating: number; body: string | null; hidden: boolean } | null;
};

/** Ratings summary, the student's own review form, and recent reviews. */
export function CourseReviews({
    slug,
    rating,
    data,
}: {
    slug: string;
    rating: { average: number; count: number } | null;
    data: CourseReviewsData;
}) {
    const { t, locale } = useTrans();
    const [stars, setStars] = useState(data.mine?.rating ?? 0);
    const [editing, setEditing] = useState(data.mine === null);
    const total = Object.values(data.breakdown).reduce((a, b) => a + b, 0);

    if (!data.canReview && data.items.length === 0) {
        return null;
    }

    return (
        <section className="grid gap-4" data-test="course-reviews">
            <h2 className="text-2xl font-bold text-brand">
                {t('Student reviews')}
            </h2>
            {rating && total > 0 && (
                <div className="grid gap-3 rounded-2xl border bg-card p-5 sm:grid-cols-[auto_1fr] sm:items-center sm:gap-6">
                    <div className="grid justify-items-start gap-1">
                        <RatingSummary rating={rating} />
                    </div>
                    <ul className="grid gap-1 text-sm">
                        {[5, 4, 3, 2, 1].map((n) => {
                            const count = data.breakdown[String(n)] ?? 0;

                            return (
                                <li
                                    key={n}
                                    className="grid grid-cols-[2rem_1fr_2rem] items-center gap-2"
                                >
                                    <span className="inline-flex items-center gap-0.5">
                                        {n}
                                        <Star
                                            aria-hidden="true"
                                            className="size-3 fill-amber-400 text-amber-400"
                                        />
                                    </span>
                                    <span className="h-2 overflow-hidden rounded-full bg-muted">
                                        <span
                                            className="block h-full rounded-full bg-amber-400"
                                            style={{
                                                width: `${total ? (count / total) * 100 : 0}%`,
                                            }}
                                        />
                                    </span>
                                    <span className="text-muted-foreground">
                                        {count}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}

            {data.canReview && (
                <div
                    className="grid gap-3 rounded-2xl border bg-card p-5"
                    data-test="my-review"
                >
                    {data.mine && !editing ? (
                        <>
                            <p className="font-semibold">{t('Your review')}</p>
                            <Stars value={data.mine.rating} />
                            {data.mine.body && (
                                <p className="text-sm whitespace-pre-line">
                                    {data.mine.body}
                                </p>
                            )}
                            {data.mine.hidden && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'The academy has hidden your review. Edit it to show it again.',
                                    )}
                                </p>
                            )}
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setEditing(true)}
                                >
                                    {t('Edit')}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="text-destructive"
                                    onClick={() =>
                                        confirm(t('Delete your review?')) &&
                                        router.delete(destroy.url(slug), {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    {t('Delete')}
                                </Button>
                            </div>
                        </>
                    ) : (
                        <Form
                            action={review.url(slug)}
                            method="put"
                            options={{ preserveScroll: true }}
                            onSuccess={() => setEditing(false)}
                            transform={(d) => ({ ...d, rating: stars })}
                            className="grid gap-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <p className="font-semibold">
                                        {t('Rate this course')}
                                    </p>
                                    <div
                                        className="flex gap-1"
                                        role="radiogroup"
                                        aria-label={t('Your rating')}
                                    >
                                        {[1, 2, 3, 4, 5].map((n) => (
                                            <button
                                                key={n}
                                                type="button"
                                                role="radio"
                                                aria-checked={stars === n}
                                                aria-label={t(':count stars', {
                                                    count: String(n),
                                                })}
                                                onClick={() => setStars(n)}
                                                className="rounded p-1 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            >
                                                <Star
                                                    aria-hidden="true"
                                                    className={cn(
                                                        'size-7',
                                                        stars >= n
                                                            ? 'fill-amber-400 text-amber-400'
                                                            : 'text-muted-foreground/50',
                                                    )}
                                                />
                                            </button>
                                        ))}
                                    </div>
                                    <InputError message={errors.rating} />
                                    <textarea
                                        name="body"
                                        maxLength={2000}
                                        defaultValue={data.mine?.body ?? ''}
                                        placeholder={t(
                                            'What did you like? What could be better? (optional)',
                                        )}
                                        aria-label={t('Your review')}
                                        className={textareaClass}
                                    />
                                    <InputError message={errors.body} />
                                    <div>
                                        <Button
                                            disabled={processing || stars === 0}
                                            data-test="save-review"
                                        >
                                            {t('Save review')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </div>
            )}

            {data.items.length > 0 && (
                <ul className="grid gap-3">
                    {data.items.map((r) => (
                        <li
                            key={r.id}
                            className="grid gap-1 rounded-2xl border bg-card p-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-semibold">{r.name}</span>
                                <span className="text-xs text-muted-foreground">
                                    {new Intl.DateTimeFormat(
                                        locale === 'ar' ? 'ar-EG' : 'en-GB',
                                        { dateStyle: 'medium' },
                                    ).format(new Date(r.created_at))}
                                </span>
                            </div>
                            <Stars value={r.rating} />
                            {r.body && (
                                <p className="text-sm whitespace-pre-line">
                                    {r.body}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
