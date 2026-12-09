import { usePage } from '@inertiajs/react';
import { LayoutGrid, ScrollText } from 'lucide-react';
import { dashboard } from '@/routes';
import { index as auditLog } from '@/routes/audit-log';
import type { NavItem } from '@/types';

/**
 * Sidebar and header navigation. Titles are English keys, translated where
 * they are rendered. Items depend on the zone (central, admin, academy) and
 * on the permissions of the person's membership in the academy.
 */
export function useMainNav(): NavItem[] {
    const { zone, auth } = usePage().props;
    const permissions = auth.membership?.permissions ?? [];

    const items: NavItem[] = [
        {
            title: zone === 'central' ? 'My academies' : 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
    ];

    if (zone === 'tenant' && permissions.includes('audit.view')) {
        items.push({ title: 'Audit log', href: auditLog(), icon: ScrollText });
    }

    return items;
}
