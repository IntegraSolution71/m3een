import { Link, usePage } from '@inertiajs/react';
import { Mail, MapPin, MessageCircle, Phone } from 'lucide-react';
import { BrandMark, BrandStyle } from '@/components/academy/brand-style';
import { LanguageSwitcher } from '@/components/language-switcher';
import { SiteTracking } from '@/components/marketing/site-tracking';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { dashboard, home, login, register } from '@/routes';
import { about, contact, courses, teachers } from '@/routes/site';

/**
 * The public site of an academy (its home, about, contact and catalogue
 * pages). Everything a visitor sees is the academy's brand; M3een shows
 * only in an optional "Powered by" line.
 */
export default function SiteLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { t } = useTrans();
    const { brand, auth } = usePage().props;
    const nav = [
        { label: 'Home', href: home() },
        { label: 'Courses', href: courses() },
        { label: 'Teachers', href: teachers() },
        { label: 'About us', href: about() },
        { label: 'Contact us', href: contact() },
    ];

    return (
        <div className="flex min-h-screen flex-col bg-background text-foreground">
            <BrandStyle />
            <SiteTracking />
            <header className="border-b">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-3">
                    <Link href={home()} className="flex items-center gap-3">
                        <BrandMark />
                    </Link>
                    <nav
                        aria-label={t('Main')}
                        className="flex flex-wrap items-center gap-1 text-sm"
                    >
                        {nav.map((item) => (
                            <Link
                                key={item.label}
                                href={item.href}
                                className="rounded-md px-3 py-2 hover:bg-muted"
                            >
                                {t(item.label)}
                            </Link>
                        ))}
                    </nav>
                    <div className="flex items-center gap-2">
                        <LanguageSwitcher />
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>
                                    {t('My learning')}
                                </Link>
                            </Button>
                        ) : (
                            <>
                                <Button asChild variant="ghost">
                                    <Link href={login()}>{t('Log in')}</Link>
                                </Button>
                                <Button asChild>
                                    <Link href={register()}>
                                        {t('Sign up')}
                                    </Link>
                                </Button>
                            </>
                        )}
                    </div>
                </div>
            </header>

            <main className="flex-1">{children}</main>

            <footer className="border-t bg-muted/40">
                <div className="mx-auto grid max-w-6xl gap-6 px-4 py-8 text-sm md:grid-cols-3">
                    <div className="grid gap-2">
                        <BrandMark />
                        {brand?.tagline && (
                            <p className="text-muted-foreground">
                                {brand.tagline}
                            </p>
                        )}
                    </div>
                    <ul className="grid gap-2 text-muted-foreground">
                        {brand?.contact.email && (
                            <li className="flex items-center gap-2">
                                <Mail className="size-4" />
                                <a
                                    href={`mailto:${brand.contact.email}`}
                                    dir="ltr"
                                >
                                    {brand.contact.email}
                                </a>
                            </li>
                        )}
                        {brand?.contact.phone && (
                            <li className="flex items-center gap-2">
                                <Phone className="size-4" />
                                <a
                                    href={`tel:${brand.contact.phone}`}
                                    dir="ltr"
                                >
                                    {brand.contact.phone}
                                </a>
                            </li>
                        )}
                        {brand?.contact.whatsapp && (
                            <li className="flex items-center gap-2">
                                <MessageCircle className="size-4" />
                                <a
                                    href={`https://wa.me/${brand.contact.whatsapp.replace(/[^0-9]/g, '')}`}
                                    dir="ltr"
                                    rel="noopener noreferrer"
                                    target="_blank"
                                >
                                    {brand.contact.whatsapp}
                                </a>
                            </li>
                        )}
                        {brand?.contact.address && (
                            <li className="flex items-center gap-2">
                                <MapPin className="size-4" />
                                {brand.contact.address}
                            </li>
                        )}
                    </ul>
                    <ul className="flex flex-wrap gap-3">
                        {Object.entries(brand?.social ?? {}).map(
                            ([network, url]) => (
                                <li key={network}>
                                    <a
                                        href={url}
                                        rel="noopener noreferrer"
                                        target="_blank"
                                        className="text-muted-foreground hover:text-foreground"
                                    >
                                        {t(`social.${network}`)}
                                    </a>
                                </li>
                            ),
                        )}
                    </ul>
                </div>
                {brand?.showM3eenFooter && (
                    <p className="pb-6 text-center text-xs text-muted-foreground">
                        {t('Powered by M3een')}
                    </p>
                )}
            </footer>
        </div>
    );
}
