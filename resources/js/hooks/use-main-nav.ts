import { usePage } from '@inertiajs/react';
import {
    Award,
    Baby,
    BarChart3,
    Bell,
    BookOpen,
    Building2,
    Coins,
    Activity,
    HandCoins,
    HardDrive,
    Inbox,
    Library,
    KeyRound,
    LifeBuoy,
    Network,
    Settings2,
    ShieldAlert,
    ShieldCheck,
    Star,
    MessageCircleQuestion,
    UserCog,
    Wallet,
    CreditCard,
    CalendarDays,
    FileText,
    GraduationCap,
    Gem,
    Globe,
    LayoutGrid,
    Mail,
    Megaphone,
    MessageSquare,
    TicketPercent,
    TrendingUp,
    Sparkles,
    Webhook,
    Package,
    Palette,
    PlugZap,
    Receipt,
    School,
    ScrollText,
    UserRound,
    UsersRound,
    Video,
    Users,
    TriangleAlert,
} from 'lucide-react';
import { dashboard, myEarnings, schedule } from '@/routes';
import {
    audit as platformAudit,
    domains as platformDomains,
    payments as platformPayments,
    security as platformSecurity,
    usage as platformUsage,
} from '@/routes/admin';
import { index as platformAcademies } from '@/routes/admin/academies';
import { edit as platformSettings } from '@/routes/admin/settings';
import { index as ticketDesk } from '@/routes/admin/tickets';
import { index as analytics } from '@/routes/manage/analytics';
import { index as finance } from '@/routes/manage/finance';
import { index as marketing } from '@/routes/manage/marketing';
import { index as messaging } from '@/routes/manage/messaging';
import { index as webhooks } from '@/routes/manage/webhooks';
import { index as aiSettings } from '@/routes/manage/ai';
import { index as organization } from '@/routes/manage/organization';
import { index as institutionReports } from '@/routes/manage/reports';
import { index as rolesPage } from '@/routes/manage/roles';
import { index as staffPage } from '@/routes/manage/staff';
import { index as support } from '@/routes/manage/support';
import { index as supportAccess } from '@/routes/manage/support-access';
import { revenue } from '@/routes/admin/billing';
import { index as billingAcademies } from '@/routes/admin/billing/academies';
import { index as plans } from '@/routes/admin/billing/plans';
import { index as auditLog } from '@/routes/audit-log';
import { index as children } from '@/routes/children';
import { index as family } from '@/routes/family';
import { index as myHelp } from '@/routes/help';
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
import { index as helpDesk } from '@/routes/manage/help-desk';
import { index as teacherEarnings } from '@/routes/manage/teacher-earnings';
import { index as manageLibrary } from '@/routes/manage/library';
import { index as manageQuestions } from '@/routes/manage/lesson-questions';
import { index as manageReviews } from '@/routes/manage/reviews';
import { show as billing } from '@/routes/manage/billing';
import { edit as branding } from '@/routes/manage/branding';
import { index as bundles } from '@/routes/manage/bundles';
import { index as certificates } from '@/routes/manage/certificates';
import { index as classes } from '@/routes/manage/classes';
import { index as domains } from '@/routes/manage/domains';
import { edit as email } from '@/routes/manage/email';
import { index as pages } from '@/routes/manage/pages';
import { index as atRisk } from '@/routes/manage/at-risk';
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
    const { zone, auth, unreadNotifications, academy } = usePage().props;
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

    if (tenant && (roles.includes('student') || roles.includes('parent'))) {
        items.push({ title: 'My orders', href: myOrders(), icon: Receipt });
    }

    if (tenant && auth.membership?.hasEarnings) {
        items.push({
            title: 'My earnings',
            href: myEarnings(),
            icon: HandCoins,
        });
    }

    if (tenant && roles.includes('parent')) {
        items.push({ title: 'My children', href: children(), icon: Baby });
    }

    if (tenant && (roles.includes('student') || roles.includes('parent'))) {
        items.push({ title: 'Family', href: family(), icon: UsersRound });
        items.push({ title: 'My messages', href: myHelp(), icon: Mail });
    }

    if (tenant && permissions.includes('courses.edit')) {
        items.push({ title: 'Courses', href: manageCourses(), icon: BookOpen });
        items.push({ title: 'Reviews', href: manageReviews(), icon: Star });
        items.push({
            title: 'Student questions',
            href: manageQuestions(),
            icon: MessageCircleQuestion,
        });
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
        items.push({
            title: 'Students at risk',
            href: atRisk(),
            icon: TriangleAlert,
        });
    }

    if (tenant && everywhere.includes('students.manage')) {
        items.push({ title: 'Help desk', href: helpDesk(), icon: Inbox });
    }

    if (
        tenant &&
        (everywhere.includes('settings.manage') ||
            everywhere.includes('marketing.manage'))
    ) {
        items.push({ title: 'Library', href: manageLibrary(), icon: Library });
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
        items.push({
            title: 'Teacher earnings',
            href: teacherEarnings(),
            icon: HandCoins,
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

    if (
        tenant &&
        permissions.includes('reports.view') &&
        !roles.every(
            (r) =>
                r === 'teacher' ||
                r === 'teaching_assistant' ||
                r === 'student' ||
                r === 'parent',
        )
    ) {
        items.push({ title: 'Analytics', href: analytics(), icon: TrendingUp });
    }

    if (tenant && everywhere.includes('marketing.manage')) {
        items.push({
            title: 'Marketing',
            href: marketing(),
            icon: TicketPercent,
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
        items.push({
            title: 'SMS and WhatsApp',
            href: messaging(),
            icon: MessageSquare,
        });
        items.push({ title: 'Webhooks', href: webhooks(), icon: Webhook });
        items.push({
            title: 'AI features',
            href: aiSettings(),
            icon: Sparkles,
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

    if (
        tenant &&
        (permissions.includes('subscription.view') ||
            permissions.includes('subscription.manage'))
    ) {
        items.push({ title: 'Plan and billing', href: billing(), icon: Gem });
    }

    if (
        tenant &&
        academy?.type === 'institution' &&
        permissions.includes('branches.manage')
    ) {
        items.push({
            title: 'Branches and departments',
            href: organization(),
            icon: Network,
        });
    }

    if (tenant && permissions.includes('staff.manage')) {
        items.push({ title: 'Staff', href: staffPage(), icon: UserCog });
    }

    if (tenant && everywhere.includes('roles.manage')) {
        items.push({
            title: 'Roles and permissions',
            href: rolesPage(),
            icon: KeyRound,
        });
    }

    if (
        tenant &&
        (everywhere.includes('reports.view') ||
            roles.includes('branch_manager'))
    ) {
        items.push({
            title: 'Reports',
            href: institutionReports(),
            icon: Activity,
        });
    }

    if (
        tenant &&
        (everywhere.includes('reports.financial') ||
            everywhere.includes('orders.manage'))
    ) {
        items.push({ title: 'Finance', href: finance(), icon: Wallet });
    }

    if (tenant && permissions.includes('support.tickets')) {
        items.push({ title: 'M3een support', href: support(), icon: LifeBuoy });
    }

    if (tenant && everywhere.includes('support_access.approve')) {
        items.push({
            title: 'Support access',
            href: supportAccess(),
            icon: ShieldCheck,
        });
    }

    const platform = auth.platform ?? [];

    if (zone === 'admin' && platform.length > 0) {
        items.push({
            title: 'Academies',
            href: platformAcademies(),
            icon: School,
        });
    }

    if (zone === 'admin' && platform.includes('platform.tickets.manage')) {
        items.push({
            title: 'Support tickets',
            href: ticketDesk(),
            icon: LifeBuoy,
        });
    }

    if (
        zone === 'admin' &&
        (platform.includes('platform.domains.manage') ||
            platform.includes('platform.usage.view'))
    ) {
        items.push({ title: 'Domains', href: platformDomains(), icon: Globe });
    }

    if (zone === 'admin' && platform.includes('platform.usage.view')) {
        items.push({
            title: 'Usage and storage',
            href: platformUsage(),
            icon: HardDrive,
        });
    }

    if (
        zone === 'admin' &&
        (platform.includes('platform.payments.monitor') ||
            platform.includes('platform.payments.view'))
    ) {
        items.push({
            title: 'Payment monitoring',
            href: platformPayments(),
            icon: CreditCard,
        });
    }

    if (
        zone === 'admin' &&
        platform.some((p) => p.startsWith('platform.plans.'))
    ) {
        items.push({ title: 'Plans', href: plans(), icon: Gem });
    }

    if (
        zone === 'admin' &&
        (platform.includes('platform.billing.view') ||
            platform.includes('platform.billing.manage') ||
            platform.includes('platform.overrides.manage'))
    ) {
        items.push({
            title: 'Academy subscriptions',
            href: billingAcademies(),
            icon: Building2,
        });
    }

    if (
        zone === 'admin' &&
        (platform.includes('platform.billing.view') ||
            platform.includes('platform.billing.manage'))
    ) {
        items.push({ title: 'M3een revenue', href: revenue(), icon: Coins });
    }

    if (
        zone === 'admin' &&
        (platform.includes('platform.audit.view') ||
            platform.includes('platform.audit.manage'))
    ) {
        items.push({
            title: 'Platform audit log',
            href: platformAudit(),
            icon: ScrollText,
        });
        items.push({
            title: 'Security monitoring',
            href: platformSecurity(),
            icon: ShieldAlert,
        });
    }

    if (zone === 'admin' && platform.includes('platform.configure')) {
        items.push({
            title: 'Platform settings',
            href: platformSettings(),
            icon: Settings2,
        });
    }

    if (zone === 'tenant' && permissions.includes('audit.view')) {
        items.push({ title: 'Audit log', href: auditLog(), icon: ScrollText });
    }

    return items;
}
