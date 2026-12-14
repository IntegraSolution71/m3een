import { Link, usePage } from '@inertiajs/react';
import { BrandMark, BrandStyle } from '@/components/academy/brand-style';
import AppLogoIcon from '@/components/app-logo-icon';
import { LanguageSwitcher } from '@/components/language-switcher';
import { home } from '@/routes';
import type { SiteTemplate } from '@/components/academy/site/types';
import { useSiteTemplate } from '@/hooks/use-site-template';
import { cn } from '@/lib/utils';
import type { AuthLayoutProps } from '@/types';

const authBackground: Record<SiteTemplate, string> = {
    classic: '',
    bold: 'bg-linear-to-br from-brand to-brand-secondary',
    minimal: 'bg-card',
    school: 'border-t-8 border-brand bg-muted',
    creator: 'bg-brand/5',
};

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    // On an academy's own site the academy's brand is shown, not M3een's.
    const { academy } = usePage().props;
    const template = useSiteTemplate();
    // Each academy website template dresses its sign-in screens to match.
    const framed = academy !== null && template !== 'classic';

    return (
        <div
            data-site-template={academy ? template : undefined}
            className={cn(
                'relative flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10',
                academy && authBackground[template],
            )}
        >
            <BrandStyle />
            <LanguageSwitcher
                className={cn(
                    'absolute end-4 top-4',
                    academy && template === 'bold' && 'text-brand-foreground',
                )}
            />
            <div
                className={cn(
                    'w-full max-w-sm',
                    framed &&
                        'max-w-md rounded-2xl border bg-card p-6 text-card-foreground shadow-lg sm:p-8',
                )}
            >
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
