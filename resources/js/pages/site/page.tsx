import { Head, usePage } from '@inertiajs/react';
import { Mail, MessageCircle, Phone } from 'lucide-react';
import { PageBlocks } from '@/components/academy/page-blocks';
import type { PageBlock } from '@/components/academy/page-blocks';
import { useTrans } from '@/lib/i18n';

type Props = {
    slug: 'home' | 'about' | 'contact';
    page: { title: string; locale: string; blocks: PageBlock[] } | null;
};

/** An academy's home, about or contact page, built from its blocks. */
export default function SitePage({ slug, page }: Props) {
    const { t } = useTrans();
    const { brand } = usePage().props;

    return (
        <>
            <Head title={slug === 'home' ? '' : (page?.title ?? '')} />
            {page ? (
                // A page written in another language keeps that language's direction.
                <div
                    lang={page.locale}
                    dir={page.locale === 'ar' ? 'rtl' : 'ltr'}
                >
                    <PageBlocks blocks={page.blocks} />
                </div>
            ) : (
                <section className="mx-auto max-w-6xl px-4 py-24">
                    <h1 className="text-4xl font-bold">{brand?.name}</h1>
                </section>
            )}

            {slug === 'contact' && brand && (
                <section className="mx-auto grid max-w-3xl gap-3 px-4 pb-16">
                    {brand.contact.email && (
                        <a
                            className="flex items-center gap-3 rounded-lg border p-4"
                            href={`mailto:${brand.contact.email}`}
                        >
                            <Mail className="size-5 text-[var(--brand-primary)]" />
                            <span dir="ltr">{brand.contact.email}</span>
                        </a>
                    )}
                    {brand.contact.phone && (
                        <a
                            className="flex items-center gap-3 rounded-lg border p-4"
                            href={`tel:${brand.contact.phone}`}
                        >
                            <Phone className="size-5 text-[var(--brand-primary)]" />
                            <span dir="ltr">{brand.contact.phone}</span>
                        </a>
                    )}
                    {brand.contact.whatsapp && (
                        <a
                            className="flex items-center gap-3 rounded-lg border p-4"
                            href={`https://wa.me/${brand.contact.whatsapp.replace(/[^0-9]/g, '')}`}
                            rel="noopener noreferrer"
                            target="_blank"
                        >
                            <MessageCircle className="size-5 text-[var(--brand-primary)]" />
                            <span>{t('Message us on WhatsApp')}</span>
                        </a>
                    )}
                </section>
            )}
        </>
    );
}
