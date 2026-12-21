import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import type { BankQuestion, QuestionType } from './types';

type Draft = {
    type: QuestionType;
    body: string;
    explanation: string;
    topic: string;
    points: string;
    options: { text: string; is_correct: boolean }[];
    correct: 'true' | 'false' | '';
    accepted_answers: string[];
};

const blank = (type: QuestionType = 'single'): Draft => ({
    type,
    body: '',
    explanation: '',
    topic: '',
    points: '1',
    options: [
        { text: '', is_correct: false },
        { text: '', is_correct: false },
    ],
    correct: '',
    accepted_answers: [''],
});

const fromQuestion = (q: BankQuestion): Draft => ({
    type: q.type,
    body: q.body,
    explanation: q.explanation ?? '',
    topic: q.topic ?? '',
    points: String(q.points),
    options:
        q.type === 'single' || q.type === 'multiple'
            ? q.options.map((o) => ({ text: o.text, is_correct: o.is_correct }))
            : blank().options,
    correct:
        q.type === 'true_false'
            ? q.options.find((o) => o.is_correct)?.text === 'false'
                ? 'false'
                : 'true'
            : '',
    accepted_answers: q.accepted_answers.length ? q.accepted_answers : [''],
});

/**
 * Creates or edits a bank question. An answered question (locked) can
 * only change its wording and explanation.
 */
