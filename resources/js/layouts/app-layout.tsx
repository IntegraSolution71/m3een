import { BrandStyle } from '@/components/academy/brand-style';
import { PlatformBanner } from '@/components/platform-banner';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            <BrandStyle />
            <PlatformBanner />
            {children}
        </AppLayoutTemplate>
    );
}
