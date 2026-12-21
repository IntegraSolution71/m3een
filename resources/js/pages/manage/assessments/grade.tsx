import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { AiFeedbackButton } from '@/components/exams/ai-feedback-button';
import { AnswerReview } from '@/components/exams/answer-review';
import type { AttemptQuestion, AttemptSummary } from '@/components/exams/types';
import { attemptTone } from '@/components/exams/types';
import { StatusNote } from '@/components/people/status-note';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { attempts as attemptsRoute } from '@/routes/manage/assessments';
import { aiFeedback as aiFeedbackRoute } from '@/routes/manage/assessments/answers';
import { grade } from '@/routes/manage/assessments/attempts';
import { index as courses } from '@/routes/manage/courses';

type Props = {
    course: { id: string; title: string };
    assessment: { id: string; title: string; pass_percent: number | null };
    canGrade: boolean;
    attempt: AttemptSummary & { name: string | null };
    questions: AttemptQuestion[];
    aiFeedback: boolean;
};

type Mark = { score: string; feedback: string };

/**
 * One attempt with the answer key. Graders score essay and file answers,
 * and may override any automatic score.
 */
export default function Grade({
    course,
    assessment,
    canGrade,
    attempt,
    questions,
    aiFeedback,
}: Props) {
    const { t, locale } = useTrans();
    const [marks, setMarks] = useState<Record<string, Mark>>(() =>
        Object.fromEntries(
            questions.map((q) => [
                q.answer_id,
                {
                    score:
                        q.manual_score !== null && q.manual_score !== undefined
                            ? String(q.manual_score)
                            : '',
                    feedback: q.feedback ?? '',
                },
            ]),
        ),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const set = (id: string, patch: Partial<Mark>) =>
        setMarks((m) => ({ ...m, [id]: { ...m[id], ...patch } }));

    return (
        <>
            <Head title={`${attempt.name ?? ''} - ${assessment.title}`} />
            <div className="grid max-w-4xl gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold">
                        <Link
                            href={attemptsRoute({
                                course: course.id,
                                assessment: assessment.id,
                            })}
                            className="hover:underline"
                        >
                            {assessment.title}
                        </Link>
                        {' · '}
                        {attempt.name}
                    </h1>
                    <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <span
                            className={`rounded-md px-2 py-0.5 text-xs ${attemptTone[attempt.status]}`}
                        >
                            {t(`attempt_status.${attempt.status}`)}
                        </span>
                        {t('Attempt :n', { n: attempt.number })}
                        {attempt.submitted_at &&
                            ` · ${formatDateTime(attempt.submitted_at, locale)}`}
                        {attempt.score !== null &&
                            ` · ${attempt.score} / ${attempt.max_score} (${attempt.percent}%)`}
                    </p>
                </div>
                <StatusNote messages={{ 'attempt-graded': 'Grades saved.' }} />

                <ol className="grid gap-3">
                    {questions.map((q, i) => (
                        <AnswerReview key={q.answer_id} question={q} index={i}>
                            {canGrade && attempt.status !== 'in_progress' && (
                                <div className="grid gap-2 rounded-lg bg-muted/40 p-3 sm:grid-cols-[10rem_1fr]">
                                    <div className="grid gap-1">
                                        <label
                                            className="text-xs font-medium"
                                            htmlFor={`score-${q.answer_id}`}
                                        >
                                            {q.type === 'essay' ||
                                            q.type === 'file'
                                                ? t('Score (out of :max)', {
                                                      max: q.points,
                                                  })
                                                : t(
                                                      'Override score (automatic: :auto)',
                                                      {
                                                          auto:
                                                              q.auto_score ??
                                                              '—',
                                                      },
                                                  )}
                                        </label>
                                        <Input
                                            id={`score-${q.answer_id}`}
                                            type="number"
                                            min={0}
                                            max={q.points}
                                            step={0.25}
                                            value={
                                                marks[q.answer_id]?.score ?? ''
                                            }
                                            onChange={(e) =>
                                                set(q.answer_id, {
                                                    score: e.target.value,
                                                })
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `marks.${q.answer_id}.score`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <label
                                            className="text-xs font-medium"
                                            htmlFor={`feedback-${q.answer_id}`}
                                        >
                                            {t('Feedback (optional)')}
                                        </label>
                                        <textarea
                                            id={`feedback-${q.answer_id}`}
                                            className={`${textareaClass} min-h-16`}
                                            maxLength={5000}
                                            value={
                                                marks[q.answer_id]?.feedback ??
                                                ''
                                            }
                                            onChange={(e) =>
                                                set(q.answer_id, {
                                                    feedback: e.target.value,
                                                })
                                            }
                                        />
                                        {aiFeedback &&
                                            q.type === 'essay' &&
                                            (q.answer.text ?? '').trim() !==
                                                '' && (
                                                <AiFeedbackButton
                                                    url={aiFeedbackRoute.url({
                                                        course: course.id,
                                                        assessment:
                                                            assessment.id,
                                                        attempt: attempt.id,
                                                        answer: q.answer_id,
                                                    })}
                                                    onSuggest={(s) =>
                                                        set(q.answer_id, {
                                                            score: String(
                                                                s.score,
                                                            ),
                                                            feedback:
                                                                s.feedback,
                                                        })
                                                    }
                                                />
                                            )}
                                    </div>
                                </div>
                            )}
                        </AnswerReview>
                    ))}
                </ol>

                {canGrade && attempt.status !== 'in_progress' && (
                    <div className="sticky bottom-0 flex items-center gap-3 border-t bg-background py-3">
                        <InputError message={errors.marks} />
                        <Button
                            className="ms-auto"
                            disabled={saving}
                            onClick={() =>
                                router.put(
                                    grade.url({
                                        course: course.id,
                                        assessment: assessment.id,
                                        attempt: attempt.id,
                                    }),
                                    {
                                        marks: Object.fromEntries(
                                            Object.entries(marks).map(
                                                ([id, m]) => [
                                                    id,
                                                    {
                                                        score:
                                                            m.score === ''
                                                                ? null
                                                                : Number(
                                                                      m.score,
                                                                  ),
                                                        feedback:
                                                            m.feedback || null,
                                                    },
                                                ],
                                            ),
                                        ),
                                    },
                                    {
                                        preserveScroll: true,
                                        onStart: () => setSaving(true),
                                        onFinish: () => setSaving(false),
                                        onError: setErrors,
                                        onSuccess: () => setErrors({}),
                                    },
                                )
                            }
                        >
                            {t('Save grades')}
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

Grade.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