export function QuestionForm({
    url,
    method,
    types,
    topics = [],
    question,
    locked = false,
    onDone,
}: {
    url: string;
    method: 'post' | 'put';
    types: QuestionType[];
    topics?: string[];
    question?: BankQuestion;
    locked?: boolean;
    onDone?: () => void;
}) {
    const { t } = useTrans();
    const [draft, setDraft] = useState<Draft>(
        question ? fromQuestion(question) : blank(),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const set = (patch: Partial<Draft>) =>
        setDraft((d) => ({ ...d, ...patch }));
    const id = question?.id ?? 'new';
    const choice = draft.type === 'single' || draft.type === 'multiple';

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        router.visit(url, {
            method,
            data: {
                ...draft,
                options: choice ? draft.options : [],
                correct: draft.type === 'true_false' ? draft.correct : null,
                accepted_answers:
                    draft.type === 'short' ? draft.accepted_answers : [],
            },
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onError: (e) => setErrors(e),
            onSuccess: () => {
                setErrors({});

                if (!question) {
                    setDraft(blank(draft.type));
                }

                onDone?.();
            },
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-4">
            {locked && (
                <p className="rounded-md bg-amber-50 p-3 text-sm dark:bg-amber-950/40">
                    {t(
                        'Students have answered this question, so only its wording and explanation can change.',
                    )}
                </p>
            )}
            <div className="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <Field id={`${id}-type`} label={t('Type')} error={errors.type}>
                    <select
                        id={`${id}-type`}
                        className={selectClass}
                        value={draft.type}
                        disabled={locked}
                        onChange={(e) =>
                            set({ type: e.target.value as QuestionType })
                        }
                    >
                        {types.map((type) => (
                            <option key={type} value={type}>
                                {t(`question_type.${type}`)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    id={`${id}-points`}
                    label={t('Points')}
                    error={errors.points}
                >
                    <Input
                        id={`${id}-points`}
                        type="number"
                        min={0.25}
                        step={0.25}
                        max={1000}
                        value={draft.points}
                        disabled={locked}
                        onChange={(e) => set({ points: e.target.value })}
                    />
                </Field>
            </div>

            <Field
                id={`${id}-body`}
                label={
                    draft.type === 'true_false' ? t('Statement') : t('Question')
                }
                error={errors.body}
            >
                <textarea
                    id={`${id}-body`}
                    className={textareaClass}
                    value={draft.body}
                    required
                    maxLength={10000}
                    onChange={(e) => set({ body: e.target.value })}
                />
            </Field>

            {choice && (
                <fieldset className="grid gap-2" disabled={locked}>
                    <legend className="mb-1 text-sm font-medium">
                        {draft.type === 'single'
                            ? t('Options (mark the one right answer)')
                            : t('Options (mark every right answer)')}
                    </legend>
                    {draft.options.map((o, i) => (
                        <div key={i} className="flex items-center gap-2">
                            <input
                                type={
                                    draft.type === 'single'
                                        ? 'radio'
                                        : 'checkbox'
                                }
                                name={`${id}-right`}
                                aria-label={t('Right answer')}
                                checked={o.is_correct}
                                onChange={(e) =>
                                    set({
                                        options: draft.options.map((x, j) =>
                                            j === i
                                                ? {
                                                      ...x,
                                                      is_correct:
                                                          e.target.checked,
                                                  }
                                                : draft.type === 'single'
                                                  ? { ...x, is_correct: false }
                                                  : x,
                                        ),
                                    })
                                }
                                className="size-4"
                            />
                            <Input
                                value={o.text}
                                maxLength={2000}
                                aria-label={t('Option :n', { n: i + 1 })}
                                placeholder={t('Option :n', { n: i + 1 })}
                                onChange={(e) =>
                                    set({
                                        options: draft.options.map((x, j) =>
                                            j === i
                                                ? { ...x, text: e.target.value }
                                                : x,
                                        ),
                                    })
                                }
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={t('Remove option')}
                                disabled={draft.options.length <= 2}
                                onClick={() =>
                                    set({
                                        options: draft.options.filter(
                                            (_, j) => j !== i,
                                        ),
                                    })
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </div>
                    ))}
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={draft.options.length >= 10}
                            onClick={() =>
                                set({
                                    options: [
                                        ...draft.options,
                                        { text: '', is_correct: false },
                                    ],
                                })
                            }
                        >
                            <Plus className="size-4" />
                            {t('Add option')}
                        </Button>
                    </div>
                    <InputError message={errors.options} />
                </fieldset>
            )}

            {draft.type === 'true_false' && (
                <fieldset className="grid gap-2" disabled={locked}>
                    <legend className="mb-1 text-sm font-medium">
                        {t('The statement is')}
                    </legend>
                    <div className="flex gap-4">
                        {(['true', 'false'] as const).map((v) => (
                            <label
                                key={v}
                                className="flex items-center gap-2 text-sm"
                            >
                                <input
                                    type="radio"
                                    name={`${id}-tf`}
                                    checked={draft.correct === v}
                                    onChange={() => set({ correct: v })}
                                    className="size-4"
                                />
                                {t(`exam.tf.${v}`)}
                            </label>
                        ))}
                    </div>
                    <InputError message={errors.correct} />
                </fieldset>
            )}

            {draft.type === 'short' && (
                <fieldset className="grid gap-2" disabled={locked}>
                    <legend className="mb-1 text-sm font-medium">
                        {t('Accepted answers')}
                    </legend>
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'Case, extra spaces, Arabic diacritics and letter forms (أ/ا, ة/ه, ى/ي) are ignored.',
                        )}
                    </p>
                    {draft.accepted_answers.map((a, i) => (
                        <Input
                            key={i}
                            value={a}
                            maxLength={300}
                            aria-label={t('Accepted answer :n', { n: i + 1 })}
                            onChange={(e) =>
                                set({
                                    accepted_answers:
                                        draft.accepted_answers.map((x, j) =>
                                            j === i ? e.target.value : x,
                                        ),
                                })
                            }
                        />
                    ))}
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={draft.accepted_answers.length >= 20}
                            onClick={() =>
                                set({
                                    accepted_answers: [
                                        ...draft.accepted_answers,
                                        '',
                                    ],
                                })
                            }
                        >
                            <Plus className="size-4" />
                            {t('Add another spelling')}
                        </Button>
                    </div>
                    <InputError message={errors.accepted_answers} />
                </fieldset>
            )}

            {(draft.type === 'essay' || draft.type === 'file') && (
                <p className="text-sm text-muted-foreground">
                    {t('A teacher grades this question by hand.')}
                </p>
            )}

            <Field
                id={`${id}-explanation`}
                label={t('Explanation (optional)')}
                hint={t(
                    'Shown with the results, if you choose to show answers.',
                )}
                error={errors.explanation}
            >
                <textarea
                    id={`${id}-explanation`}
                    className={textareaClass}
                    value={draft.explanation}
                    maxLength={5000}
                    onChange={(e) => set({ explanation: e.target.value })}
                />
            </Field>

            <Field
                id={`${id}-topic`}
                label={t('Topic (optional)')}
                hint={t(
                    'Questions with the same topic are added up in the weak-topics report.',
                )}
                error={errors.topic}
            >
                <Input
                    id={`${id}-topic`}
                    list={`${id}-topics`}
                    value={draft.topic}
                    maxLength={80}
                    onChange={(e) => set({ topic: e.target.value })}
                />
                <datalist id={`${id}-topics`}>
                    {topics.map((topic) => (
                        <option key={topic} value={topic} />
                    ))}
                </datalist>
            </Field>

            <div>
                <Button disabled={saving}>
                    {question ? t('Save question') : t('Add question')}
                </Button>
            </div>
        </form>
    );
}
