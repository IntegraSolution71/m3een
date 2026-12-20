import { Star } from 'lucide-react';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Five stars filled to the nearest half of a rating, with a label for screen readers. */
export function Stars({
    value,
    className,
}: {
    value: number;
    className?: string;
}) {
    const { t } = useTrans();
    const rounded = Math.round(value * 2) / 2;

    return (
        <span
            className={cn('inline-flex items-center gap-0.5', className)}
            role="img"
            aria-label={t(':rating out of 5 stars', {
                rating: String(value),
            })}
        >
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    aria-hidden="true"
                    className={cn(
                        'size-4',
                        rounded >= n
                            ? 'fill-amber-400 text-amber-400'
                            : rounded >= n - 0.5
                              ? 'fill-amber-400/50 text-amber-400'
                              : 'text-muted-foreground/40',
                    )}
                />
            ))}
        </span>
    );
}

/** "4.6 ★★★★★ (12)" as shown on course cards and pages. */
export function RatingSummary({
    rating,
    className,
}: {
    rating: { average: number; count: number } | null | undefined;
    className?: string;
}) {
    const { t, locale } = useTrans();

    if (!rating) {
        return null;
    }

    return (
        <span
            className={cn('inline-flex items-center gap-1 text-sm', className)}
            data-test="rating"
        >
            <span className="font-semibold">
                {rating.average.toLocaleString(
                    locale === 'ar' ? 'ar-EG' : 'en',
                    { minimumFractionDigits: 1, maximumFractionDigits: 1 },
                )}
            </span>
            <Stars value={rating.average} />
            <span className="opacity-80">
                ({t(':count reviews', { count: String(rating.count) })})
            </span>
        </span>
    );
}
