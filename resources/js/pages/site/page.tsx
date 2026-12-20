import { usePage } from '@inertiajs/react';
import { AcademyContactForm } from '@/components/academy/site/contact-form';
import { AcademyContactSection } from '@/components/academy/site/contact-section';
import { AcademySections } from '@/components/academy/site/sections';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type { PageBlock, SectionData } from '@/components/academy/site/types';
import { useTrans } from '@/lib/i18n';

type Props = {
    slug: 'home' | 'about' | 'contact' | 'terms' | 'privacy';
    page: { title: string; locale: string; blocks: PageBlock[] } | null;
    sectionData: SectionData[];
};

/**
 * An academy's home, about, contact, terms or privacy page, built from its
 * sections with the shared academy template.
 */
export default function SitePage({ slug, page, sectionData }: Props) {
    const { t } = useTrans();
    const { brand } = usePage().props;
    const blocks = page?.blocks ?? [];
    const hasContact = blocks.some((b) => b.type === 'contact');

    return (
        <>
            <SiteMeta
                title={slug === 'home' ? null : (page?.title ?? null)}
                jsonLd={
                    slug === 'home' && brand
                        ? {
                              '@context': 'https://schema.org',
                              '@type': 'EducationalOrganization',
                              name: brand.name,
                              description:
                                  brand.description ??
                                  brand.tagline ??
                                  undefined,
                              email: brand.contact.email ?? undefined,
                              telephone: brand.contact.phone ?? undefined,
                              sameAs: Object.values(brand.social ?? {}),
                          }
                        : null
                }
            />
            {page && blocks.length > 0 ? (
                // A page written in another language keeps that language's direction.
                <div
                    lang={page.locale}
                    dir={page.locale === 'ar' ? 'rtl' : 'ltr'}
                >
                    <AcademySections blocks={blocks} data={sectionData} />
                </div>
            ) : (
                <section className="site-container site-section">
                    <h1
                        data-brand-heading=""
                        className="text-4xl font-bold text-brand"
                    >
                        {page?.title || brand?.name}
                    </h1>
                </section>
            )}

            {slug === 'contact' && !hasContact && (
                <AcademyContactSection
                    block={{ type: 'contact', heading: t('Reach us') }}
                />
            )}
            {slug === 'contact' && <AcademyContactForm />}
        </>
    );
}
