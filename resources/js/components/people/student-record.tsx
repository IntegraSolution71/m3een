import { Link } from '@inertiajs/react';
import {
    Award,
    CalendarCheck,
    ClipboardCheck,
    GraduationCap,
    Target,
    Users,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';

export type AttendanceStatus = 'present' | 'late' | 'absent' | 'excused';

export type StudentRecordData = {
    enrollments: {
        id: string;
        course_id: string;
        course: string;
        status: string;
        source: string;
        progress_percent: number;
        starts_at: string;
        completed_at: string | null;
        last_activity_at: string | null;
    }[];
    classes: { id: string; name: string }[];
    attendance: {
        summary: Record<AttendanceStatus, number>;
        recent: {
            id: string;
            status: AttendanceStatus;
            note: string | null;
            class: string | null;
            title: string | null;
            starts_at: string;
        }[];
    };
    results: {
        id: string;
        assessment: string;
        course: string | null;
        number: number;
        score: number | null;
        max_score: number;
        percent: number | null;
        passed: boolean | null;
        graded_at: string | null;
        url: string;
    }[];
    weak_topics: {
        course_id: string;
        course: string;
        topic: string;
        percent: number;
        answers: number;
    }[];
    certificates: {
        serial: string;
        course_title: string;
        issued_at: string;
        valid: boolean;
        url: string;
    }[];
};

export const attendanceTone: Record<AttendanceStatus, string> = {
    present:
        'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200',
    late: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
    absent: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
    excused:
        'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
};

/**
 * A student's learning record: courses and progress, classes,
 * attendance and certificates. Used by staff and by parents.
 */
export function StudentRecord({ record }: { record: StudentRecordData }) {
    const { t, locale } = useTrans();
    const statuses: AttendanceStatus[] = [
        'present',
        'late',
        'absent',
        'excused',
    ];

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <Card className="lg:col-span-2">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <GraduationCap className="size-5" />
                        {t('Courses')}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    {record.enrollments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('Not enrolled in any course yet.')}
                        </p>
                    ) : (
                        <ul className="grid gap-3">
                            {record.enrollments.map((e) => (
                                <li key={e.id} className="grid gap-1">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-medium">
                                            {e.course}
                                        </span>
                                        <Badge
                                            variant={
                                                e.status === 'revoked'
                                                    ? 'outline'
                                                    : 'secondary'
                                            }
                                        >
                                            {t(`enrollment_status.${e.status}`)}
                                        </Badge>
                                    </div>
                                    <div
                                        className="h-2 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        aria-valuenow={e.progress_percent}
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-label={e.course}
                                    >
                                        <div
                                            className="h-full bg-[var(--brand-primary)]"
                                            style={{
                                                width: `${e.progress_percent}%`,
                                            }}
                                        />
                                    </div>
                                    <div className="flex justify-between text-xs text-muted-foreground">
                                        <span>
                                            {t('Enrolled')}{' '}
                                            {formatDate(e.starts_at, locale)}
                                        </span>
                                        <span className="tabular-nums">
                                            {e.progress_percent}%
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <CalendarCheck className="size-5" />
                        {t('Attendance')}
                    </CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4">
                    <dl className="grid grid-cols-4 gap-2 text-center">
                        {statuses.map((s) => (
                            <div
                                key={s}
                                className={`rounded-lg p-2 ${attendanceTone[s]}`}
                            >
                                <dt className="text-xs">
                                    {t(`attendance_status.${s}`)}
                                </dt>
                                <dd className="text-lg font-semibold tabular-nums">
                                    {record.attendance.summary[s] ?? 0}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {record.attendance.recent.length > 0 && (
                        <ul className="grid gap-2 text-sm">
                            {record.attendance.recent.slice(0, 10).map((r) => (
                                <li
                                    key={r.id}
                                    className="flex items-center justify-between gap-2"
                                >
                                    <span>
                                        {r.class}
                                        {r.title ? ` · ${r.title}` : ''}
                                        <span className="ms-2 text-xs text-muted-foreground">
                                            {formatDate(r.starts_at, locale)}
                                        </span>
                                    </span>
                                    <span
                                        className={`rounded px-2 py-0.5 text-xs ${attendanceTone[r.status]}`}
                                    >
                                        {t(`attendance_status.${r.status}`)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>

            <Card className="lg:col-span-2">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <ClipboardCheck className="size-5" />
                        {t('Exam results')}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    {record.results.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('No results yet.')}
                        </p>
                    ) : (
                        <ul className="grid gap-2">
                            {record.results.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex flex-wrap items-center gap-2 text-sm"
                                >
                                    <Link
                                        href={r.url}
                                        className="font-medium hover:underline"
                                    >
                                        {r.assessment}
                                    </Link>
                                    {r.course && (
                                        <span className="text-muted-foreground">
                                            {r.course}
                                        </span>
                                    )}
                                    <span className="ms-auto tabular-nums">
                                        {r.score ?? 0} / {r.max_score}
                                        {r.percent !== null &&
                                            ` (${r.percent}%)`}
                                    </span>
                                    {r.passed !== null && (
                                        <Badge
                                            variant={
                                                r.passed
                                                    ? 'default'
                                                    : 'destructive'
                                            }
                                        >
                                            {r.passed
                                                ? t('Passed')
                                                : t('Not passed')}
                                        </Badge>
                                    )}
                                    {r.graded_at && (
                                        <span className="text-xs text-muted-foreground">
                                            {formatDate(r.graded_at, locale)}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {record.weak_topics.length > 0 && (
                        <div
                            className="mt-4 grid gap-2"
                            data-test="weak-topics"
                        >
                            <h3 className="flex items-center gap-2 text-sm font-medium">
                                <Target className="size-4" />
                                {t('Weak topics')}
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                {t(
                                    'Topics where fewer than 60% of the marks were earned, over 3 answers or more.',
                                )}
                            </p>
                            <ul className="flex flex-wrap gap-2">
                                {record.weak_topics.map((w) => (
                                    <li key={`${w.course_id}-${w.topic}`}>
                                        <Badge variant="outline">
                                            {w.topic}
                                            <span className="text-muted-foreground">
                                                {' · '}
                                                {w.course}
                                            </span>
                                            <span dir="ltr">{w.percent}%</span>
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </CardContent>
            </Card>

            <div className="grid gap-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Users className="size-5" />
                            {t('Classes')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {record.classes.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('Not in any class.')}
                            </p>
                        ) : (
                            <ul className="flex flex-wrap gap-2">
                                {record.classes.map((c) => (
                                    <li key={c.id}>
                                        <Badge variant="secondary">
                                            {c.name}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Award className="size-5" />
                            {t('Certificates')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {record.certificates.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No certificates yet.')}
                            </p>
                        ) : (
                            <ul className="grid gap-2 text-sm">
                                {record.certificates.map((c) => (
                                    <li
                                        key={c.serial}
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <a
                                            href={c.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="hover:underline"
                                        >
                                            {c.course_title}
                                        </a>
                                        <span className="text-xs text-muted-foreground">
                                            {c.valid
                                                ? formatDate(
                                                      c.issued_at,
                                                      locale,
                                                  )
                                                : t('Revoked')}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
