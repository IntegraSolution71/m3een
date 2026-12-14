import { Head, usePage } from '@inertiajs/react';

/**
 * Applies the academy's brand on its own host: colours replace the theme's
 * primary and accent, fonts replace the default family, and the academy's
 * favicon replaces M3een's. Renders nothing elsewhere.
 *
 * Values come from the server, which accepts only #RRGGBB colours and
 * fonts from a fixed allow-list, so they are safe to put in CSS.
 */
export function BrandStyle() {
    const { brand } = usePage().props;

    if (!brand) {
        return null;
    }

    const css = `:root{--brand-primary:${brand.colors.primary};--brand-primary-foreground:${brand.colors.primaryForeground};--brand-accent:${brand.colors.accent};--brand-accent-foreground:${brand.colors.accentForeground};--brand-secondary:${brand.colors.secondary};--brand-secondary-foreground:${brand.colors.secondaryForeground};--primary:${brand.colors.primary};--primary-foreground:${brand.colors.primaryForeground};--ring:${brand.colors.primary};--sidebar-primary:${brand.colors.primary};--sidebar-primary-foreground:${brand.colors.primaryForeground};--font-sans:${brand.fonts.body};--brand-font-heading:${brand.fonts.heading};}body{font-family:${brand.fonts.body};}h1,h2,h3,[data-brand-heading]{font-family:${brand.fonts.heading};}`;

    return (
        <>
            <Head>
                {brand.faviconUrl && (
                    <link
                        head-key="favicon"
                        rel="icon"
                        href={brand.faviconUrl}
                    />
                )}
            </Head>
            <style data-brand="">{css}</style>
        </>
    );
}

/** The academy's logo, or its name when it has no logo yet. */
export function BrandMark({ className = '' }: { className?: string }) {
    const { brand } = usePage().props;

    if (!brand) {
        return null;
    }

    return brand.logoUrl ? (
        <img
            src={brand.logoUrl}
            alt={brand.name}
            className={`h-10 w-auto max-w-48 object-contain ${className}`}
        />
    ) : (
        <span
            data-brand-heading=""
            className={`text-xl font-bold text-[var(--brand-primary)] ${className}`}
        >
            {brand.name}
        </span>
    );
}
