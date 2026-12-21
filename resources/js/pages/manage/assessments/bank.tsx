import { Head, Link, router } from '@inertiajs/react';
import { Lock, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { AiQuestions } from '@/components/exams/ai-questions';
import type { AiQuestionsProps } from '@/components/exams/ai-questions';
import { OptionText } from '@/components/exams/option-text';
import { QuestionForm } from '@/components/exams/question-form';
import type { BankQuestion, QuestionType } from '@/components/exams/types';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import { index as assessments } from '@/routes/manage/assessments';
import { destroy as destroyBank } from '@/routes/manage/banks';
import { destroy, store, update } from '@/routes/manage/questions';
import { index as courses } from '@/routes/manage/courses';

type Props = {
    course: { id: string; title: string };
    bank: { id: string; title: string; description: string | null };
    questions: BankQuestion[];
    types: QuestionType[];
    topics: string[];
    ai: AiQuestionsProps;
};

/** A question bank: its questions, and adding or editing one. */
export default function Bank({
    course,
    bank,
    questions,
    types,
    topics,
    ai,
}: Props) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<string | null>(null);

    return (
        <>
            <Head title={`${bank.title} - ${course.title}`} />
            <div className="grid max-w-4xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        <Link
                            href={assessments(course.id)}
                            className="hover:underline"
                        >
                            {course.title}
                        </Link>
                        {' · '}
                        {bank.title}
                    </h1>
                    {questions.length === 0 && (
                        <Button
                            variant="ghost"
                            size="sm"
                            className="ms-auto text-destructive"
                            onClick={() =>
                                confirm(t('Delete this question bank?')) &&
                                router.delete(
                                    destroyBank.url({
                                        course: course.id,
                                        bank: bank.id,
                                    }),
                                )
                            }
                        >
                            <Trash2 className="size-4" />
                            {t('Delete bank')}
                        </Button>
                    )}
                </div>
                <StatusNote
                    messages={{
                        'bank-created':
                            'Question bank created. Add its first question below.',
                        'question-added': 'Question added.',
                        'question-saved': 'Question saved.',
                        'question-deleted': 'Question removed.',
                        'ai-drafts-ready':
                            'Drafts are ready below. Check each one before adding it.',
                        'ai-generate-empty':
                            'AI could not write usable questions from this material. Try more text or other question types.',
                        'ai-generate-failed':
                            'AI did not answer. Try again in a few minutes.',
                        'ai-unavailable-no_credits':
                            "This month's AI credits are used up.",
                        'ai-unavailable-turned_off':
                            'AI features are turned off for your academy.',
                    }}
                />

                {questions.length > 0 && (
                    <ol className="grid gap-3">
                        {questions.map((q, i) => (
                            <li
                                key={q.id}
                                className="grid gap-3 rounded-xl border p-4"
                            >
                                <div className="flex flex-wrap items-start gap-2">
                                    <span className="font-semibold">
                                        {i + 1}.
                                    </span>
                                    <p className="flex-1 whitespace-pre-wrap">
                                        {q.body}
                                    </p>
                                    <Badge variant="secondary">
                                        {t(`question_type.${q.type}`)}
                                    </Badge>
                                    <Badge variant="outline">
                                        {t(':points pts', { points: q.points })}
                                    </Badge>
                                    {q.topic && (
                                        <Badge variant="brand">{q.topic}</Badge>
                                    )}
                                    {q.answered && (
                                        <Lock
                                            className="size-4 text-muted-foreground"
                                            aria-label={t(
                                                'Answered by students',
                                            )}
                                        />
                                    )}
                                </div>
                                {q.options.length > 0 && editing !== q.id && (
                                    <ul className="grid gap-1 text-sm">
                                        {q.options.map((o) => (
                                            <li
                                                key={o.id}
                                                className={
                                                    o.is_correct
                                                        ? 'font-medium text-green-700 dark:text-green-300'
                                                        : 'text-muted-foreground'
                                                }
                                            >
                                                {o.is_correct ? '✓ ' : '• '}
                                                <OptionText
                                                    type={q.type}
                                                    text={o.text}
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {q.type === 'short' && editing !== q.id && (
                                    <p className="text-sm text-muted-foreground">
                                        {t('Accepted answers')}:{' '}
                                        {q.accepted_answers.join('، ')}
                                    </p>
                                )}
                                {editing === q.id ? (
                                    <QuestionForm
                                        url={update.url({
                                            course: course.id,
                                            question: q.id,
                                        })}
                                        method="put"
                                        types={types}
                                        topics={topics}
                                        question={q}
                                        locked={q.answered}
                                        onDone={() => setEditing(null)}
                                    />
                                ) : (
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setEditing(q.id)}
                                        >
                                            <Pencil className="size-4" />
                                            {t('Edit')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="text-destructive"
                                            onClick={() =>
                                                confirm(
                                                    q.answered
                                                        ? t(
                                                              'Remove this question? Past attempts keep it.',
                                                          )
                                                        : t(
                                                              'Delete this question?',
                                                          ),
                                                ) &&
                                                router.delete(
                                                    destroy.url({
                                                        course: course.id,
                                                        question: q.id,
                                                    }),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            {t('Remove')}
                                        </Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ol>
                )}

                <AiQuestions
                    ai={ai}
                    courseId={course.id}
                    bankId={bank.id}
                    topics={topics}
                />

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Add a question')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <QuestionForm
                            url={store.url({
                                course: course.id,
                                bank: bank.id,
                            })}
                            method="post"
                            types={types}
                            topics={topics}
                        />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Bank.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
