import { Head, Link } from '@inertiajs/react';
import { HELP_CATEGORIES } from '@/components/academy/site/contact-form';
import type { HelpMessage, HelpStatus } from '@/components/help/conversation';
import {
    HelpMessages,
    HelpReplyForm,
    HelpStatusBadge,
} from '@/components/help/conversation';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/help';

type Props = {
    request: {
        id: string;
        reference: string;
        subject: string;
        status: HelpStatus;
        category: keyof typeof HELP_CATEGORIES;
        name: string;
        created_at: string;
    };
    messages: HelpMessage[];
    replyUrl: string;
};

/** One of my messages to the academy. */
export default function MyHelpRequest({ request, messages, replyUrl }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={request.subject} />
            <div className="grid max-w-3xl gap-4 p-4">
                <Link
                    href={index.url()}
                    className="text-sm text-muted-foreground hover:underline"
                >
                    {t('My messages')}
                </Link>
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">{request.subject}</h1>
                    <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <span>{request.reference}</span>
                        <span>· {t(HELP_CATEGORIES[request.category])}</span>
                        <HelpStatusBadge status={request.status} />
                    </div>
                </div>
                <HelpMessages messages={messages} ownName={request.name} />
                <HelpReplyForm action={replyUrl} />
            </div>
        </>
    );
}
