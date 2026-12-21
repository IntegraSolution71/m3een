import { router, useForm } from '@inertiajs/react';
import { Sparkles, Trash2 } from 'lucide-react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { OptionText } from '@/components/exams/option-text';
import type { QuestionType } from '@/components/exams/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { accept, discard, generate } from '@/routes/manage/banks/ai';

export type AiDraft = {
    type: QuestionType;
    body: string;
    explanation: string | null;
    points: number;
    topic: string | null;
    options?: { text: string; is_correct: boolean }[];
    correct?: 'true' | 'false' | null;
    accepted_answers?: string[];
};

export type AiQuestionsProps = {
    available: boolean;
    reason: string | null;
    drafts: AiDraft[];
    lessons: { id: string; title: string }[];
};

const TYPES: QuestionType[] = ['single', 'multiple', 'true_false', 'short'];

/** Draft questions with AI from a lesson or pasted text, then add the good ones. */
export function AiQuestions({
    ai,
    courseId,
    bankId,
    topics,
}: {
    ai: AiQuestionsProps;
    courseId: string;
    bankId: string;
    topics: string[];
}) {
    const { t, locale } = useTrans();
    const form = useForm({
        lesson_id: ai.lessons[0]?.id ?? '',
        text: '',
        count: 5,
        types: ['single', 'true_false'] as string[],
        language: locale === 'en' ? 'en' : 'ar',
        level: 'medium',
        topic: '',
    });
    const params = { course: courseId, bank: bankId };

    if (!ai.available && ai.reason !== 'no_credits') {
        return null;
    }

    return (
        <Card data-test="ai-questions">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Sparkles className="size-5" />
                    {t('Write questions with AI')}
                </CardTitle>
            </CardHeader>
            <CardContent className="grid gap-4">
                <p className="text-sm text-muted-foreground">
                    {t(
                        'AI drafts questions from the lesson text only. Check every draft before adding it: you stay responsible for the questions your students see.',
                    )}
                </p>
                {!ai.available ? (
                    <p className="text-sm text-muted-foreground">
                        {t("This month's AI credits are used up.")}
                    </p>
                ) : (
                    <form
                        className="grid gap-3 sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.transform((data) => ({
                                ...data,
                                lesson_id: data.lesson_id || null,
                                text: data.lesson_id ? null : data.text,
                                topic: data.topic || null,
                            }));
                            form.submit(generate(params), {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <div className="sm:col-span-2">
                            <Field
                                id="ai-lesson"
                                label={t('Material')}
                                error={form.errors.lesson_id}
                            >
                                <select
                                    id="ai-lesson"
                                    className={selectClass}
                                    value={form.data.lesson_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'lesson_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {ai.lessons.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {l.title}
                                        </option>
                                    ))}
                                    <option value="">
                                        {t('Paste text instead')}
                                    </option>
                                </select>
                            </Field>
                        </div>
                        {form.data.lesson_id === '' && (
                            <div className="sm:col-span-2">
                                <Field
                                    id="ai-text"
                                    label={t('Text to write questions from')}
                                    error={form.errors.text}
                                    hint={t('At least 200 characters.')}
                                >
                                    <textarea
                                        id="ai-text"
                                        className={textareaClass}
                                        rows={6}
                                        value={form.data.text}
                                        onChange={(e) =>
                                            form.setData('text', e.target.value)
                                        }
                                    />
                                </Field>
                            </div>
                        )}
                        <Field
                            id="ai-count"
                            label={t('Number of questions')}
                            error={form.errors.count}
                        >
                            <Input
                                id="ai-count"
                                type="number"
                                min={1}
                                max={10}
                                dir="ltr"
                                value={form.data.count}
                                onChange={(e) =>
                                    form.setData(
                                        'count',
                                        Number(e.target.value),
                                    )
                                }
                            />
                        </Field>
                        <Field
                            id="ai-level"
                            label={t('Difficulty')}
                            error={form.errors.level}
                        >
                            <select
                                id="ai-level"
                                className={selectClass}
                                value={form.data.level}
                                onChange={(e) =>
                                    form.setData('level', e.target.value)
                                }
                            >
                                <option value="easy">{t('Easy')}</option>
                                <option value="medium">{t('Medium')}</option>
                                <option value="hard">{t('Hard')}</option>
                            </select>
                        </Field>
                        <Field
                            id="ai-language"
                            label={t('Language')}
                            error={form.errors.language}
                        >
                            <select
                                id="ai-language"
                                className={selectClass}
                                value={form.data.language}
                                onChange={(e) =>
                                    form.setData('language', e.target.value)
                                }
                            >
                                <option value="ar">العربية</option>
                                <option value="en">English</option>
                            </select>
                        </Field>
                        <Field
                            id="ai-topic"
                            label={t('Topic (optional)')}
                            error={form.errors.topic}
                        >
                            <Input
                                id="ai-topic"
                                list="ai-topics"
                                maxLength={80}
                                value={form.data.topic}
                                onChange={(e) =>
                                    form.setData('topic', e.target.value)
                                }
                            />
                            <datalist id="ai-topics">
                                {topics.map((topic) => (
                                    <option key={topic} value={topic} />
                                ))}
                            </datalist>
                        </Field>
                        <fieldset className="grid gap-2 sm:col-span-2">
                            <legend className="mb-1 text-sm font-medium">
                                {t('Question types')}
                            </legend>
                            <div className="flex flex-wrap gap-4">
                                {TYPES.map((type) => (
                                    <label
                                        key={type}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={form.data.types.includes(
                                                type,
                                            )}
                                            onCheckedChange={(v) =>
                                                form.setData(
                                                    'types',
                                                    v === true
                                                        ? [
                                                              ...form.data
                                                                  .types,
                                                              type,
                                                          ]
                                                        : form.data.types.filter(
                                                              (x) => x !== type,
                                                          ),
                                                )
                                            }
                                        />
                                        {t(`question_type.${type}`)}
                                    </label>
                                ))}
                            </div>
                            {form.errors.types && (
                                <p className="text-sm text-destructive">
                                    {form.errors.types}
                                </p>
                            )}
                        </fieldset>
                        <div className="sm:col-span-2">
                            <Button disabled={form.processing}>
                                <Sparkles className="size-4" />
                                {form.processing
                                    ? t('Writing questions…')
                                    : t('Write drafts')}
                            </Button>
                        </div>
                    </form>
                )}

                {ai.drafts.length > 0 && (
                    <div className="grid gap-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="font-medium">
                                {t('Drafts to check (:count)', {
                                    count: ai.drafts.length,
                                })}
                            </h3>
                            <Button
                                size="sm"
                                variant="ghost"
                                className="ms-auto"
                                onClick={() =>
                                    router.delete(discard.url(params), {
                                        preserveScroll: true,
                                    })
                                }
                            >
                                {t('Discard all')}
                            </Button>
                        </div>
                        <ol className="grid gap-3">
                            {ai.drafts.map((d, i) => (
                                <li
                                    key={`${i}-${d.body}`}
                                    className="grid gap-2 rounded-xl border border-dashed p-4"
                                    data-test="ai-draft"
                                >
                                    <div className="flex flex-wrap items-start gap-2">
                                        <p className="flex-1 whitespace-pre-wrap">
                                            {d.body}
                                        </p>
                                        <Badge variant="secondary">
                                            {t(`question_type.${d.type}`)}
                                        </Badge>
                                        {d.topic && (
                                            <Badge variant="brand">
                                                {d.topic}
                                            </Badge>
                                        )}
                                    </div>
                                    {d.options && d.options.length > 0 && (
                                        <ul className="grid gap-1 text-sm">
                                            {d.options.map((o, j) => (
                                                <li
                                                    key={j}
                                                    className={
                                                        o.is_correct
                                                            ? 'font-medium text-green-700 dark:text-green-300'
                                                            : 'text-muted-foreground'
                                                    }
                                                >
                                                    {o.is_correct ? '✓ ' : '• '}
                                                    <OptionText
                                                        type={d.type}
                                                        text={o.text}
                                                    />
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {d.type === 'true_false' && (
                                        <p className="text-sm text-green-700 dark:text-green-300">
                                            ✓{' '}
                                            {d.correct === 'true'
                                                ? t('True')
                                                : t('False')}
                                        </p>
                                    )}
                                    {d.type === 'short' && (
                                        <p className="text-sm text-muted-foreground">
                                            {t('Accepted answers')}:{' '}
                                            {(d.accepted_answers ?? []).join(
                                                '، ',
                                            )}
                                        </p>
                                    )}
                                    {d.explanation && (
                                        <p className="text-sm text-muted-foreground">
                                            {d.explanation}
                                        </p>
                                    )}
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                router.post(
                                                    accept.url({
                                                        ...params,
                                                        draft: i,
                                                    }),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t('Add to bank')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.delete(
                                                    discard.url({
                                                        ...params,
                                                        draft: i,
                                                    }),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            {t('Remove')}
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
