import { Head, Link, usePage } from '@inertiajs/react';
import {
    Award,
    Bell,
    BookOpen,
    CalendarClock,
    CheckCircle2,
    Circle,
    FileText,
    Globe,
    GraduationCap,
    Mail,
    Palette,
    PlayCircle,
    Users,
    Video,
} from 'lucide-react';
import type { CourseCardData } from '@/components/academy/site/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { formatDate } from '@/lib/course';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { index as learnIndex, lesson as lessonRoute } from '@/routes/learn';
import { index as liveIndex, show as liveShow } from '@/routes/live';
import { edit as branding } from '@/routes/manage/branding';
import { index as manageCourses } from '@/routes/manage/courses';
import { index as domains } from '@/routes/manage/domains';
import { edit as email } from '@/routes/manage/email';
import { index as pages } from '@/routes/manage/pages';
import { index as gateways } from '@/routes/manage/payments/gateways';
import {
    index as notificationsIndex,
    open as openNotification,
} from '@/routes/notifications';
import { courses } from '@/routes/site';
import { show as courseShow } from '@/routes/site/courses';

type Learning = {
    id: string;
    status: string;
    progress_percent: number;
    last_lesson_id: string | null;
    course: CourseCardData;
};

type LiveRow = {
    id: string;
    title: string;
    course: string | null;
    starts_at: string;
    duration_minutes: number;
    status: string;
    joinable: boolean;
};

type NotificationRow = {
    id: string;
    type: string;
    data: Record<string, string | number | null>;
    read_at: string | null;
    created_at: string;
};

type Overview = {
    courses: number;
    drafts: number;
    students: number;
    newEnrollments: number;
    upcomingLive: number;
};

type SetupStep = {
    key: 'logo' | 'homepage' | 'course' | 'payments';
    done: boolean;
};

/**
 * Academy dashboard (an academy's own host), in the academy's brand. Every
 * member sees their own learning; academy-wide staff also get an overview
 * and a setup checklist. All data comes from the server, scoped to this
 * academy and, for learning, to the member.
 */
