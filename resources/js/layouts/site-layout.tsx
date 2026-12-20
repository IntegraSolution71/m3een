import { AnnouncementBar } from '@/components/academy/site/announcement-bar';
import { AcademyFooter } from '@/components/academy/site/footer';
import { AcademyHeader } from '@/components/academy/site/header';
import { BrandStyle } from '@/components/academy/brand-style';
import { useSiteTemplate } from '@/hooks/use-site-template';
import { SiteTracking } from '@/components/marketing/site-tracking';
import { useTrans } from '@/lib/i18n';

/**
 * The public site of an academy (home, catalogue, course, teachers, about,
 * contact). Everything a visitor sees is the academy's brand; M3een shows
 * only in an optional "Powered by" line.
 */
export default function SiteLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { t } = useTrans();
    const template = useSiteTemplate();

    return (
        <div
            data-site-template={template}
            className="flex min-h-screen flex-col bg-background text-foreground"
        >
            <BrandStyle />
            <SiteTracking />
            <a
                href="#main"
                className="sr-only z-50 rounded-lg bg-card px-4 py-2 focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:shadow-lg"
            >
                {t('Skip to content')}
            </a>
            <AnnouncementBar />
            <AcademyHeader />
            <main id="main" className="flex-1 pb-8">
                {children}
            </main>
            <AcademyFooter />
        </div>
    );
}
