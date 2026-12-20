import { Head, Link } from '@inertiajs/react';
import { HELP_CATEGORIES } from '@/components/academy/site/contact-form';
import type { HelpStatus } from '@/components/help/conversation';
import { HelpStatusBadge } from '@/components/help/conversation';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index, show } from '@/routes/manage/help-desk';

type Row = {
    id: string;
    reference: string;
    name: string;
    email: string;
    subject: string;
    category: keyof typeof HELP_CATEGORIES;
    status: HelpStatus;
    assignee: string | null;
    messages_count: number;
    last_message_at: string;
};

type Props = {
    requests: Row[];
    status: HelpStatus | 'all' | 'mine';
    counts: { open: number; mine: number };
};

/** Messages from the academy's contact form, waiting ones first. */
export default function HelpDesk({ requests, status, counts }: Props) {
    const { t, locale } = useTrans();
    const tabs = [
        ['open', t('Waiting for a reply'), counts.open],
        ['mine', t('Assigned to me'), counts.mine],
        ['answered', t('Answered'), null],
        ['closed', t('Closed'), null],
        ['all', t('All'), null],
    ] as const;

    return (
        <>
            <Head title={t('Help desk')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">{t('Help desk')}</h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Messages sent from your contact page. Replies are e-mailed to the sender.',
                        )}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {tabs.map(([value, label, count]) => (
                        <Button
                            key={value}
                            asChild
                            size="sm"
                            variant={status === value ? 'default' : 'outline'}
                        >
                            <Link
                                href={index.url({ query: { status: value } })}
                                preserveScroll
                            >
                                {label}
                                {count !== null && count > 0 && (
                                    <Badge variant="secondary">{count}</Badge>
                                )}
                            </Link>
                        </Button>
                    ))}
                </div>
                {requests.length === 0 ? (
                    <EmptyState
                        title={
                            status === 'open'
                                ? t('No messages are waiting. Well done.')
                                : t('No messages here.')
                        }
                    />
                ) : (
                    <div className="grid gap-3">
                        {requests.map((r) => (
                            <Card key={r.id} data-test="help-desk-row">
                                <CardContent className="grid gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link
                                            href={show.url(r.id)}
                                            className="font-semibold hover:underline"
                                        >
                                            {r.subject}
                                        </Link>
                                        <HelpStatusBadge
                                            status={r.status}
                                            staffView
                                        />
                                        <span className="ms-auto text-xs text-muted-foreground">
                                            {formatDateTime(
                                                r.last_message_at,
                                                locale,
                                            )}
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                        <span>{r.name}</span>
                                        <span dir="ltr">{r.email}</span>
                                        <span>
                                            {t(HELP_CATEGORIES[r.category])}
                                        </span>
                                        <span>{r.reference}</span>
                                        <span>
                                            {t(':count messages', {
                                                count: String(r.messages_count),
                                            })}
                                        </span>
                                        <span>
                                            {r.assignee
                                                ? t('Assigned to :name', {
                                                      name: r.assignee,
                                                  })
                                                : t('Not assigned')}
                                        </span>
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
