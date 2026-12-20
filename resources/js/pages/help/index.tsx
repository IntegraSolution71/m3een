import { Head, Link } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import type { HelpStatus } from '@/components/help/conversation';
import { HelpStatusBadge } from '@/components/help/conversation';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { contact } from '@/routes/site';
import { show } from '@/routes/help';

type Props = {
    requests: {
        id: string;
        reference: string;
        subject: string;
        status: HelpStatus;
        last_message_at: string;
    }[];
};

/** My messages to the academy and their replies. */
export default function MyHelpRequests({ requests }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('My messages')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        {t('My messages')}
                    </h1>
                    <Button asChild size="sm" className="ms-auto">
                        <a href={contact.url()}>{t('Write to the academy')}</a>
                    </Button>
                </div>
                {requests.length === 0 ? (
                    <EmptyState
                        title={t('You have not written to the academy yet.')}
                    />
                ) : (
                    <div className="grid gap-3">
                        {requests.map((r) => (
                            <Card key={r.id} data-test="help-row">
                                <CardContent className="flex flex-wrap items-center gap-2">
                                    <Mail
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <Link
                                        href={show.url(r.id)}
                                        className="font-semibold hover:underline"
                                    >
                                        {r.subject}
                                    </Link>
                                    <span className="text-xs text-muted-foreground">
                                        {r.reference}
                                    </span>
                                    <HelpStatusBadge status={r.status} />
                                    <span className="ms-auto text-xs text-muted-foreground">
                                        {formatDateTime(
                                            r.last_message_at,
                                            locale,
                                        )}
                                    </span>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
