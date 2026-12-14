import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * The heading of a page section: an optional eyebrow, the title, a short
 * line under it, and an optional action (a "see all" link) on the far side.
 */
export function SectionHeading({
    title,
    description,
    eyebrow,
    action,
    as: Tag = 'h2',
    align = 'start',
    className,
}: {
    title: ReactNode;
    description?: ReactNode;
    eyebrow?: ReactNode;
    action?: ReactNode;
    as?: 'h1' | 'h2' | 'h3';
    align?: 'start' | 'center';
    className?: string;
}) {
    return (
        <div
            className={cn(
                'mb-6 flex flex-wrap items-end justify-between gap-4 md:mb-8',
                align === 'center' && 'flex-col items-center text-center',
                className,
            )}
        >
            <div
                className={cn(
                    'grid max-w-2xl gap-2',
                    align === 'center' && 'justify-items-center',
                )}
            >
                {eyebrow && (
                    <span className="text-sm font-semibold text-brand-accent">
                        {eyebrow}
                    </span>
                )}
                <Tag
                    data-brand-heading=""
                    className="text-2xl font-bold tracking-tight text-brand md:text-3xl"
                >
                    {title}
                </Tag>
                {description && (
                    <p className="text-muted-foreground md:text-lg">
                        {description}
                    </p>
                )}
            </div>
            {action}
        </div>
    );
}
