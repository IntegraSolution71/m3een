import { Head, Link, useForm } from '@inertiajs/react';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { update as updateSettings } from '@/routes/manage/at-risk/settings';
import { show as showStudent } from '@/routes/manage/students';

type Reason = 'inactive' | 'behind' | 'failed_exams' | 'absences';

type CourseRow = {
    course_id: string;
    course: string;
    progress: number;
    course_average: number | null;
    days_idle: number;
    failed_exams: number;
    absences: number;
    reasons: Reason[];
};

type Student = {
    membership_id: string;
    name: string;
    risk: 'high' | 'medium';
    score: number;
    courses: CourseRow[];
};

type Props = {
    students: Student[];
    settings: { inactive_days: number; parent_alerts: boolean };
    rules: {
        behind_points: number;
        min_students: number;
        window_days: number;
        absences: number;
    };
    canSeeStudent: boolean;
    canChangeSettings: boolean;
};

/**
 * Students who may be dropping out, with the reasons per course and an
 * engagement score. Rules only, no AI.
 */
export default function AtRisk({
    students,
    settings,
    rules,
    canSeeStudent,
    canChangeSettings,
}: Props) {
    const { t } = useTrans();

    const reasonText = (reason: Reason, row: CourseRow) => {
        switch (reason) {
            case 'inactive':
                return t('No activity for :days days', {
                    days: row.days_idle,
                });
            case 'behind':
                return t('Progress :progress% (course average :average%)', {
                    progress: row.progress,
                    average: row.course_average ?? 0,
                });
            case 'failed_exams':
                return t('Failed exams: :count', {
                    count: row.failed_exams,
                });
            case 'absences':
                return t('Absences: :count', { count: row.absences });
        }
    };

    return (
        <>
            <Head title={t('Students at risk')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">
                        {t('Students at risk')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Students listed here had no lesson activity for :days days, are :points points or more behind their course average, failed an exam in the last :window days, or missed :absences or more classes. Students who joined in the last :days days are not listed.',
                            {
                                days: settings.inactive_days,
                                points: rules.behind_points,
                                window: rules.window_days,
                                absences: rules.absences,
                            },
                        )}
                    </p>
                </div>

                {students.length === 0 ? (
                    <EmptyState title={t('No student is at risk right now.')} />
                ) : (
                    <Card>
                        <CardContent className="overflow-x-auto pt-6">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground">
                                    <tr>
                                        <th className="py-1 text-start font-medium">
                                            {t('Student')}
                                        </th>
                                        <th className="py-1 text-start font-medium">
                                            {t('Risk')}
                                        </th>
                                        <th className="py-1 text-start font-medium">
                                            {t('Engagement')}
                                        </th>
                                        <th className="py-1 text-start font-medium">
                                            {t('Reasons')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {students.map((s) => (
                                        <tr
                                            key={s.membership_id}
                                            className="border-t align-top"
                                            data-test="at-risk-row"
                                        >
                                            <td className="py-2 font-medium">
                                                {canSeeStudent ? (
                                                    <Link
                                                        href={showStudent(
                                                            s.membership_id,
                                                        )}
                                                        className="underline-offset-4 hover:underline"
                                                    >
                                                        {s.name}
                                                    </Link>
                                                ) : (
                                                    s.name
                                                )}
                                            </td>
                                            <td className="py-2">
                                                <Badge
                                                    variant={
                                                        s.risk === 'high'
                                                            ? 'destructive'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {s.risk === 'high'
                                                        ? t('High')
                                                        : t('Medium')}
                                                </Badge>
                                            </td>
                                            <td className="py-2" dir="ltr">
                                                {s.score}/100
                                            </td>
                                            <td className="py-2">
                                                <ul className="grid gap-1">
                                                    {s.courses.map((c) => (
                                                        <li key={c.course_id}>
                                                            <span className="font-medium">
                                                                {c.course}
                                                            </span>
                                                            <span className="text-muted-foreground">
                                                                {': '}
                                                                {c.reasons
                                                                    .map((r) =>
                                                                        reasonText(
                                                                            r,
                                                                            c,
                                                                        ),
                                                                    )
                                                                    .join(
                                                                        ' · ',
                                                                    )}
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}

                <p className="text-xs text-muted-foreground">
                    {t(
                        'Engagement (0 to 100): 40 for recent activity, 30 for progress against the course average, 30 for exam scores in the last :window days.',
                        { window: rules.window_days },
                    )}
                </p>

                {canChangeSettings && <SettingsCard settings={settings} />}
            </div>
        </>
    );
}

function SettingsCard({ settings }: { settings: Props['settings'] }) {
    const { t } = useTrans();
    const form = useForm({
        inactive_days: settings.inactive_days,
        parent_alerts: settings.parent_alerts,
    });

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('At-risk settings')}</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.submit(updateSettings(), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <StatusNote
                        messages={{ 'at-risk-settings-saved': 'Saved.' }}
                    />
                    <label className="grid gap-1 text-sm">
                        {t('Days without activity before a student is listed')}
                        <Input
                            type="number"
                            min={3}
                            max={60}
                            dir="ltr"
                            className="w-24"
                            value={form.data.inactive_days}
                            onChange={(e) =>
                                form.setData(
                                    'inactive_days',
                                    Number(e.target.value),
                                )
                            }
                        />
                    </label>
                    {form.errors.inactive_days && (
                        <p className="text-sm text-destructive">
                            {form.errors.inactive_days}
                        </p>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.parent_alerts}
                            onCheckedChange={(v) =>
                                form.setData('parent_alerts', v === true)
                            }
                        />
                        {t(
                            'Also tell linked parents in the weekly summary when their child is at risk',
                        )}
                    </label>
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'Every Sunday the owner and each teacher get a notification with the number of students at risk.',
                        )}
                    </p>
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            {t('Save')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}
