import { Link, usePage } from '@inertiajs/react';
import { LayoutDashboard, Menu } from 'lucide-react';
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
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';
import { about, contact, courses, teachers } from '@/routes/site';

/**
 * The academy site's header: logo, main links, language, sign in or the
 * student's dashboard. Below 1024 px the links move into a side sheet.
 */
export function AcademyHeader() {
    const { t, isRtl } = useTrans();
    const { auth, siteNav } = usePage().props;
    const { isCurrentUrl } = useCurrentUrl();
    const hasAbout = siteNav?.pages.includes('about') ?? true;
    const nav = [
        { label: 'Home', href: home().url },
        { label: 'Courses', href: courses().url },
        siteNav && siteNav.categories.length > 0
            ? { label: 'Categories', href: `${home().url}#categories` }
            : null,
        { label: 'Teachers', href: teachers().url },
        hasAbout ? { label: 'About us', href: about().url } : null,
        { label: 'Contact us', href: contact().url },
    ].filter((item) => item !== null);

    const linkClass = (href: string) =>
        cn(
            'rounded-lg px-3 py-2 text-[15px] font-medium transition-colors hover:bg-brand/5 hover:text-brand',
            isCurrentUrl(href) && 'bg-brand/10 text-brand',
        );

    const account = auth.user ? (
        <Button asChild variant="brand">
            <Link href={dashboard()}>
                <LayoutDashboard />
                {t('My learning')}
            </Link>
        </Button>
    ) : (
        <>
            <Button asChild variant="ghost">
                <Link href={login()}>{t('Log in')}</Link>
            </Button>
            <Button asChild variant="brand">
                <Link href={register()}>{t('Sign up')}</Link>
            </Button>
        </>
    );

    return (
        <header className="sticky top-0 z-40 border-b bg-card/95 backdrop-blur supports-[backdrop-filter]:bg-card/80">
            <div className="site-container flex h-16 items-center justify-between gap-4 lg:h-18">
                <Link
                    href={home()}
                    className="flex shrink-0 items-center gap-3"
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
                    <LanguageSwitcher />
                    {account}
                </div>
                <Sheet>
                    <SheetTrigger asChild>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="lg:hidden"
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
                                    className={linkClass(item.href)}
                                >
                                    {t(item.label)}
                                </Link>
                            ))}
                        </nav>
                        <div className="mt-auto grid gap-2 p-4">
                            {account}
                            <LanguageSwitcher className="justify-self-start" />
                        </div>
                    </SheetContent>
                </Sheet>
            </div>
        </header>
    );
}
