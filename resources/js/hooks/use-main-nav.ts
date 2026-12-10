import { usePage } from '@inertiajs/react';
import {
    Award,
    Baby,
    BookOpen,
    CalendarDays,
    FileText,
    GraduationCap,
    Globe,
    LayoutGrid,
    Mail,
    Package,
    Palette,
    School,
    ScrollText,
    UserRound,
    Users,
} from 'lucide-react';
import { dashboard, schedule } from '@/routes';
import { index as auditLog } from '@/routes/audit-log';
import { index as children } from '@/routes/children';
import { index as myCourses } from '@/routes/learn';
import { index as manageCourses } from '@/routes/manage/courses';
import { edit as branding } from '@/routes/manage/branding';
import { index as bundles } from '@/routes/manage/bundles';
import { index as certificates } from '@/routes/manage/certificates';
import { index as classes } from '@/routes/manage/classes';
import { index as domains } from '@/routes/manage/domains';
import { edit as email } from '@/routes/manage/email';
import { index as pages } from '@/routes/manage/pages';
import { index as students } from '@/routes/manage/students';
import { edit as teacherProfile } from '@/routes/manage/teacher-profile';
import { index as teachers } from '@/routes/manage/teachers';
import type { NavItem } from '@/types';

/**
 * Sidebar and header navigation. Titles are English keys, translated where
 * they are rendered. Items depend on the zone (central, admin, academy) and
 * on the permissions of the person's membership in the academy.
 */
export function useMainNav(): NavItem[] {
    const { zone, auth } = usePage().props;
    const permissions = auth.membership?.permissions ?? [];
    const everywhere = auth.membership?.everywhere ?? [];
    const roles = auth.membership?.roles ?? [];
    const tenant = zone === 'tenant';

    const items: NavItem[] = [
        {
            title: zone === 'central' ? 'My academies' : 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
    ];

    if (tenant && auth.membership) {
        items.push({
            title: 'My courses',
            href: myCourses(),
            icon: GraduationCap,
        });
        items.push({
            title: 'My schedule',
            href: schedule(),
            icon: CalendarDays,
        });
    }

    if (tenant && roles.includes('parent')) {
        items.push({ title: 'My children', href: children(), icon: Baby });
    }

    if (tenant && permissions.includes('courses.edit')) {
        items.push({ title: 'Courses', href: manageCourses(), icon: BookOpen });
    }

    if (tenant && everywhere.includes('courses.publish')) {
        items.push({ title: 'Bundles', href: bundles(), icon: Package });
    }

    if (
        tenant &&
        (permissions.includes('students.view') ||
            permissions.includes('students.manage')) &&
        !roles.every((r) => r === 'student' || r === 'parent')
    ) {
        items.push({ title: 'Students', href: students(), icon: Users });
    }

    if (
        tenant &&
        (permissions.includes('attendance.manage') ||
            everywhere.includes('attendance.view'))
    ) {
        items.push({ title: 'Classes', href: classes(), icon: School });
    }

    if (tenant && everywhere.includes('staff.manage')) {
        items.push({ title: 'Teachers', href: teachers(), icon: UserRound });
    } else if (tenant && permissions.includes('courses.edit')) {
        items.push({
            title: 'My teacher profile',
            href: teacherProfile(),
            icon: UserRound,
        });
    }

    if (tenant && everywhere.includes('settings.manage')) {
        items.push({
            title: 'Certificates',
            href: certificates(),
            icon: Award,
        });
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
