import { usePage } from '@inertiajs/react';
import { Mail, MapPin, MessageCircle, Phone } from 'lucide-react';
import type { ReactNode } from 'react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import { Paragraphs } from './section-link';
import type { PageBlock } from './types';

/** The academy's contact details from its branding settings, as cards. */
export function AcademyContactSection({
    block,
    first,
}: {
    block: PageBlock;
    first?: boolean;
}) {
    const { t } = useTrans();
    const { brand } = usePage().props;
    const c = brand?.contact;
    const cards: {
        icon: typeof Mail;
        label: string;
        value: string;
        href?: string;
        ltr?: boolean;
        external?: boolean;
    }[] = [];

    if (c?.whatsapp) {
        cards.push({
            icon: MessageCircle,
            label: t('WhatsApp'),
            value: c.whatsapp,
            href: `https://wa.me/${c.whatsapp.replace(/[^0-9]/g, '')}`,
            ltr: true,
            external: true,
        });
    }
    if (c?.phone) {
        cards.push({
            icon: Phone,
            label: t('Phone'),
            value: c.phone,
            href: `tel:${c.phone}`,
            ltr: true,
        });
    }
    if (c?.email) {
        cards.push({
            icon: Mail,
            label: t('Email'),
            value: c.email,
            href: `mailto:${c.email}`,
            ltr: true,
        });
    }
    if (c?.address) {
        cards.push({ icon: MapPin, label: t('Address'), value: c.address });
    }

    return (
        <section data-block="contact" className="site-container site-section">
            <SectionHeading
                as={first ? 'h1' : 'h2'}
                title={block.heading || t('Contact us')}
            />
            <div className="mb-6 grid max-w-2xl gap-3 text-muted-foreground">
                <Paragraphs text={block.body} />
            </div>
            {cards.length === 0 ? (
                <p className="text-muted-foreground">
                    {t('Contact details will appear here soon.')}
                </p>
            ) : (
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {cards.map((card) => {
                        const body: ReactNode = (
                            <>
                                <span className="flex size-11 items-center justify-center rounded-xl bg-brand/10 text-brand">
                                    <card.icon
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {card.label}
                                </span>
                                <span
                                    className="font-semibold break-words"
                                    dir={card.ltr ? 'ltr' : undefined}
                                >
                                    {card.value}
                                </span>
                            </>
                        );
                        const cls =
                            'flex h-full flex-col items-start gap-2 rounded-2xl border bg-card p-5 shadow-xs';

                        return (
                            <li key={card.label}>
                                {card.href ? (
                                    <a
                                        href={card.href}
                                        className={`${cls} transition hover:shadow-md`}
                                        {...(card.external
                                            ? {
                                                  rel: 'noopener noreferrer',
                                                  target: '_blank',
                                              }
                                            : {})}
                                    >
                                        {body}
                                    </a>
                                ) : (
                                    <div className={cls}>{body}</div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
