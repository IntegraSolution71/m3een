import { Form, router } from '@inertiajs/react';
import { EyeOff, MessageCircleQuestion, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { store as ask, destroy } from '@/routes/lesson-questions';
import { store as reply } from '@/routes/lesson-questions/answers';
import { visibility } from '@/routes/manage/lesson-questions';

export type LessonQuestionData = {
    id: string;
    body: string;
    name: string;
    mine: boolean;
    answered: boolean;
    hidden: boolean;
    created_at: string;
    answers: {
        id: string;
        body: string;
        name: string;
        by_staff: boolean;
        created_at: string;
    }[];
};

/** Questions under a lesson: ask, read answers, reply. */
export function LessonQuestions({
    courseSlug,
    lessonId,
    questions,
    isStaff,
}: {
    courseSlug: string;
    lessonId: string;
    questions: LessonQuestionData[];
    isStaff: boolean;
}) {
    const { t, locale } = useTrans();
    const [replyTo, setReplyTo] = useState<string | null>(null);

    return (
        <section
            className="grid gap-4 border-t pt-6"
            data-test="lesson-questions"
        >
            <h2 className="flex items-center gap-2 text-lg font-semibold">
                <MessageCircleQuestion className="size-5" />
                {t('Questions about this lesson')}
            </h2>
            {!isStaff && (
                <Form
                    action={ask.url({ course: courseSlug, lesson: lessonId })}
                    method="post"
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="grid gap-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <textarea
                                name="body"
                                required
                                minLength={3}
                                maxLength={3000}
                                aria-label={t('Your question')}
                                placeholder={t(
                                    'Ask your teacher about this lesson…',
                                )}
                                className={textareaClass}
                            />
                            <InputError message={errors.body} />
                            <div>
                                <Button
                                    disabled={processing}
                                    data-test="ask-question"
                                >
                                    {t('Ask')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            )}
            {questions.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('No questions yet.')}
                </p>
            ) : (
                <ul className="grid gap-3">
                    {questions.map((q) => (
                        <li
                            key={q.id}
                            id={`q-${q.id}`}
                            className="grid scroll-mt-20 gap-3 rounded-xl border p-4"
                        >
                            <div className="grid gap-1">
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    <span className="font-semibold">
                                        {q.name}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {formatDateTime(q.created_at, locale)}
                                    </span>
                                    {q.answered ? (
                                        <Badge>{t('Answered')}</Badge>
                                    ) : (
                                        <Badge variant="outline">
                                            {t('Waiting for an answer')}
                                        </Badge>
                                    )}
                                    {q.hidden && (
                                        <Badge variant="outline">
                                            {t('Hidden')}
                                        </Badge>
                                    )}
                                </div>
                                <p className="text-sm whitespace-pre-line">
                                    {q.body}
                                </p>
                            </div>
                            {q.answers.length > 0 && (
                                <ul className="grid gap-2 border-s-2 ps-3">
                                    {q.answers.map((a) => (
                                        <li key={a.id} className="grid gap-1">
                                            <div className="flex flex-wrap items-center gap-2 text-sm">
                                                <span className="font-semibold">
                                                    {a.name}
                                                </span>
                                                {a.by_staff && (
                                                    <Badge variant="secondary">
                                                        {t('Teacher')}
                                                    </Badge>
                                                )}
                                                <span className="text-xs text-muted-foreground">
                                                    {formatDateTime(
                                                        a.created_at,
                                                        locale,
                                                    )}
                                                </span>
                                            </div>
                                            <p className="text-sm whitespace-pre-line">
                                                {a.body}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {(isStaff || q.mine) && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            setReplyTo(
                                                replyTo === q.id ? null : q.id,
                                            )
                                        }
                                    >
                                        {isStaff ? t('Answer') : t('Reply')}
                                    </Button>
                                )}
                                {q.mine && !q.answered && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="text-destructive"
                                        onClick={() =>
                                            confirm(
                                                t('Delete your question?'),
                                            ) &&
                                            router.delete(destroy.url(q.id), {
                                                preserveScroll: true,
                                            })
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                        {t('Delete')}
                                    </Button>
                                )}
                                {isStaff && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            router.put(
                                                visibility.url(q.id),
                                                { hidden: !q.hidden },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <EyeOff className="size-4" />
                                        {q.hidden ? t('Show') : t('Hide')}
                                    </Button>
                                )}
                            </div>
                            {replyTo === q.id && (
                                <Form
                                    action={reply.url(q.id)}
                                    method="post"
                                    options={{ preserveScroll: true }}
                                    onSuccess={() => setReplyTo(null)}
                                    className="grid gap-2"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <textarea
                                                name="body"
                                                required
                                                maxLength={5000}
                                                aria-label={t('Your reply')}
                                                className={textareaClass}
                                            />
                                            <InputError message={errors.body} />
                                            <div>
                                                <Button
                                                    size="sm"
                                                    disabled={processing}
                                                    data-test="post-answer"
                                                >
                                                    {t('Send')}
                                                </Button>
                                            </div>
                                        </>
                                    )}
                                </Form>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
