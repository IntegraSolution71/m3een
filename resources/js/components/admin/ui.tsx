import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';

/** A titled card used across the console and the institution pages. */
export function Section({
    title,
    description,
    actions,
    children,
}: {
    title: string;
    description?: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-2">
                <div className="grid gap-1">
                    <CardTitle>{title}</CardTitle>
                    {description && (
                        <CardDescription>{description}</CardDescription>
                    )}
                </div>
                {actions}
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

/** A plain table; headers are English keys translated here. */
export function Table({
    headers,
    children,
    empty,
}: {
    headers: string[];
    children: ReactNode;
    empty?: boolean;
}) {
    const { t } = useTrans();

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <thead className="text-muted-foreground">
                    <tr>
                        {headers.map((h) => (
                            <th key={h} className="p-1 text-start font-medium">
                                {t(h)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>{children}</tbody>
            </table>
            {empty && (
                <p className="p-2 text-sm text-muted-foreground">
                    {t('Nothing here yet.')}
                </p>
            )}
        </div>
    );
}

export function Cell({
    children,
    ltr,
    end,
}: {
    children: ReactNode;
    ltr?: boolean;
    end?: boolean;
}) {
    return (
        <td
            className={`p-1 align-top ${end ? 'text-end' : ''}`}
            dir={ltr ? 'ltr' : undefined}
        >
            {children}
        </td>
    );
}

/** A date and time in the viewer's language, or a dash. */
export function When({ at }: { at: string | null | undefined }) {
    const { locale } = useTrans();

    if (!at) {
        return <>—</>;
    }

    return (
        <time dateTime={at}>
            {new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
                dateStyle: 'medium',
                timeStyle: 'short',
            }).format(new Date(at))}
        </time>
    );
}

const tones: Record<
    string,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    active: 'default',
    trial: 'secondary',
    past_due: 'destructive',
    read_only: 'destructive',
    suspended: 'destructive',
    cancelled: 'outline',
    failed: 'destructive',
    pending: 'secondary',
    open: 'default',
    answered: 'secondary',
    closed: 'outline',
    requested: 'secondary',
    declined: 'outline',
    revoked: 'outline',
    withdrawn: 'outline',
    expired: 'outline',
    accepted: 'default',
    urgent: 'destructive',
    high: 'destructive',
    normal: 'secondary',
    low: 'outline',
};

/** A status word as a badge; the label is "status.<value>" translated. */
export function Status({ value }: { value: string | null }) {
    const { t } = useTrans();

    if (!value) {
        return <>—</>;
    }

    return (
        <Badge variant={tones[value] ?? 'outline'}>
            {t(`status.${value}`)}
        </Badge>
    );
}

/** The flash "status" key as a short confirmation line. */
export function Flash({ messages }: { messages: Record<string, string> }) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const text = flash.status ? messages[flash.status] : undefined;

    if (!text) {
        return null;
    }

    return (
        <p
            role="status"
            className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
        >
            {t(text)}
        </p>
    );
}

/** A bilingual name stored as { ar, en }, in the viewer's language first. */
export function localName(
    name: Record<string, string> | null | undefined,
    locale: string,
): string {
    if (!name) {
        return '—';
    }

    return name[locale] ?? name.en ?? name.ar ?? '—';
}
