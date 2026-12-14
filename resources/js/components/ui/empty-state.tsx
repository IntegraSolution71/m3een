import type { LucideIcon } from 'lucide-react';
import { Inbox } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** What a list shows when it has nothing in it: an icon, a line, and a next step. */
export function EmptyState({
    icon: Icon = Inbox,
    title,
    description,
    action,
    className,
}: {
    icon?: LucideIcon;
    title: ReactNode;
    description?: ReactNode;
    action?: ReactNode;
    className?: string;
}) {
    return (
        <div
            data-test="empty-state"
            className={cn(
                'flex flex-col items-center justify-center gap-3 rounded-2xl border border-dashed bg-card px-6 py-12 text-center',
                className,
            )}
        >
            <span className="flex size-12 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                <Icon className="size-6" aria-hidden="true" />
            </span>
            <p className="font-semibold">{title}</p>
            {description && (
                <p className="max-w-md text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            {action}
        </div>
    );
}