export default function Dashboard({
    memberSince,
    learning,
    live,
    notifications,
    certificatesCount,
    overview,
    setup,
}: {
    memberSince: string | null;
    learning: Learning[];
    live: LiveRow[];
    notifications: NotificationRow[];
    certificatesCount: number;
    overview: Overview | null;
    setup: SetupStep[] | null;
}) {
    const { t, locale } = useTrans();
    const { academy, auth } = usePage().props;
    const permissions = auth.membership?.permissions ?? [];
    const shortcuts = [
        permissions.includes('settings.manage') && {
            label: 'Branding',
            href: branding(),
            icon: Palette,
        },
        permissions.includes('settings.manage') && {
            label: 'Pages',
            href: pages(),
            icon: FileText,
        },
        permissions.includes('domains.manage') && {
            label: 'Domains',
            href: domains(),
            icon: Globe,
        },
        permissions.includes('domains.manage') && {
            label: 'Email',
            href: email(),
            icon: Mail,
        },
    ].filter((item) => item !== false);

    const setupLinks = {
        logo: { label: 'Add your logo and colours', href: branding() },
        homepage: { label: 'Build your homepage', href: pages() },
        course: { label: 'Publish your first course', href: manageCourses() },
        payments: { label: 'Connect a payment gateway', href: gateways() },
    } as const;
    const setupDone = setup?.filter((s) => s.done).length ?? 0;
    // Staff who are not studying here see no empty "continue learning" box.
    const showLearning = learning.length > 0 || overview === null;
    const name = auth.user?.name?.split(' ')[0] ?? '';

    const values = (n: NotificationRow) =>
        Object.fromEntries(
            Object.entries(n.data ?? {}).map(([k, v]) => [k, String(v ?? '')]),
        );

    return (
        <>
            <Head title={t('Dashboard')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {academy?.name}
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight md:text-3xl">
                            {name
                                ? t('Welcome back, :name', { name })
                                : t('Dashboard')}
                        </h1>
                    </div>
                    <Button asChild variant="brand-outline">
                        <Link href={courses()}>
                            <BookOpen className="size-4" />
                            {t('Browse courses')}
                        </Link>
                    </Button>
                </header>

                {setup && setupDone < setup.length && (
                    <Card data-test="setup-checklist">
                        <CardHeader className="gap-1">
                            <CardTitle>{t('Set up your academy')}</CardTitle>
                            <p className="text-sm text-muted-foreground">
                                {t(':done of :total steps done', {
                                    done: String(setupDone),
                                    total: String(setup.length),
                                })}
                            </p>
                            <div
                                className="mt-2 h-2 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-valuemin={0}
                                aria-valuemax={setup.length}
                                aria-valuenow={setupDone}
                                aria-label={t('Set up your academy')}
                            >
                                <div
                                    className="h-full rounded-full bg-brand"
                                    style={{
                                        width: `${(setupDone / setup.length) * 100}%`,
                                    }}
                                />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <ul className="grid gap-2 sm:grid-cols-2">
                                {setup.map((step) => (
                                    <li key={step.key}>
                                        <Link
                                            href={setupLinks[step.key].href}
                                            className="flex items-center gap-3 rounded-xl border p-3 text-sm transition-colors hover:border-brand focus-visible:outline-2"
                                            data-test={`setup-${step.key}`}
                                            data-done={step.done}
                                        >
                                            {step.done ? (
                                                <CheckCircle2
                                                    className="size-5 shrink-0 text-emerald-600"
                                                    aria-hidden="true"
                                                />
                                            ) : (
                                                <Circle
                                                    className="size-5 shrink-0 text-muted-foreground"
                                                    aria-hidden="true"
                                                />
                                            )}
                                            <span
                                                className={
                                                    step.done
                                                        ? 'text-muted-foreground line-through'
                                                        : 'font-medium'
                                                }
                                            >
                                                {t(setupLinks[step.key].label)}
                                            </span>
                                            <span className="sr-only">
                                                {step.done
                                                    ? t('Done')
                                                    : t('Not done yet')}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}

                {overview && (
                    <section
                        aria-label={t('Academy overview')}
                        className="grid grid-cols-2 gap-3 lg:grid-cols-4"
                        data-test="overview"
                    >
                        <Stat
                            icon={BookOpen}
                            label={t('Published courses')}
                            value={overview.courses}
                            hint={
                                overview.drafts > 0
                                    ? t(':count drafts', {
                                          count: String(overview.drafts),
                                      })
                                    : undefined
                            }
                        />
                        <Stat
                            icon={Users}
                            label={t('Students')}
                            value={overview.students}
                        />
                        <Stat
                            icon={GraduationCap}
                            label={t('New enrollments (30 days)')}
                            value={overview.newEnrollments}
                        />
                        <Stat
                            icon={Video}
                            label={t('Upcoming live sessions')}
                            value={overview.upcomingLive}
                        />
                    </section>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    {showLearning && (
                        <section className="grid content-start gap-3 lg:col-span-2">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-lg font-semibold">
                                    {t('Continue learning')}
                                </h2>
                                {learning.length > 0 && (
                                    <Link
                                        href={learnIndex()}
                                        className="text-sm font-medium text-brand-secondary hover:underline"
                                    >
                                        {t('My learning')}
                                    </Link>
                                )}
                            </div>
                            {learning.length === 0 ? (
                                <EmptyState
                                    icon={BookOpen}
                                    title={t(
                                        'You are not enrolled in any course yet.',
                                    )}
                                    action={
                                        <Button asChild variant="brand">
                                            <Link href={courses()}>
                                                {t('Browse courses')}
                                            </Link>
                                        </Button>
                                    }
                                />
                            ) : (
                                <ul
                                    className="grid gap-3 sm:grid-cols-2"
                                    data-test="learning"
                                >
                                    {learning.map((e) => (
                                        <li key={e.id}>
                                            <LearningCard item={e} />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    )}

                    <aside
                        className={
                            showLearning
                                ? 'grid content-start gap-6'
                                : 'grid content-start gap-6 lg:col-span-3 lg:grid-cols-3'
                        }
                    >
                        <Card>
                            <CardHeader className="flex-row items-center justify-between">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <CalendarClock
                                        className="size-4 text-brand-accent"
                                        aria-hidden="true"
                                    />
                                    {t('Upcoming live sessions')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {live.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('No live sessions coming up.')}
                                    </p>
                                ) : (
                                    <ul className="grid gap-2" data-test="live">
                                        {live.map((s) => (
                                            <li key={s.id}>
                                                <Link
                                                    href={liveShow(s.id)}
                                                    className="grid gap-0.5 rounded-xl border p-3 text-sm hover:border-brand"
                                                >
                                                    <span className="flex items-center justify-between gap-2 font-medium">
                                                        {s.title}
                                                        {s.joinable && (
                                                            <Badge variant="success">
                                                                {t('Open now')}
                                                            </Badge>
                                                        )}
                                                    </span>
                                                    {s.course && (
                                                        <span className="text-muted-foreground">
                                                            {s.course}
                                                        </span>
                                                    )}
                                                    <span className="text-xs text-muted-foreground">
                                                        {formatDateTime(
                                                            s.starts_at,
                                                            locale,
                                                        )}
                                                    </span>
                                                </Link>
                                            </li>
                                        ))}
                                        <li>
                                            <Link
                                                href={liveIndex()}
                                                className="text-sm font-medium text-brand-secondary hover:underline"
                                            >
                                                {t('All live sessions')}
                                            </Link>
                                        </li>
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Bell
                                        className="size-4 text-brand-accent"
                                        aria-hidden="true"
                                    />
                                    {t('Notifications')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {notifications.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('Nothing new.')}
                                    </p>
                                ) : (
                                    <ul
                                        className="grid gap-2"
                                        data-test="notifications"
                                    >
                                        {notifications.map((n) => (
                                            <li key={n.id}>
                                                <Link
                                                    href={openNotification(
                                                        n.id,
                                                    )}
                                                    className="flex gap-2 rounded-xl p-2 text-sm hover:bg-muted"
                                                >
                                                    <span
                                                        className={`mt-1.5 size-2 shrink-0 rounded-full ${n.read_at ? 'bg-transparent' : 'bg-brand'}`}
                                                        aria-hidden="true"
                                                    />
                                                    <span className="grid gap-0.5">
                                                        <span
                                                            className={
                                                                n.read_at
                                                                    ? ''
                                                                    : 'font-medium'
                                                            }
                                                        >
                                                            {t(
                                                                `notification.${n.type}.title`,
                                                                values(n),
                                                            )}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {formatDateTime(
                                                                n.created_at,
                                                                locale,
                                                            )}
                                                        </span>
                                                    </span>
                                                </Link>
                                            </li>
                                        ))}
                                        <li>
                                            <Link
                                                href={notificationsIndex()}
                                                className="text-sm font-medium text-brand-secondary hover:underline"
                                            >
                                                {t('All notifications')}
                                            </Link>
                                        </li>
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    {t('Academy')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3 text-sm text-muted-foreground">
                                <div className="flex flex-wrap gap-2">
                                    {(auth.membership?.roles ?? []).map(
                                        (role) => (
                                            <Badge
                                                key={role}
                                                variant="brand"
                                                data-test="role"
                                            >
                                                {t(`role.${role}`)}
                                            </Badge>
                                        ),
                                    )}
                                </div>
                                {certificatesCount > 0 && (
                                    <Link
                                        href={learnIndex()}
                                        className="flex items-center gap-2 text-foreground hover:underline"
                                    >
                                        <Award
                                            className="size-4 text-brand-accent"
                                            aria-hidden="true"
                                        />
                                        {t(':count certificates', {
                                            count: String(certificatesCount),
                                        })}
                                    </Link>
                                )}
                                {memberSince && (
                                    <span>
                                        {t('Member since :date', {
                                            date: formatDate(
                                                memberSince,
                                                locale,
                                            ),
                                        })}
                                    </span>
                                )}
                                {shortcuts.length > 0 && (
                                    <div
                                        className="flex flex-wrap gap-2 border-t pt-3"
                                        data-test="setup"
                                    >
                                        {shortcuts.map((item) => (
                                            <Button
                                                key={item.label}
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <Link href={item.href}>
                                                    <item.icon className="size-4" />
                                                    {t(item.label)}
                                                </Link>
                                            </Button>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </aside>
                </div>
            </div>
        </>
    );
}

function Stat({
    icon: Icon,
    label,
    value,
    hint,
}: {
    icon: typeof BookOpen;
    label: string;
    value: number;
    hint?: string;
}) {
    return (
        <Card className="gap-2 p-4">
            <span className="flex items-center gap-2 text-sm text-muted-foreground">
                <Icon className="size-4 text-brand-accent" aria-hidden="true" />
                {label}
            </span>
            <span className="text-2xl font-bold tabular-nums">{value}</span>
            {hint && (
                <span className="text-xs text-muted-foreground">{hint}</span>
            )}
        </Card>
    );
}

function LearningCard({ item }: { item: Learning }) {
    const { t } = useTrans();
    const { course } = item;
    const href = item.last_lesson_id
        ? lessonRoute({ course: course.slug, lesson: item.last_lesson_id })
        : courseShow(course.slug);

    return (
        <article className="flex h-full flex-col overflow-hidden rounded-2xl border bg-card shadow-xs">
            <div className="aspect-video bg-muted">
                {course.cover_url ? (
                    <img
                        src={course.cover_url}
                        alt=""
                        className="size-full object-cover"
                        loading="lazy"
                    />
                ) : (
                    <div className="flex size-full items-center justify-center bg-brand/10 text-brand">
                        <BookOpen className="size-8" aria-hidden="true" />
                    </div>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-3 p-4">
                <h3 className="line-clamp-2 font-semibold">{course.title}</h3>
                <div className="grid gap-1">
                    <div
                        className="h-2 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={item.progress_percent}
                        aria-label={course.title}
                    >
                        <div
                            className="h-full rounded-full bg-brand-accent"
                            style={{ width: `${item.progress_percent}%` }}
                        />
                    </div>
                    <span className="text-xs text-muted-foreground">
                        {item.status === 'completed'
                            ? t('Completed')
                            : t(':percent% complete', {
                                  percent: String(item.progress_percent),
                              })}
                    </span>
                </div>
                <Button
                    asChild
                    variant="brand"
                    size="sm"
                    className="mt-auto self-start"
                >
                    <Link href={href}>
                        <PlayCircle className="size-4" />
                        {item.last_lesson_id ? t('Continue') : t('Start')}
                    </Link>
                </Button>
            </div>
        </article>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
