import { usePage } from '@inertiajs/react';
import {
    BookOpen,
    FileText,
    GraduationCap,
    Globe,
    LayoutGrid,
    Mail,
    Palette,
    ScrollText,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as auditLog } from '@/routes/audit-log';
import { index as myCourses } from '@/routes/learn';
import { index as manageCourses } from '@/routes/manage/courses';
import { edit as branding } from '@/routes/manage/branding';
import { index as domains } from '@/routes/manage/domains';
import { edit as email } from '@/routes/manage/email';
import { index as pages } from '@/routes/manage/pages';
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

    if (zone === 'tenant' && auth.membership) {
        items.push({
            title: 'My courses',
            href: myCourses(),
            icon: GraduationCap,
        });
    }

    if (zone === 'tenant' && permissions.includes('courses.edit')) {
        items.push({ title: 'Courses', href: manageCourses(), icon: BookOpen });
    }

    if (zone === 'tenant' && permissions.includes('settings.manage')) {
        items.push({ title: 'Branding', href: branding(), icon: Palette });
        items.push({ title: 'Pages', href: pages(), icon: FileText });
    }

    if (
        zone === 'tenant' &&
        (permissions.includes('domains.view') ||
            permissions.includes('domains.manage'))
    ) {
        items.push({ title: 'Domains', href: domains(), icon: Globe });
        items.push({ title: 'Email', href: email(), icon: Mail });
    }

    if (zone === 'tenant' && permissions.includes('audit.view')) {
        items.push({ title: 'Audit log', href: auditLog(), icon: ScrollText });
    }

    return items;
}
