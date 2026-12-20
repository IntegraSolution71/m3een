import { Check, Copy, Facebook, MessageCircle, Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTrans } from '@/lib/i18n';

/**
 * Share a page: WhatsApp, Facebook, X, Telegram and copy link. Links open
 * the network's own share page; nothing is loaded from them until clicked.
 */
export function ShareButtons({ title }: { title: string }) {
    const { t } = useTrans();
    const [url, setUrl] = useState('');
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        setUrl(window.location.origin + window.location.pathname);
    }, []);

    if (!url) {
        return null;
    }

    const u = encodeURIComponent(url);
    const text = encodeURIComponent(title);
    const links = [
        {
            label: 'WhatsApp',
            href: `https://wa.me/?text=${text}%20${u}`,
            icon: MessageCircle,
        },
        {
            label: 'Facebook',
            href: `https://www.facebook.com/sharer/sharer.php?u=${u}`,
            icon: Facebook,
        },
        {
            label: 'X',
            href: `https://x.com/intent/post?url=${u}&text=${text}`,
            icon: null,
        },
        {
            label: 'Telegram',
            href: `https://t.me/share/url?url=${u}&text=${text}`,
            icon: Send,
        },
    ];
    const button =
        'inline-flex size-9 items-center justify-center rounded-full border bg-card text-sm font-semibold transition hover:bg-brand/5 hover:text-brand';

    return (
        <div className="flex flex-wrap items-center gap-2" data-test="share">
            <span className="text-sm text-muted-foreground">{t('Share')}</span>
            {links.map((l) => (
                <a
                    key={l.label}
                    href={l.href}
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label={t('Share on :network', { network: l.label })}
                    title={l.label}
                    className={button}
                >
                    {l.icon ? (
                        <l.icon className="size-4" aria-hidden="true" />
                    ) : (
                        <span aria-hidden="true">𝕏</span>
                    )}
                </a>
            ))}
            <button
                type="button"
                className={button}
                aria-label={copied ? t('Link copied') : t('Copy link')}
                title={copied ? t('Link copied') : t('Copy link')}
                onClick={() => {
                    void navigator.clipboard?.writeText(url).then(() => {
                        setCopied(true);
                        window.setTimeout(() => setCopied(false), 2000);
                    });
                }}
            >
                {copied ? (
                    <Check className="size-4" aria-hidden="true" />
                ) : (
                    <Copy className="size-4" aria-hidden="true" />
                )}
            </button>
        </div>
    );
}
