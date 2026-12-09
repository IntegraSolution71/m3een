import { Head, Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { dashboard, login, register } from '@/routes';

/**
 * Home page. On app.m3een.io it introduces M3een; on an academy's own site
 * it is the academy's (white-label) front door. Full academy home pages
 * with custom branding arrive in P3.
 */
export default function Welcome() {
    const { t } = useTrans();
    const { auth, academy } = usePage().props;
    const title = academy ? academy.name : t('M3een');

    return (
        <>
            <Head title={title} />
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="flex items-center justify-between gap-4 p-6">
                    <div className="flex items-center gap-3">
                        {academy ? (
                            <span className="text-lg font-semibold">
                                {academy.name}
                            </span>
                        ) : (
                            <span className="rounded-md bg-white px-1">
                                <AppLogoIcon className="h-10 w-auto" />
                            </span>
                        )}
                    </div>
                    <nav className="flex items-center gap-2">
                        <LanguageSwitcher />
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>
                                    {academy
                                        ? t('Dashboard')
                                        : t('My academies')}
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
                    </nav>
                </header>

                <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col items-center justify-center gap-6 px-6 text-center">
                    {academy ? (
                        <>
                            <h1 className="text-4xl font-semibold">
                                {academy.name}
                            </h1>
                            <p className="text-lg text-muted-foreground">
                                {t(
                                    'Welcome to our academy. Sign up or log in to start learning.',
                                )}
                            </p>
                        </>
                    ) : (
                        <>
                            <h1 className="text-4xl font-semibold">
                                {t(
                                    'Your own online academy, under your own name',
                                )}
                            </h1>
                            <p className="text-lg text-muted-foreground">
                                {t(
                                    'M3een gives teachers and institutions a branded academy: courses, students, exams, live classes, and payments straight to your own account.',
                                )}
                            </p>
                            {!auth.user && (
                                <Button asChild size="lg">
                                    <Link href={register()}>
                                        {t('Create your academy')}
                                    </Link>
                                </Button>
                            )}
                        </>
                    )}
                </main>

                <footer className="p-6 text-center text-sm text-muted-foreground">
                    {academy ? t('Powered by M3een') : 'm3een.io'}
                </footer>
            </div>
        </>
    );
}
