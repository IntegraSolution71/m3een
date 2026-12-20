import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import SiteLayout from '@/layouts/site-layout';

const appName = import.meta.env.VITE_APP_NAME || 'M3een';

void createInertiaApp({
    // The site's own name: the academy's on its host (white-label), M3een elsewhere.
    title: (title, page) => {
        const site =
            (page?.props as { name?: string } | undefined)?.name || appName;

        return title && title !== site ? `${title} - ${site}` : site;
    },
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name === 'certificate':
            case name === 'receipt':
                return null;
            case name.startsWith('site/'):
                return SiteLayout;
            case name.startsWith('auth/'):
            case name.startsWith('academy/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// Keep <html lang dir> in step when the language changes without a full reload.
router.on('navigate', (event) => {
    const props = event.detail.page.props as { locale?: string; dir?: string };

    if (props.locale) {
        document.documentElement.lang = props.locale;
    }

    if (props.dir) {
        document.documentElement.dir = props.dir;
    }
});

// This will set light / dark mode on load...
initializeTheme();
