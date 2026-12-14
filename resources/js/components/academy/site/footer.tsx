import { Link, usePage } from '@inertiajs/react';
import { Mail, MapPin, MessageCircle, Phone } from 'lucide-react';
import { BrandMark } from '@/components/academy/brand-style';
import { useTrans } from '@/lib/i18n';
import { home } from '@/routes';
import {
    about,
    contact,
    courses,
    privacy,
    teachers,
    terms,
} from '@/routes/site';

/** The academy site's footer: about, quick links, categories, contact, legal. */
export function AcademyFooter() {
    const { t } = useTrans();
    const { brand, siteNav } = usePage().props;
    const pages = siteNav?.pages ?? [];
    const year = new Date().getFullYear();

    if (!brand) {
        return null;
    }

    const heading = 'mb-3 text-sm font-semibold text-[var(--f-fg)]';
    const link =
        'text-sm text-[var(--f-muted)] transition-colors hover:text-[var(--f-fg)]';

    return (
        <footer className="site-footer mt-auto bg-[var(--f-bg)] text-[var(--f-muted)]">
            <div className="site-container grid gap-10 py-12 sm:grid-cols-2 lg:grid-cols-4">
                <div className="grid content-start gap-3">
                    <span className="inline-flex w-fit rounded-lg bg-white px-2 py-1">
                        <BrandMark />
                    </span>
                    {(brand.footerAbout || brand.tagline) && (
                        <p className="text-sm text-[var(--f-muted)]">
                            {brand.footerAbout || brand.tagline}
                        </p>
                    )}
                    {Object.keys(brand.social ?? {}).length > 0 && (
                        <ul className="flex flex-wrap gap-2 pt-1">
                            {Object.entries(brand.social).map(
                                ([network, url]) => (
                                    <li key={network}>
                                        <a
                                            href={url}
                                            rel="noopener noreferrer"
                                            target="_blank"
                                            className="inline-flex rounded-full bg-[var(--f-chip)] px-3 py-1 text-xs text-[var(--f-muted)] hover:bg-[var(--f-chip-hover)]"
                                        >
                                            {t(`social.${network}`)}
                                        </a>
                                    </li>
                                ),
                            )}
                        </ul>
                    )}
                </div>
                <nav aria-label={t('Quick links')}>
                    <h2 className={heading}>{t('Quick links')}</h2>
                    <ul className="grid gap-2">
                        <li>
                            <Link className={link} href={home()}>
                                {t('Home')}
                            </Link>
                        </li>
                        <li>
                            <Link className={link} href={courses()}>
                                {t('Courses')}
                            </Link>
                        </li>
                        <li>
                            <Link className={link} href={teachers()}>
                                {t('Teachers')}
                            </Link>
                        </li>
                        {pages.includes('about') && (
                            <li>
                                <Link className={link} href={about()}>
                                    {t('About us')}
                                </Link>
                            </li>
                        )}
                        <li>
                            <Link className={link} href={contact()}>
                                {t('Contact us')}
                            </Link>
                        </li>
                    </ul>
                </nav>
                {(siteNav?.categories.length ?? 0) > 0 && (
                    <nav aria-label={t('Categories')}>
                        <h2 className={heading}>{t('Categories')}</h2>
                        <ul className="grid gap-2">
                            {siteNav!.categories.map((c) => (
                                <li key={c.slug}>
                                    <Link
                                        className={link}
                                        href={courses({
                                            query: { category: c.slug },
                                        })}
                                    >
                                        {c.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </nav>
                )}
                <div>
                    <h2 className={heading}>{t('Contact us')}</h2>
                    <ul className="grid gap-2 text-sm text-[var(--f-muted)]">
                        {brand.contact.email && (
                            <li className="flex items-center gap-2">
                                <Mail
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <a
                                    className="hover:text-[var(--f-fg)]"
                                    href={`mailto:${brand.contact.email}`}
                                    dir="ltr"
                                >
                                    {brand.contact.email}
                                </a>
                            </li>
                        )}
                        {brand.contact.phone && (
                            <li className="flex items-center gap-2">
                                <Phone
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <a
                                    className="hover:text-[var(--f-fg)]"
                                    href={`tel:${brand.contact.phone}`}
                                    dir="ltr"
                                >
                                    {brand.contact.phone}
                                </a>
                            </li>
                        )}
                        {brand.contact.whatsapp && (
                            <li className="flex items-center gap-2">
                                <MessageCircle
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <a
                                    className="hover:text-[var(--f-fg)]"
                                    href={`https://wa.me/${brand.contact.whatsapp.replace(/[^0-9]/g, '')}`}
                                    dir="ltr"
                                    rel="noopener noreferrer"
                                    target="_blank"
                                >
                                    {brand.contact.whatsapp}
                                </a>
                            </li>
                        )}
                        {brand.contact.address && (
                            <li className="flex items-start gap-2">
                                <MapPin
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {brand.contact.address}
                            </li>
                        )}
                    </ul>
                </div>
            </div>
            <div className="border-t border-[var(--f-line)]">
                <div className="site-container flex flex-wrap items-center justify-between gap-3 py-4 text-xs text-[var(--f-muted)]">
                    <span>
                        © {year} {brand.name}
                    </span>
                    <span className="flex flex-wrap items-center gap-4">
                        {pages.includes('terms') && (
                            <Link
                                className="hover:text-[var(--f-fg)]"
                                href={terms()}
                            >
                                {t('Terms')}
                            </Link>
                        )}
                        {pages.includes('privacy') && (
                            <Link
                                className="hover:text-[var(--f-fg)]"
                                href={privacy()}
                            >
                                {t('Privacy')}
                            </Link>
                        )}
                        {brand.showM3eenFooter && (
                            <span>{t('Powered by M3een')}</span>
                        )}
                    </span>
                </div>
            </div>
        </footer>
    );
}
