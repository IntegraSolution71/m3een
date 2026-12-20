import { Head, Link, router } from '@inertiajs/react';
import { StatusNote } from '@/components/people/status-note';
import type { AttemptSummary } from '@/components/exams/types';
import { attemptTone } from '@/components/exams/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import {
    analysis,
    csv,
    edit,
    index,
    release,
} from '@/routes/manage/assessments';
import { extra, show } from '@/routes/manage/assessments/attempts';
import { index as courses } from '@/routes/manage/courses';

type Row = AttemptSummary & { name: string | null; email: string | null };

type Props = {
    course: { id: string; title: string };
    assessment: {
        id: string;
        title: string;
        type: string;
        status: string;
        pass_percent: number | null;
        results_release: 'immediate' | 'manual';
        results_published_at: string | null;
    };
    canGrade: boolean;
    attempts: Row[];
};

/** Every attempt at an exam, with scores and what still needs grading. */
export default function Attempts({
    course,
    assessment,
    canGrade,
    attempts,
}: Props) {
    const { t, locale } = useTrans();
    const waiting = attempts.filter((a) => a.status === 'submitted').length;

    return (
        <>
            <Head title={`${t('Attempts')} - ${assessment.title}`} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        <Link
                            href={index(course.id)}
                            className="hover:underline"
                        >
                            {course.title}
                        </Link>
                        {' · '}
                        <Link
                            href={edit({
                                course: course.id,
                                assessment: assessment.id,
                            })}
                            className="hover:underline"
                        >
                            {assessment.title}
                        </Link>
                    </h1>
                    <div className="ms-auto flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link
                                href={analysis({
                                    course: course.id,
                                    assessment: assessment.id,
                                })}
                            >
                                {t('Question analysis')}
                            </Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={csv.url({
                                    course: course.id,
                                    assessment: assessment.id,
                                })}
                            >
                                {t('Download CSV')}
                            </a>
                        </Button>
                    </div>
                    {canGrade && assessment.results_release === 'manual' && (
                        <Button
                            className=""
                            size="sm"
                            variant={
                                assessment.results_published_at
                                    ? 'outline'
                                    : 'default'
                            }
                            onClick={() =>
                                router.post(
                                    release.url({
                                        course: course.id,
                                        assessment: assessment.id,
                                    }),
                                    assessment.results_published_at
                                        ? { withdraw: true }
                                        : {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {assessment.results_published_at
                                ? t('Hide results')
                                : t('Release results')}
                        </Button>
                    )}
                </div>
                <StatusNote
                    messages={{
                        'results-released':
                            'Results released to students and parents.',
                        'results-withdrawn': 'Results hidden again.',
                        'extra-attempt':
                            'The student can now make one more attempt.',
                    }}
                />
                {waiting > 0 && (
                    <p className="text-sm">
                        {t(':count attempts are waiting for a grader.', {
                            count: waiting,
                        })}
                    </p>
                )}

                {attempts.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t('Nobody has taken this exam yet.')}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-start">
                                <tr>
                                    <th className="p-2 text-start">
                                        {t('Student')}
                                    </th>
                                    <th className="p-2 text-start">
                                        {t('Attempt')}
                                    </th>
                                    <th className="p-2 text-start">
                                        {t('Status')}
                                    </th>
                                    <th className="p-2 text-start">
                                        {t('Handed in')}
                                    </th>
                                    <th className="p-2 text-start">
                                        {t('Score')}
                                    </th>
                                    <th className="p-2" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {attempts.map((a) => (
                                    <tr key={a.id}>
                                        <td className="p-2">
                                            <div className="font-medium">
                                                {a.name}
                                            </div>
                                            <div
                                                className="text-xs text-muted-foreground"
                                                dir="ltr"
                                            >
                                                {a.email}
                                            </div>
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {a.number}
                                        </td>
                                        <td className="p-2">
                                            <span
                                                className={`rounded-md px-2 py-0.5 text-xs ${attemptTone[a.status]}`}
                                            >
                                                {t(
                                                    `attempt_status.${a.status}`,
                                                )}
                                            </span>
                                            {a.auto_submitted && (
                                                <span className="ms-1 text-xs text-muted-foreground">
                                                    {t('(time ran out)')}
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-2 text-muted-foreground">
                                            {a.submitted_at
                                                ? formatDateTime(
                                                      a.submitted_at,
                                                      locale,
                                                  )
                                                : '—'}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {a.score !== null
                                                ? `${a.score} / ${a.max_score} (${a.percent}%)`
                                                : '—'}
                                            {a.passed !== null && (
                                                <Badge
                                                    className="ms-2"
                                                    variant={
                                                        a.passed
                                                            ? 'default'
                                                            : 'destructive'
                                                    }
                                                >
                                                    {a.passed
                                                        ? t('Passed')
                                                        : t('Not passed')}
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="flex flex-wrap justify-end gap-2 p-2">
                                            {canGrade &&
                                                a.status !== 'in_progress' && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        data-test="extra-attempt"
                                                        onClick={() => {
                                                            const reason =
                                                                prompt(
                                                                    t(
                                                                        'Give :name one more attempt? Reason (optional):',
                                                                        {
                                                                            name:
                                                                                a.name ??
                                                                                '',
                                                                        },
                                                                    ),
                                                                );
                                                            if (
                                                                reason !== null
                                                            ) {
                                                                router.post(
                                                                    extra.url({
                                                                        course: course.id,
                                                                        assessment:
                                                                            assessment.id,
                                                                        attempt:
                                                                            a.id,
                                                                    }),
                                                                    { reason },
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                );
                                                            }
                                                        }}
                                                    >
                                                        {t('Extra attempt')}
                                                    </Button>
                                                )}
                                            {a.status !== 'in_progress' && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant={
                                                        a.status ===
                                                            'submitted' &&
                                                        canGrade
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                >
                                                    <Link
                                                        href={show({
                                                            course: course.id,
                                                            assessment:
                                                                assessment.id,
                                                            attempt: a.id,
                                                        })}
                                                    >
                                                        {a.status ===
                                                            'submitted' &&
                                                        canGrade
                                                            ? t('Grade')
                                                            : t('View')}
                                                    </Link>
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

Attempts.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
