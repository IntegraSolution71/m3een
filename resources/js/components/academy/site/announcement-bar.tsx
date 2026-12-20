import { usePage } from '@inertiajs/react';
import { Megaphone, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTrans } from '@/lib/i18n';

/**
 * The academy's one-line announcement along the top of its site. A visitor
 * can close it; it stays closed in that browser until the text changes.
 */
export function AnnouncementBar() {
    const { t } = useTrans();
    const { brand } = usePage().props;
    const announcement = brand?.announcement ?? null;
    const key = announcement ? `m3een-bar:${announcement.text}` : '';
    const [closed, setClosed] = useState(false);

    useEffect(() => {
        try {
            setClosed(key !== '' && window.localStorage.getItem(key) === '1');
        } catch {
            setClosed(false);
        }
    }, [key]);

    if (!announcement || closed) {
        return null;
    }

    const external = /^https?:/.test(announcement.url ?? '');

    return (
        <div
            role="region"
            aria-label={t('Announcement')}
            data-test="announcement-bar"
            className="bg-brand-accent text-brand-accent-foreground"
        >
            <div className="site-container flex items-center gap-3 py-2 text-sm">
                <Megaphone className="size-4 shrink-0" aria-hidden="true" />
                <p className="flex-1 font-medium">
                    {announcement.url ? (
                        <a
                            href={announcement.url}
                            className="underline-offset-4 hover:underline"
                            {...(external
                                ? { target: '_blank', rel: 'noopener' }
                                : {})}
                        >
                            {announcement.text}
                        </a>
                    ) : (
                        announcement.text
                    )}
                </p>
                <button
                    type="button"
                    aria-label={t('Close')}
                    className="rounded p-1 hover:bg-black/10"
                    onClick={() => {
                        setClosed(true);
                        try {
                            window.localStorage.setItem(key, '1');
                        } catch {
                            // Private mode: closed for this page view only.
                        }
                    }}
                >
                    <X className="size-4" aria-hidden="true" />
                </button>
            </div>
        </div>
    );
}
