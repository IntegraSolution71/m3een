import { Link, usePage } from '@inertiajs/react';
import { BrandMark, BrandStyle } from '@/components/academy/brand-style';
import AppLogoIcon from '@/components/app-logo-icon';
import { LanguageSwitcher } from '@/components/language-switcher';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    // On an academy's own site the academy's brand is shown, not M3een's.
    const { academy } = usePage().props;

    return (
        <div className="relative flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
            <BrandStyle />
            <LanguageSwitcher className="absolute end-4 top-4" />
            <div className="w-full max-w-sm">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            {academy ? (
                                <BrandMark className="h-14 text-2xl" />
                            ) : (
                                <div className="mb-1 flex h-16 items-center justify-center rounded-md bg-white px-2">
                                    <AppLogoIcon className="h-16 w-auto" />
                                </div>
                            )}
                            <span className="sr-only">{title}</span>
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            <p className="text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
