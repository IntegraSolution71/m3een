import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

export type Academy = {
    id: string;
    name: string;
    slug: string;
    type: 'individual' | 'institution';
    status: string;
};

/** An academy's white-label brand, shared on its own host (see Theme.php). */
export type Brand = {
    name: string;
    tagline: string | null;
    logoUrl: string | null;
    faviconUrl: string | null;
    colors: {
        primary: string;
        primaryForeground: string;
        accent: string;
        accentForeground: string;
    };
    fonts: { heading: string; body: string };
    contact: {
        email: string | null;
        phone: string | null;
        whatsapp: string | null;
        address: string | null;
    };
    social: Record<string, string>;
    showM3eenFooter: boolean;
};

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            zone: 'central' | 'admin' | 'tenant';
            academy: Academy | null;
            brand: Brand | null;
            auth: Auth;
            locale: string;
            dir: 'rtl' | 'ltr';
            locales: string[];
            translations: Record<string, string>;
            flash: { status?: string | null };
            sidebarOpen: boolean;
            platformBanner: string | null;
            unreadNotifications: number;
            [key: string]: unknown;
        };
    }
}
