import { Head, Link, router } from '@inertiajs/react';
import { Clock, ListChecks, Repeat, Target } from 'lucide-react';
import type { AssessmentType, AttemptSummary } from '@/components/exams/types';
import { attemptTone } from '@/components/exams/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { show as attemptShow } from '@/routes/attempts';
import { index, start } from '@/routes/exams';
import { index as learnIndex } from '@/routes/learn';

type Props = {
    course: { id: string; title: string; slug: string };
    assessment: {
        id: string;
        title: string;
        type: AssessmentType;
        instructions: string | null;
        time_limit_minutes: number | null;
        attempts_allowed: number | null;
        pass_percent: number | null;
        opens_at: string | null;
        closes_at: string | null;
        released: boolean;
        questions_count: number;
        total_points: number;
    };
    attempts: AttemptSummary[];
    openAttemptId: string | null;
    cannotStart: string | null;
};

/** An exam's front page: rules, past attempts, and the start button. */
export default function ExamShow({
    course,
    assessment: a,
    attempts,
    openAttemptId,
    cannotStart,
}: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={a.title} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div>
                    <p className="text-sm text-muted-foreground">
                        <Link
                            href={index(course.slug)}
                            className="hover:underline"
                        >
                            {course.title}
                        </Link>
                    </p>
                    <h1 className="flex flex-wrap items-center gap-2 text-2xl font-semibold">
                        {a.title}
                        <Badge variant="secondary">
                            {t(`assessment_type.${a.type}`)}
                        </Badge>
                    </h1>
                </div>

                <ul className="grid gap-2 rounded-xl border p-4 text-sm sm:grid-cols-2">
                    <li className="flex items-center gap-2">
                        <ListChecks className="size-4" />
                        {t(':count questions, :points points in total', {
                            count: a.questions_count,
                            points: a.total_points,
                        })}
                    </li>
                    <li className="flex items-center gap-2">
                        <Clock className="size-4" />
                        {a.time_limit_minutes
                            ? t(':m minutes', { m: a.time_limit_minutes })
                            : t('No time limit')}
                    </li>
                    <li className="flex items-center gap-2">
                        <Repeat className="size-4" />
                        {a.attempts_allowed === null
                            ? t('Unlimited attempts')
                            : t(':allowed attempts allowed', {
                                  allowed: a.attempts_allowed,
                              })}
                    </li>
                    {a.pass_percent !== null && (
                        <li className="flex items-center gap-2">
                            <Target className="size-4" />
                            {t('Pass mark: :p%', { p: a.pass_percent })}
                        </li>
                    )}
                    {a.opens_at && (
                        <li>
                            {t('Opens :date', {
                                date: formatDateTime(a.opens_at, locale),
                            })}
                        </li>
                    )}
                    {a.closes_at && (
                        <li>
                            {t('Closes :date', {
                                date: formatDateTime(a.closes_at, locale),
                            })}
                        </li>
                    )}
                </ul>

                {a.instructions && (
                    <div className="rounded-xl bg-muted/40 p-4 text-sm whitespace-pre-wrap">
                        {a.instructions}
                    </div>
                )}

                <div>
                    {openAttemptId ? (
                        <Button asChild size="lg">
                            <Link href={attemptShow(openAttemptId)}>
                                {t('Continue the exam')}
                            </Link>
                        </Button>
                    ) : cannotStart === null ? (
                        <Button
                            size="lg"
                            onClick={() =>
                                (!a.time_limit_minutes ||
                                    confirm(
                                        t(
                                            'The timer starts now and does not stop. Start?',
                                        ),
                                    )) &&
                                router.post(
                                    start.url({
                                        course: course.slug,
                                        assessment: a.id,
                                    }),
                                )
                            }
                        >
                            {attempts.length
                                ? t('Start a new attempt')
                                : t('Start the exam')}
                        </Button>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {t(`exam.cannot_start.${cannotStart}`)}
                        </p>
                    )}
                </div>

                {attempts.length > 0 && (
                    <section className="grid gap-2">
                        <h2 className="font-semibold">{t('Your attempts')}</h2>
                        <ul className="divide-y rounded-xl border">
                            {attempts.map((x) => (
                                <li
                                    key={x.id}
                                    className="flex flex-wrap items-center gap-2 p-3 text-sm"
                                >
                                    <span className="font-medium">
                                        {t('Attempt :n', { n: x.number })}
                                    </span>
                                    <span
                                        className={`rounded-md px-2 py-0.5 text-xs ${attemptTone[x.status]}`}
                                    >
                                        {t(`attempt_status.${x.status}`)}
                                    </span>
                                    {x.submitted_at && (
                                        <span className="text-muted-foreground">
                                            {formatDateTime(
                                                x.submitted_at,
                                                locale,
                                            )}
                                        </span>
                                    )}
                                    <span className="ms-auto tabular-nums">
                                        {x.score !== null
                                            ? `${x.score} / ${x.max_score} (${x.percent}%)`
                                            : x.status === 'in_progress'
                                              ? ''
                                              : t('Score not available yet')}
                                    </span>
                                    {x.passed !== null && (
                                        <Badge
                                            variant={
                                                x.passed
                                                    ? 'default'
                                                    : 'destructive'
                                            }
                                        >
                                            {x.passed
                                                ? t('Passed')
                                                : t('Not passed')}
                                        </Badge>
                                    )}
                                    {x.status !== 'in_progress' && (
                                        <Link
                                            href={attemptShow(x.id)}
                                            className="text-primary hover:underline"
                                        >
                                            {t('View')}
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

ExamShow.layout = {
    breadcrumbs: [{ title: 'My courses', href: learnIndex() }],
};
