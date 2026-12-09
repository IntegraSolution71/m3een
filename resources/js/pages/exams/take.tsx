import { Head, router, usePage } from '@inertiajs/react';
import { Clock, Upload } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { OptionText } from '@/components/exams/option-text';
import type { AttemptQuestion, AttemptSummary } from '@/components/exams/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatBytes } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { save } from '@/routes/attempts';
import { store as uploadFile } from '@/routes/attempts/files';
import { index as learnIndex } from '@/routes/learn';

type Props = {
    course: { id: string; title: string; slug: string };
    assessment: {
        id: string;
        title: string;
        type: string;
        instructions: string | null;
    };
    attempt: AttemptSummary;
    questions: AttemptQuestion[];
    serverNow: string;
    graceSeconds: number;
};

type Answers = Record<string, { option_ids?: string[]; text?: string | null }>;

const AUTOSAVE_MS = 20_000;

/**
 * Taking an exam. Answers save on their own every few seconds and when
 * the student hands in; when the timer runs out the page hands in what
 * it has. The server checks the time too, so a closed tab changes nothing.
 */
export default function TakeExam({
    course,
    assessment,
    attempt,
    questions,
    serverNow,
}: Props) {
    const { t } = useTrans();
    const { errors } = usePage().props;
    const [answers, setAnswers] = useState<Answers>(() =>
        Object.fromEntries(
            questions.map((q) => [
                q.id,
                q.options.length
                    ? { option_ids: q.answer.option_ids }
                    : { text: q.answer.text ?? '' },
            ]),
        ),
    );
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [savedAt, setSavedAt] = useState<Date | null>(null);
    const answersRef = useRef(answers);
    answersRef.current = answers;
    const handedIn = useRef(false);

    // Clock: the server's time when the page was made, plus time passed here.
    const offset = useMemo(
        () => new Date(serverNow).getTime() - Date.now(),
        [serverNow],
    );
    const deadline = attempt.deadline_at
        ? new Date(attempt.deadline_at).getTime()
        : null;
    const [left, setLeft] = useState<number | null>(
        deadline ? deadline - (Date.now() + offset) : null,
    );

    const send = useCallback(
        (submit: boolean) => {
            if (handedIn.current) {
                return;
            }

            if (submit) {
                handedIn.current = true;
            }

            router.put(
                save.url(attempt.id),
                { answers: answersRef.current, submit },
                {
                    preserveScroll: true,
                    preserveState: true,
                    onStart: () => setSaving(true),
                    onFinish: () => setSaving(false),
                    onSuccess: () => {
                        setDirty(false);
                        setSavedAt(new Date());
                    },
                },
            );
        },
        [attempt.id],
    );

    useEffect(() => {
        if (!dirty) {
            return;
        }

        const id = window.setTimeout(() => send(false), AUTOSAVE_MS);

        return () => window.clearTimeout(id);
    }, [dirty, answers, send]);

    useEffect(() => {
        if (deadline === null) {
            return;
        }

        const id = window.setInterval(() => {
            const remaining = deadline - (Date.now() + offset);
            setLeft(remaining);

            if (remaining <= 0) {
                window.clearInterval(id);
                send(true);
            }
        }, 1000);

        return () => window.clearInterval(id);
    }, [deadline, offset, send]);

    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (dirty && !handedIn.current) {
                e.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const set = (id: string, value: Answers[string]) => {
        setAnswers((a) => ({ ...a, [id]: value }));
        setDirty(true);
    };

    const unanswered = questions.filter((q) => {
        if (q.type === 'file') {
            return !q.answer.file;
        }

        const a = answers[q.id];

        return q.options.length ? !a?.option_ids?.length : !a?.text?.trim();
    }).length;

    const clock = (ms: number) => {
        const s = Math.max(0, Math.floor(ms / 1000));
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const pad = (n: number) => String(n).padStart(2, '0');

        return h ? `${h}:${pad(m)}:${pad(s % 60)}` : `${pad(m)}:${pad(s % 60)}`;
    };

    return (
        <>
            <Head title={assessment.title} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="sticky top-0 z-10 flex flex-wrap items-center gap-3 border-b bg-background py-3">
                    <div className="grid">
                        <span className="text-sm text-muted-foreground">
                            {course.title}
                        </span>
                        <h1 className="text-lg font-semibold">
                            {assessment.title}
                        </h1>
                    </div>
                    <div className="ms-auto flex items-center gap-3">
                        <span
                            className="text-xs text-muted-foreground"
                            aria-live="polite"
                        >
                            {saving
                                ? t('Saving…')
                                : dirty
                                  ? t('Not saved yet')
                                  : savedAt
                                    ? t('Saved')
                                    : ''}
                        </span>
                        {left !== null && (
                            <Badge
                                variant={
                                    left < 60_000 ? 'destructive' : 'secondary'
                                }
                                className="gap-1 text-base tabular-nums"
                                role="timer"
                                aria-label={t('Time left')}
                            >
                                <Clock className="size-4" />
                                <span dir="ltr">{clock(left)}</span>
                            </Badge>
                        )}
                    </div>
                </div>

                {assessment.instructions && (
                    <div className="rounded-xl bg-muted/40 p-4 text-sm whitespace-pre-wrap">
                        {assessment.instructions}
                    </div>
                )}
                <InputError message={errors.attempt ?? errors.answers} />

                <ol className="grid gap-4">
                    {questions.map((q, i) => (
                        <li
                            key={q.id}
                            className="grid gap-3 rounded-xl border p-4"
                        >
                            <div className="flex items-start gap-2">
                                <span className="font-semibold">{i + 1}.</span>
                                <p className="flex-1 whitespace-pre-wrap">
                                    {q.body}
                                </p>
                                <Badge variant="outline">
                                    {t(':points pts', { points: q.points })}
                                </Badge>
                            </div>

                            {q.options.length > 0 && (
                                <fieldset className="grid gap-2">
                                    <legend className="sr-only">
                                        {q.body}
                                    </legend>
                                    {q.type === 'multiple' && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('Choose every right answer.')}
                                        </p>
                                    )}
                                    {q.options.map((o) => {
                                        const picked =
                                            answers[q.id]?.option_ids?.includes(
                                                o.id,
                                            ) ?? false;

                                        return (
                                            <label
                                                key={o.id}
                                                className={`flex cursor-pointer items-center gap-3 rounded-md border px-3 py-2 text-sm ${picked ? 'border-primary bg-primary/5' : ''}`}
                                            >
                                                <input
                                                    type={
                                                        q.type === 'multiple'
                                                            ? 'checkbox'
                                                            : 'radio'
                                                    }
                                                    name={`q-${q.id}`}
                                                    className="size-4"
                                                    checked={picked}
                                                    onChange={(e) => {
                                                        const current =
                                                            answers[q.id]
                                                                ?.option_ids ??
                                                            [];
                                                        set(q.id, {
                                                            option_ids:
                                                                q.type ===
                                                                'multiple'
                                                                    ? e.target
                                                                          .checked
                                                                        ? [
                                                                              ...current,
                                                                              o.id,
                                                                          ]
                                                                        : current.filter(
                                                                              (
                                                                                  x,
                                                                              ) =>
                                                                                  x !==
                                                                                  o.id,
                                                                          )
                                                                    : [o.id],
                                                        });
                                                    }}
                                                />
                                                <OptionText
                                                    type={q.type}
                                                    text={o.text}
                                                />
                                            </label>
                                        );
                                    })}
                                </fieldset>
                            )}

                            {q.type === 'short' && (
                                <Input
                                    aria-label={t('Your answer')}
                                    placeholder={t('Your answer')}
                                    maxLength={300}
                                    value={answers[q.id]?.text ?? ''}
                                    onChange={(e) =>
                                        set(q.id, { text: e.target.value })
                                    }
                                />
                            )}

                            {q.type === 'essay' && (
                                <textarea
                                    aria-label={t('Your answer')}
                                    className={`${textareaClass} min-h-40`}
                                    maxLength={20000}
                                    value={answers[q.id]?.text ?? ''}
                                    onChange={(e) =>
                                        set(q.id, { text: e.target.value })
                                    }
                                />
                            )}

                            {q.type === 'file' && (
                                <div className="grid gap-2">
                                    {q.answer.file && (
                                        <p className="text-sm">
                                            {t('Handed in')}:{' '}
                                            {q.answer.file.name} (
                                            {formatBytes(
                                                q.answer.file.size_bytes,
                                            )}
                                            )
                                        </p>
                                    )}
                                    <label className="flex w-fit cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm hover:bg-muted/50">
                                        <Upload className="size-4" />
                                        {q.answer.file
                                            ? t('Replace the file')
                                            : t('Upload a file')}
                                        <input
                                            type="file"
                                            className="sr-only"
                                            onChange={(e) => {
                                                const file =
                                                    e.target.files?.[0];

                                                if (file) {
                                                    router.post(
                                                        uploadFile.url({
                                                            attempt: attempt.id,
                                                            question: q.id,
                                                        }),
                                                        { file },
                                                        {
                                                            forceFormData: true,
                                                            preserveScroll: true,
                                                            preserveState: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        />
                                    </label>
                                    <InputError message={errors.file} />
                                </div>
                            )}
                        </li>
                    ))}
                </ol>

                <div className="flex flex-wrap items-center gap-3 border-t pt-4">
                    {unanswered > 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t(':count questions have no answer yet.', {
                                count: unanswered,
                            })}
                        </p>
                    )}
                    <Button
                        variant="outline"
                        className="ms-auto"
                        disabled={saving || !dirty}
                        onClick={() => send(false)}
                    >
                        {t('Save')}
                    </Button>
                    <Button
                        disabled={saving}
                        onClick={() =>
                            confirm(
                                unanswered > 0
                                    ? t(
                                          'Hand in with :count questions unanswered? You cannot change answers afterwards.',
                                          { count: unanswered },
                                      )
                                    : t(
                                          'Hand in your answers? You cannot change them afterwards.',
                                      ),
                            ) && send(true)
                        }
                    >
                        {t('Hand in')}
                    </Button>
                </div>
            </div>
        </>
    );
}

TakeExam.layout = {
    breadcrumbs: [{ title: 'My courses', href: learnIndex() }],
};
