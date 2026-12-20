import { Link, usePage } from '@inertiajs/react';
import { LayoutDashboard, Mail, Menu, Phone } from 'lucide-react';
import { BrandMark } from '@/components/academy/brand-style';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useSiteTemplate } from '@/hooks/use-site-template';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';
import { about, contact, courses, library, teachers } from '@/routes/site';

/**
 * The academy site's header: logo, main links, language, sign in or the
 * student's dashboard. Below 1024 px the links move into a side sheet.
 */
export function AcademyHeader() {
    const { t, isRtl } = useTrans();
    const { auth, siteNav, brand } = usePage().props;
    const { isCurrentUrl } = useCurrentUrl();
    const template = useSiteTemplate();
    // Bold puts the menu on the brand colour; the others on white.
    const onBrand = template === 'bold';
    const hasAbout = siteNav?.pages.includes('about') ?? true;
    const nav = [
        { label: 'Home', href: home().url },
        { label: 'Courses', href: courses().url },
        siteNav && siteNav.categories.length > 0
            ? { label: 'Categories', href: `${home().url}#categories` }
            : null,
        { label: 'Teachers', href: teachers().url },
        siteNav?.library ? { label: 'Library', href: library().url } : null,
        hasAbout ? { label: 'About us', href: about().url } : null,
        { label: 'Contact us', href: contact().url },
    ].filter((item) => item !== null);

    const linkClass = (href: string, inSheet = false) =>
        cn(
            'rounded-lg px-3 py-2 text-[15px] font-medium transition-colors',
            onBrand && !inSheet
                ? 'hover:bg-white/10'
                : template === 'minimal'
                  ? 'hover:text-brand'
                  : 'hover:bg-brand/5 hover:text-brand',
            isCurrentUrl(href) &&
                (onBrand && !inSheet
                    ? 'bg-white/15'
                    : template === 'minimal'
                      ? 'text-brand underline decoration-2 underline-offset-8'
                      : 'bg-brand/10 text-brand'),
        );

    const accountFor = (dark: boolean) =>
        auth.user ? (
            <Button asChild variant={dark ? 'brand-accent' : 'brand'}>
                <Link href={dashboard()}>
                    <LayoutDashboard />
                    {t('My learning')}
                </Link>
            </Button>
        ) : (
            <>
                <Button
                    asChild
                    variant="ghost"
                    className={cn(
                        dark && 'hover:bg-white/10 hover:text-brand-foreground',
                    )}
                >
                    <Link href={login()}>{t('Log in')}</Link>
                </Button>
                <Button
                    asChild
                    variant={dark ? 'brand-accent' : 'brand'}
                    className={cn(template === 'minimal' && 'rounded-full')}
                >
                    <Link href={register()}>{t('Sign up')}</Link>
                </Button>
            </>
        );
    const account = accountFor(onBrand);
    const sheetAccount = accountFor(false);

    const reach = brand?.contact;
    const topBar = template === 'school' && (reach?.phone || reach?.email) && (
        <div
            data-test="site-top-bar"
            className="bg-brand text-sm text-brand-foreground"
        >
            <div className="site-container flex h-10 items-center justify-between gap-4">
                <div className="flex min-w-0 items-center gap-5">
                    {reach?.phone && (
                        <a
                            href={`tel:${reach.phone.replace(/[^+0-9]/g, '')}`}
                            className="inline-flex items-center gap-1.5 hover:underline"
                        >
                            <Phone className="size-4" aria-hidden="true" />
                            <span dir="ltr">{reach.phone}</span>
                        </a>
                    )}
                    {reach?.email && (
                        <a
                            href={`mailto:${reach.email}`}
                            className="hidden items-center gap-1.5 hover:underline sm:inline-flex"
                        >
                            <Mail className="size-4" aria-hidden="true" />
                            {reach.email}
                        </a>
                    )}
                </div>
                <span className="hidden opacity-90 md:inline">
                    {brand?.tagline}
                </span>
            </div>
        </div>
    );

    return (
        <header
            className={cn(
                'sticky top-0 z-40',
                onBrand
                    ? 'bg-brand text-brand-foreground shadow-md'
                    : template === 'minimal'
                      ? 'border-b bg-background'
                      : 'border-b bg-card/95 backdrop-blur supports-[backdrop-filter]:bg-card/80',
            )}
        >
            {topBar}
            <div
                className={cn(
                    'site-container flex h-16 items-center justify-between gap-4',
                    template === 'school' ? 'lg:h-20' : 'lg:h-18',
                )}
            >
                <Link
                    href={home()}
                    className={cn(
                        'flex shrink-0 items-center gap-3',
                        onBrand &&
                            'rounded-lg bg-white px-2 py-1 [&_span]:text-[var(--brand-primary)]',
                    )}
                    aria-label={t('Home')}
                >
                    <BrandMark />
                </Link>
                <nav
                    aria-label={t('Main')}
                    className="hidden items-center gap-1 lg:flex"
                >
                    {nav.map((item) => (
                        <Link
                            key={item.label}
                            href={item.href}
                            className={linkClass(item.href)}
                        >
                            {t(item.label)}
                        </Link>
                    ))}
                </nav>
                <div className="hidden items-center gap-2 lg:flex">
                    <LanguageSwitcher
                        className={cn(
                            onBrand &&
                                'text-brand-foreground hover:bg-white/10 hover:text-brand-foreground',
                        )}
                    />
                    {account}
                </div>
                <Sheet>
                    <SheetTrigger asChild>
                        <Button
                            variant="ghost"
                            size="icon"
                            className={cn(
                                'lg:hidden',
                                onBrand &&
                                    'hover:bg-white/10 hover:text-brand-foreground',
                            )}
                            aria-label={t('Open menu')}
                        >
                            <Menu className="size-6" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent
                        side={isRtl ? 'left' : 'right'}
                        className="w-80 max-w-[85vw]"
                    >
                        <SheetHeader>
                            <SheetTitle className="text-start">
                                <BrandMark />
                            </SheetTitle>
                        </SheetHeader>
                        <nav aria-label={t('Main')} className="grid gap-1 px-4">
                            {nav.map((item) => (
                                <Link
                                    key={item.label}
                                    href={item.href}
                                    className={linkClass(item.href, true)}
                                >
                                    {t(item.label)}
                                </Link>
                            ))}
                        </nav>
                        <div className="mt-auto grid gap-2 p-4">
                            {sheetAccount}
                            <LanguageSwitcher className="justify-self-start" />
                        </div>
                    </SheetContent>
                </Sheet>
            </div>
        </header>
    );
}
