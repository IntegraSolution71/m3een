import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * A price, with the earlier price struck through when the academy set a
 * higher "compare at" price. Free shows as a word, not 0.
 */
export function PriceTag({
    priceMinor,
    compareMinor,
    currency,
    isFree,
    size = 'md',
    className,
}: {
    priceMinor: number;
    compareMinor?: number | null;
    currency: string;
    isFree: boolean;
    size?: 'md' | 'lg';
    className?: string;
}) {
    const { t, locale } = useTrans();
    const discounted = !isFree && !!compareMinor && compareMinor > priceMinor;

    return (
        <span
            className={cn('inline-flex flex-wrap items-baseline gap-2', className)}
        >
            <span
                className={cn(
                    'font-bold text-brand',
                    size === 'lg' ? 'text-3xl' : 'text-lg',
                )}
                data-test="price"
            >
                {isFree ? t('Free') : formatPrice(priceMinor, currency, locale)}
            </span>
            {discounted && (
                <s
                    className={cn(
                        'text-muted-foreground',
                        size === 'lg' ? 'text-lg' : 'text-sm',
                    )}
                    data-test="compare-price"
                >
                    <span className="sr-only">{t('Was')} </span>
                    {formatPrice(compareMinor, currency, locale)}
                </s>
            )}
        </span>
    );
}

/** Whole-number percentage saved, or null when there is no discount. */
export function discountPercent(
    priceMinor: number,
    compareMinor?: number | null,
): number | null {
    if (!compareMinor || compareMinor <= priceMinor) {
        return null;
    }

    return Math.round(((compareMinor - priceMinor) / compareMinor) * 100);
}
