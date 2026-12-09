import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index as notifications } from '@/routes/notifications';

type Props = {
    announcement: {
        id: string;
        title: string;
        body: string;
        author: string | null;
        target: string | null;
        published_at: string | null;
    };
};

/** One announcement, as its readers see it. */
export default function AnnouncementShow({ announcement }: Props) {
    const { locale } = useTrans();

    return (
        <>
            <Head title={announcement.title} />
            <article className="grid max-w-2xl gap-3 p-4">
                <h1 className="text-xl font-semibold">{announcement.title}</h1>
                <p className="text-sm text-muted-foreground">
                    {[
                        announcement.author,
                        announcement.target,
                        announcement.published_at &&
                            formatDateTime(announcement.published_at, locale),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                <p className="whitespace-pre-line">{announcement.body}</p>
            </article>
        </>
    );
}

AnnouncementShow.layout = {
    breadcrumbs: [{ title: 'Notifications', href: notifications() }],
};
