import { Head, usePage } from '@inertiajs/react';

/**
 * Title, description, Open Graph and structured data for an academy page.
 * Everything comes from the academy's own data; JSON-LD is escaped so text
 * typed by the academy can never close the script tag.
 */
export function SiteMeta({
    title,
    description,
    image,
    type = 'website',
    jsonLd,
}: {
    title?: string | null;
    description?: string | null;
    image?: string | null;
    type?: 'website' | 'article';
    jsonLd?: Record<string, unknown> | null;
}) {
    const { brand } = usePage().props;
    const desc = (description || brand?.description || brand?.tagline || '')
        .replace(/\s+/g, ' ')
        .trim()
        .slice(0, 160);
    const ogTitle = title
        ? `${title} - ${brand?.name ?? ''}`
        : (brand?.name ?? '');
    const img = image ?? brand?.heroImageUrl ?? brand?.logoUrl ?? null;
    const abs = (url: string) =>
        typeof window === 'undefined' || /^https?:/.test(url)
            ? url
            : new URL(url, window.location.origin).toString();

    return (
        <Head title={title ?? ''}>
            {desc && (
                <meta
                    head-key="description"
                    name="description"
                    content={desc}
                />
            )}
            <meta head-key="og:title" property="og:title" content={ogTitle} />
            {desc && (
                <meta
                    head-key="og:description"
                    property="og:description"
                    content={desc}
                />
            )}
            <meta head-key="og:type" property="og:type" content={type} />
            {brand && (
                <meta
                    head-key="og:site_name"
                    property="og:site_name"
                    content={brand.name}
                />
            )}
            {img && (
                <meta
                    head-key="og:image"
                    property="og:image"
                    content={abs(img)}
                />
            )}
            <meta
                head-key="twitter:card"
                name="twitter:card"
                content={img ? 'summary_large_image' : 'summary'}
            />
            {jsonLd && (
                <script
                    head-key="jsonld"
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{
                        __html: JSON.stringify(jsonLd).replace(/</g, '\\u003c'),
                    }}
                />
            )}
        </Head>
    );
}
