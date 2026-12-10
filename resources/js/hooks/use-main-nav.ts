import { usePage } from '@inertiajs/react';
import {
    Award,
    Baby,
    BarChart3,
    Bell,
    BookOpen,
    CreditCard,
    CalendarDays,
    FileText,
    GraduationCap,
    Globe,
    LayoutGrid,
    Mail,
    Megaphone,
    Package,
    Palette,
    PlugZap,
    Receipt,
    School,
    ScrollText,
    UserRound,
    Video,
    Users,
} from 'lucide-react';
import { dashboard, schedule } from '@/routes';
import { index as auditLog } from '@/routes/audit-log';
import { index as children } from '@/routes/children';
import { index as myCourses } from '@/routes/learn';
import { index as myLive } from '@/routes/live';
import { index as notifications } from '@/routes/notifications';
import { index as myOrders } from '@/routes/orders';
import { index as manageOrders } from '@/routes/manage/orders';
import { reports as paymentReports } from '@/routes/manage/payments';
import { index as gateways } from '@/routes/manage/payments/gateways';
import { index as announcements } from '@/routes/manage/announcements';
import { edit as integrations } from '@/routes/manage/integrations';
import { index as manageLive } from '@/routes/manage/live';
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
    const { zone, auth, unreadNotifications } = usePage().props;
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
        if (permissions.includes('live.join')) {
            items.push({
                title: 'My live sessions',
                href: myLive(),
                icon: Video,
            });
        }
        items.push({
            title: 'Notifications',
            href: notifications(),
            icon: Bell,
            badge: unreadNotifications,
        });
    }

    if (tenant && roles.includes('student')) {
        items.push({ title: 'My orders', href: myOrders(), icon: Receipt });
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

    if (
        tenant &&
        (permissions.includes('live.manage') ||
            everywhere.includes('live.view'))
    ) {
        items.push({ title: 'Live sessions', href: manageLive(), icon: Video });
    }

    if (
        tenant &&
        (permissions.includes('orders.view') ||
            permissions.includes('orders.manage')) &&
        !roles.every((r) => r === 'student' || r === 'parent')
    ) {
        items.push({ title: 'Orders', href: manageOrders(), icon: Receipt });
    }

    if (
        tenant &&
        (everywhere.includes('reports.financial') ||
            everywhere.includes('orders.manage'))
    ) {
        items.push({
            title: 'Payment reports',
            href: paymentReports(),
            icon: BarChart3,
        });
    }

    if (
        tenant &&
        (permissions.includes('gateways.manage') ||
            permissions.includes('gateways.view'))
    ) {
        items.push({
            title: 'Payment gateways',
            href: gateways(),
            icon: CreditCard,
        });
    }

    if (tenant && permissions.includes('announcements.manage')) {
        items.push({
            title: 'Announcements',
            href: announcements(),
            icon: Megaphone,
        });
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
        items.push({
            title: 'Integrations',
            href: integrations(),
            icon: PlugZap,
        });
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
