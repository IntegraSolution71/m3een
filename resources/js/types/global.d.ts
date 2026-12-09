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

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            zone: 'central' | 'admin' | 'tenant';
            academy: Academy | null;
            auth: Auth;
            locale: string;
            dir: 'rtl' | 'ltr';
            locales: string[];
            translations: Record<string, string>;
            flash: { status?: string | null };
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
