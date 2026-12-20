import { SiteMeta } from '@/components/academy/site/site-meta';
import type { HelpMessage, HelpStatus } from '@/components/help/conversation';
import {
    HelpMessages,
    HelpReplyForm,
    HelpStatusBadge,
} from '@/components/help/conversation';
import { HELP_CATEGORIES } from '@/components/academy/site/contact-form';
import { useTrans } from '@/lib/i18n';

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

/** A message to the academy, opened from the private link in the e-mail. */
export default function HelpRequestPage({
    request,
    messages,
    replyUrl,
}: Props) {
    const { t } = useTrans();

    return (
        <>
            <SiteMeta title={request.subject} />
            <section className="site-container site-section grid max-w-3xl gap-4">
                <div className="grid gap-2">
                    <p className="text-sm text-muted-foreground">
                        {t('Your message')} · {request.reference} ·{' '}
                        {t(HELP_CATEGORIES[request.category])}
                    </p>
                    <h1
                        data-brand-heading=""
                        className="text-2xl font-bold text-brand md:text-3xl"
                    >
                        {request.subject}
                    </h1>
                    <div>
                        <HelpStatusBadge status={request.status} />
                    </div>
                </div>
                <HelpMessages messages={messages} ownName={request.name} />
                <HelpReplyForm action={replyUrl} />
                <p className="text-xs text-muted-foreground">
                    {t(
                        'Keep this link private: anyone who has it can read and reply to this conversation.',
                    )}
                </p>
            </section>
        </>
    );
}
