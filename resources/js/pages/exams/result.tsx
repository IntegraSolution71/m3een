import { Head, Link, usePage } from '@inertiajs/react';
import { Hourglass } from 'lucide-react';
import { AnswerReview } from '@/components/exams/answer-review';
import type { AttemptQuestion, AttemptSummary } from '@/components/exams/types';
import { Badge } from '@/components/ui/badge';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/exams';
import { index as learnIndex } from '@/routes/learn';

type Props = {
    course: { id: string; title: string; slug: string };
    assessment: {
        id: string;
        title: string;
        type: string;
        pass_percent: number | null;
        released: boolean;
    };
    attempt: AttemptSummary;
    visible: boolean;
    own: boolean;
    questions: AttemptQuestion[];
};

/** A handed-in attempt: the score and answers once results are out. */
export default function ExamResult({
    course,
    assessment,
    attempt,
    visible,
    own,
    questions,
}: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;

    return (
        <>
            <Head title={`${t('Result')} - ${assessment.title}`} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div>
                    <p className="text-sm text-muted-foreground">
                        {course.title}
                    </p>
                    <h1 className="text-2xl font-semibold">
                        {own ? (
                            <Link
                                href={show({
                                    course: course.slug,
                                    assessment: assessment.id,
                                })}
                                className="hover:underline"
                            >
                                {assessment.title}
                            </Link>
                        ) : (
                            assessment.title
                        )}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('Attempt :n', { n: attempt.number })}
                        {attempt.submitted_at &&
                            ` · ${formatDateTime(attempt.submitted_at, locale)}`}
                        {attempt.auto_submitted &&
                            ` · ${t('handed in when the time ran out')}`}
                    </p>
                </div>

                {flash.status === 'attempt-submitted' && (
                    <p
                        role="status"
                        className="text-sm text-green-700 dark:text-green-300"
                    >
                        {t('Your answers were handed in.')}
                    </p>
                )}

                {visible && attempt.score !== null ? (
                    <div className="flex flex-wrap items-center gap-4 rounded-xl border p-6">
                        <div className="text-4xl font-bold tabular-nums">
                            {attempt.percent}%
                        </div>
                        <div className="grid text-sm">
                            <span className="tabular-nums">
                                {t(':score of :max points', {
                                    score: attempt.score,
                                    max: attempt.max_score,
                                })}
                            </span>
                            {assessment.pass_percent !== null && (
                                <span className="text-muted-foreground">
                                    {t('Pass mark: :p%', {
                                        p: assessment.pass_percent,
                                    })}
                                </span>
                            )}
                        </div>
                        {attempt.passed !== null && (
                            <Badge
                                className="ms-auto text-base"
                                variant={
                                    attempt.passed ? 'default' : 'destructive'
                                }
                            >
                                {attempt.passed ? t('Passed') : t('Not passed')}
                            </Badge>
                        )}
                    </div>
                ) : (
                    <div className="flex items-center gap-3 rounded-xl border p-6 text-sm">
                        <Hourglass className="size-5" />
                        {attempt.status === 'submitted'
                            ? t(
                                  'Your teacher is grading some of your answers. The score will appear here.',
                              )
                            : t('Your teacher will release the results soon.')}
                    </div>
                )}

                {visible && questions.length > 0 && (
                    <ol className="grid gap-3">
                        {questions.map((q, i) => (
                            <AnswerReview
                                key={q.answer_id}
                                question={q}
                                index={i}
                            />
                        ))}
                    </ol>
                )}
            </div>
        </>
    );
}

ExamResult.layout = {
    breadcrumbs: [{ title: 'My courses', href: learnIndex() }],
};
