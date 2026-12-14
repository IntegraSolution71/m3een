import { useState } from 'react';
import { useTrans } from '@/lib/i18n';

type Point = { day: string; value: number };

/**
 * One measure per day as thin bars (one series, so no legend). Bars use
 * the academy's primary colour; text stays in text colours. Hovering or
 * focusing a bar shows its day and value; the same numbers are in the
 * table under the charts. Days run in reading order (right to left in
 * Arabic).
 */
export function DailyBars({
    title,
    points,
}: {
    title: string;
    points: Point[];
}) {
    const { locale, t } = useTrans();
    const [active, setActive] = useState<number | null>(null);
    const max = Math.max(1, ...points.map((p) => p.value));
    const total = points.reduce((s, p) => s + p.value, 0);
    const fmt = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-GB');
    const dayFmt = new Intl.DateTimeFormat(
        locale === 'ar' ? 'ar-EG' : 'en-GB',
        {
            day: 'numeric',
            month: 'short',
        },
    );
    const height = 96;
    const shown = active !== null ? points[active] : null;

    return (
        <figure className="grid gap-2">
            <figcaption className="flex items-baseline justify-between gap-2 text-sm">
                <span className="font-medium">{title}</span>
                <span className="text-muted-foreground" aria-live="polite">
                    {shown
                        ? `${dayFmt.format(new Date(shown.day))}: ${fmt.format(shown.value)}`
                        : t('Total: :count', { count: fmt.format(total) })}
                </span>
            </figcaption>
            <div
                className="flex items-end gap-[2px] border-b border-border"
                style={{ height }}
                role="img"
                aria-label={`${title}: ${t('Total: :count', { count: fmt.format(total) })}`}
                onMouseLeave={() => setActive(null)}
            >
                {points.map((p, i) => {
                    const h =
                        p.value === 0
                            ? 0
                            : Math.max(2, (p.value / max) * height);

                    return (
                        <div
                            key={p.day}
                            className="flex h-full min-w-0 flex-1 items-end"
                            onMouseEnter={() => setActive(i)}
                            title={`${dayFmt.format(new Date(p.day))}: ${fmt.format(p.value)}`}
                        >
                            <div
                                className="w-full rounded-t-[4px]"
                                style={{
                                    height: h,
                                    backgroundColor: 'var(--primary)',
                                    opacity:
                                        active === null || active === i
                                            ? 1
                                            : 0.45,
                                }}
                            />
                        </div>
                    );
                })}
            </div>
        </figure>
    );
}
