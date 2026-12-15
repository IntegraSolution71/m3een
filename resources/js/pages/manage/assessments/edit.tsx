import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { OptionText } from '@/components/exams/option-text';
import type { PlacementProps } from '@/components/exams/placement-panel';
import { PlacementPanel } from '@/components/exams/placement-panel';
import type { AssessmentType, BankQuestion } from '@/components/exams/types';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { fromLocalInput, toLocalInput } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import {
    attempts,
    destroy,
    index,
    questions as saveQuestions,
    release,
    update,
} from '@/routes/manage/assessments';
import { index as courses } from '@/routes/manage/courses';

type Item = {
    question_id: string;
    points: number | null;
    question: BankQuestion;
};

type Props = {
    course: { id: string; title: string };
    canManage: boolean;
    canGrade: boolean;
    assessment: {
        id: string;
        title: string;
        instructions: string | null;
        type: AssessmentType;
        status: 'draft' | 'published' | 'closed';
        time_limit_minutes: number | null;
        attempts_allowed: number | null;
        shuffle_questions: boolean;
        shuffle_options: boolean;
        pass_percent: number | null;
        results_release: 'immediate' | 'manual';
        show_answers: boolean;
        lesson_id: string | null;
        opens_at: string | null;
        closes_at: string | null;
        results_published_at: string | null;
        has_attempts: boolean;
        total_points: number;
    };
    items: Item[];
    banks: { id: string; title: string; questions: BankQuestion[] }[];
    lessons: { id: string; title: string }[];
    types: AssessmentType[];
    /** Only for placement tests. */
    placement: PlacementProps | null;
};

/** An exam's settings and its questions. */
export default function EditAssessment({
    course,
    canManage,
    canGrade,
    assessment,
    items: initialItems,
    banks,
    lessons,
    types,
    placement,
}: Props) {
    const { t } = useTrans();
    const a = assessment;
    const locked = a.has_attempts || !canManage;
    const [items, setItems] = useState(initialItems);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [bankId, setBankId] = useState(banks[0]?.id ?? '');
    const chosen = new Set(items.map((i) => i.question_id));
    const total = items.reduce(
        (sum, i) => sum + (i.points ?? i.question.points),
        0,
    );
    const move = (from: number, to: number) =>
        setItems((all) => {
            const next = [...all];
            const [it] = next.splice(from, 1);
            next.splice(to, 0, it);

            return next;
        });
    const bank = banks.find((b) => b.id === bankId);

    return (
        <>
            <Head title={`${a.title} - ${course.title}`} />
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
                        {a.title}
                    </h1>
                    <Badge
                        variant={
                            a.status === 'published' ? 'default' : 'outline'
                        }
                    >
                        {t(`assessment_status.${a.status}`)}
                    </Badge>
                    <div className="ms-auto flex flex-wrap gap-2">
                        {!placement && (
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={attempts({
                                        course: course.id,
                                        assessment: a.id,
                                    })}
                                >
                                    <Users className="size-4" />
                                    {t('Attempts and grading')}
                                </Link>
                            </Button>
                        )}
                        {canManage && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className="text-destructive"
                                onClick={() =>
                                    confirm(
                                        a.has_attempts
                                            ? t(
                                                  'Delete this exam? Students’ attempts and results are kept.',
                                              )
                                            : t('Delete this exam?'),
                                    ) &&
                                    router.delete(
                                        destroy.url({
                                            course: course.id,
                                            assessment: a.id,
                                        }),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                                {t('Delete')}
                            </Button>
                        )}
                    </div>
                </div>
                <StatusNote
                    messages={{
                        'assessment-created':
                            'Exam created. Choose its questions and settings.',
                        'assessment-saved': 'Settings saved.',
                        'questions-saved': 'Questions saved.',
                        'results-released':
                            'Results released to students and parents.',
                        'results-withdrawn': 'Results hidden again.',
                        'bands-saved': 'Score bands saved.',
                    }}
                />

                {placement && (
                    <PlacementPanel
                        courseId={course.id}
                        assessmentId={a.id}
                        published={a.status === 'published'}
                        canManage={canManage}
                        placement={placement}
                    />
                )}

                {canGrade && a.results_release === 'manual' && (
                    <Card>
                        <CardContent className="flex flex-wrap items-center gap-3 pt-6">
                            <p className="flex-1 text-sm">
                                {a.results_published_at
                                    ? t(
                                          'Results are visible to students and their parents.',
                                      )
                                    : t(
                                          'Results stay hidden until you release them.',
                                      )}
                            </p>
                            <Button
                                variant={
                                    a.results_published_at
                                        ? 'outline'
                                        : 'default'
                                }
                                onClick={() =>
                                    router.post(
                                        release.url({
                                            course: course.id,
                                            assessment: a.id,
                                        }),
                                        a.results_published_at
                                            ? { withdraw: true }
                                            : {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {a.results_published_at
                                    ? t('Hide results')
                                    : t('Release results')}
                            </Button>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Questions')}</CardTitle>
                        <CardDescription>
                            {t(':count questions, :points points in total', {
                                count: items.length,
                                points: total,
                            })}
                            {a.has_attempts &&
                                ` · ${t('Students have started this exam; its questions can no longer change.')}`}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {items.length > 0 && (
                            <ol className="grid gap-2">
                                {items.map((it, i) => (
                                    <li
                                        key={it.question_id}
                                        className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[1fr_auto] sm:items-center"
                                    >
                                        <div className="grid gap-1">
                                            <p className="text-sm whitespace-pre-wrap">
                                                <span className="font-semibold">
                                                    {i + 1}.{' '}
                                                </span>
                                                {it.question.body}
                                            </p>
                                            <p className="flex flex-wrap gap-2 text-xs text-muted-foreground">
                                                <span>
                                                    {t(
                                                        `question_type.${it.question.type}`,
                                                    )}
                                                </span>
                                                {it.question.type ===
                                                    'true_false' && (
                                                    <span>
                                                        (
                                                        <OptionText
                                                            type="true_false"
                                                            text={
                                                                it.question.options.find(
                                                                    (o) =>
                                                                        o.is_correct,
                                                                )?.text ?? ''
                                                            }
                                                        />
                                                        )
                                                    </span>
                                                )}
                                                {it.question.removed && (
                                                    <Badge variant="destructive">
                                                        {t('Removed from bank')}
                                                    </Badge>
                                                )}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-1">
                                            <Input
                                                type="number"
                                                min={0.25}
                                                step={0.25}
                                                className="w-24"
                                                aria-label={t('Points')}
                                                placeholder={String(
                                                    it.question.points,
                                                )}
                                                value={it.points ?? ''}
                                                disabled={locked}
                                                onChange={(e) =>
                                                    setItems((all) =>
                                                        all.map((x, j) =>
                                                            j === i
                                                                ? {
                                                                      ...x,
                                                                      points:
                                                                          e
                                                                              .target
                                                                              .value ===
                                                                          ''
                                                                              ? null
                                                                              : Number(
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                                ),
                                                                  }
                                                                : x,
                                                        ),
                                                    )
                                                }
                                            />
                                            {!locked && (
                                                <>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={t(
                                                            'Move up',
                                                        )}
                                                        disabled={i === 0}
                                                        onClick={() =>
                                                            move(i, i - 1)
                                                        }
                                                    >
                                                        <ArrowUp className="size-4" />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={t(
                                                            'Move down',
                                                        )}
                                                        disabled={
                                                            i ===
                                                            items.length - 1
                                                        }
                                                        onClick={() =>
                                                            move(i, i + 1)
                                                        }
                                                    >
                                                        <ArrowDown className="size-4" />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={t('Remove')}
                                                        onClick={() =>
                                                            setItems((all) =>
                                                                all.filter(
                                                                    (_, j) =>
                                                                        j !== i,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        )}

                        {!locked && (
                            <>
                                {banks.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t(
                                            'Create a question bank first, from the exams page.',
                                        )}
                                    </p>
                                ) : (
                                    <div className="grid gap-2 rounded-lg bg-muted/40 p-3">
                                        <Field
                                            id="pick-bank"
                                            label={t(
                                                'Add questions from a bank',
                                            )}
                                        >
                                            <select
                                                id="pick-bank"
                                                className={selectClass}
                                                value={bankId}
                                                onChange={(e) =>
                                                    setBankId(e.target.value)
                                                }
                                            >
                                                {banks.map((b) => (
                                                    <option
                                                        key={b.id}
                                                        value={b.id}
                                                    >
                                                        {b.title} (
                                                        {b.questions.length})
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <ul className="grid max-h-80 gap-1 overflow-y-auto">
                                            {bank?.questions.map((q) => (
                                                <li key={q.id}>
                                                    <label className="flex items-start gap-2 rounded-md p-2 text-sm hover:bg-background">
                                                        <input
                                                            type="checkbox"
                                                            className="mt-1 size-4"
                                                            checked={chosen.has(
                                                                q.id,
                                                            )}
                                                            onChange={(e) =>
                                                                setItems(
                                                                    (all) =>
                                                                        e.target
                                                                            .checked
                                                                            ? [
                                                                                  ...all,
                                                                                  {
                                                                                      question_id:
                                                                                          q.id,
                                                                                      points: null,
                                                                                      question:
                                                                                          q,
                                                                                  },
                                                                              ]
                                                                            : all.filter(
                                                                                  (
                                                                                      x,
                                                                                  ) =>
                                                                                      x.question_id !==
                                                                                      q.id,
                                                                              ),
                                                                )
                                                            }
                                                        />
                                                        <span className="flex-1 whitespace-pre-wrap">
                                                            {q.body}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {t(
                                                                `question_type.${q.type}`,
                                                            )}{' '}
                                                            · {q.points}
                                                        </span>
                                                    </label>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                                <InputError
                                    message={
                                        errors.items ?? Object.values(errors)[0]
                                    }
                                />
                                <div>
                                    <Button
                                        onClick={() =>
                                            router.put(
                                                saveQuestions.url({
                                                    course: course.id,
                                                    assessment: a.id,
                                                }),
                                                {
                                                    items: items.map(
                                                        ({
                                                            question_id,
                                                            points,
                                                        }) => ({
                                                            question_id,
                                                            points,
                                                        }),
                                                    ),
                                                },
                                                {
                                                    preserveScroll: true,
                                                    onError: setErrors,
                                                    onSuccess: () =>
                                                        setErrors({}),
                                                },
                                            )
                                        }
                                    >
                                        {t('Save questions')}
                                    </Button>
                                </div>
                            </>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Settings')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form
                            action={update.url({
                                course: course.id,
                                assessment: a.id,
                            })}
                            method="put"
                            options={{ preserveScroll: true }}
                            transform={(data) => ({
                                ...data,
                                opens_at: fromLocalInput(data.opens_at),
                                closes_at: fromLocalInput(data.closes_at),
                                shuffle_questions:
                                    data.shuffle_questions === '1',
                                shuffle_options: data.shuffle_options === '1',
                                show_answers: data.show_answers === '1',
                            })}
                            className="grid gap-4"
                        >
                            {({ errors: e, processing }) => (
                                <fieldset
                                    disabled={!canManage}
                                    className="grid gap-4"
                                >
                                    <div className="grid gap-4 sm:grid-cols-[1fr_12rem_12rem]">
                                        <Field
                                            id="title"
                                            label={t('Title')}
                                            error={e.title}
                                        >
                                            <Input
                                                id="title"
                                                name="title"
                                                defaultValue={a.title}
                                                required
                                                maxLength={200}
                                            />
                                        </Field>
                                        <Field
                                            id="type"
                                            label={t('Type')}
                                            error={e.type}
                                        >
                                            <select
                                                id="type"
                                                name="type"
                                                defaultValue={a.type}
                                                className={selectClass}
                                            >
                                                {types.map((type) => (
                                                    <option
                                                        key={type}
                                                        value={type}
                                                    >
                                                        {t(
                                                            `assessment_type.${type}`,
                                                        )}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field
                                            id="status"
                                            label={t('Status')}
                                            error={e.status}
                                        >
                                            <select
                                                id="status"
                                                name="status"
                                                defaultValue={a.status}
                                                className={selectClass}
                                            >
                                                {(
                                                    [
                                                        'draft',
                                                        'published',
                                                        'closed',
                                                    ] as const
                                                ).map((s) => (
                                                    <option key={s} value={s}>
                                                        {t(
                                                            `assessment_status.${s}`,
                                                        )}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    </div>
                                    <Field
                                        id="instructions"
                                        label={t('Instructions for students')}
                                        error={e.instructions}
                                    >
                                        <textarea
                                            id="instructions"
                                            name="instructions"
                                            defaultValue={a.instructions ?? ''}
                                            className={textareaClass}
                                            maxLength={10000}
                                        />
                                    </Field>
                                    {placement ? (
                                        <input
                                            type="hidden"
                                            name="results_release"
                                            value="immediate"
                                        />
                                    ) : (
                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <Field
                                                id="time_limit_minutes"
                                                label={t(
                                                    'Time limit (minutes)',
                                                )}
                                                hint={t(
                                                    'Empty: no time limit.',
                                                )}
                                                error={e.time_limit_minutes}
                                            >
                                                <Input
                                                    id="time_limit_minutes"
                                                    name="time_limit_minutes"
                                                    type="number"
                                                    min={1}
                                                    max={1440}
                                                    defaultValue={
                                                        a.time_limit_minutes ??
                                                        ''
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                id="attempts_allowed"
                                                label={t('Attempts allowed')}
                                                hint={t('Empty: unlimited.')}
                                                error={e.attempts_allowed}
                                            >
                                                <Input
                                                    id="attempts_allowed"
                                                    name="attempts_allowed"
                                                    type="number"
                                                    min={1}
                                                    max={100}
                                                    defaultValue={
                                                        a.attempts_allowed ?? ''
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                id="pass_percent"
                                                label={t('Pass mark (%)')}
                                                hint={t('Empty: no pass mark.')}
                                                error={e.pass_percent}
                                            >
                                                <Input
                                                    id="pass_percent"
                                                    name="pass_percent"
                                                    type="number"
                                                    min={0}
                                                    max={100}
                                                    defaultValue={
                                                        a.pass_percent ?? ''
                                                    }
                                                />
                                            </Field>
                                        </div>
                                    )}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field
                                            id="opens_at"
                                            label={t('Opens at (optional)')}
                                            error={e.opens_at}
                                        >
                                            <Input
                                                id="opens_at"
                                                name="opens_at"
                                                type="datetime-local"
                                                defaultValue={toLocalInput(
                                                    a.opens_at,
                                                )}
                                            />
                                        </Field>
                                        <Field
                                            id="closes_at"
                                            label={t('Closes at (optional)')}
                                            error={e.closes_at}
                                        >
                                            <Input
                                                id="closes_at"
                                                name="closes_at"
                                                type="datetime-local"
                                                defaultValue={toLocalInput(
                                                    a.closes_at,
                                                )}
                                            />
                                        </Field>
                                    </div>
                                    {!placement && (
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <Field
                                                id="results_release"
                                                label={t('Results')}
                                                error={e.results_release}
                                            >
                                                <select
                                                    id="results_release"
                                                    name="results_release"
                                                    defaultValue={
                                                        a.results_release
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="immediate">
                                                        {t(
                                                            'Show each score once it is graded',
                                                        )}
                                                    </option>
                                                    <option value="manual">
                                                        {t(
                                                            'Hold scores until I release them',
                                                        )}
                                                    </option>
                                                </select>
                                            </Field>
                                            <Field
                                                id="lesson_id"
                                                label={t(
                                                    'Quiz lesson (optional)',
                                                )}
                                                hint={t(
                                                    'Passing the exam completes this lesson.',
                                                )}
                                                error={e.lesson_id}
                                            >
                                                <select
                                                    id="lesson_id"
                                                    name="lesson_id"
                                                    defaultValue={
                                                        a.lesson_id ?? ''
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="">
                                                        {t('None')}
                                                    </option>
                                                    {lessons.map((l) => (
                                                        <option
                                                            key={l.id}
                                                            value={l.id}
                                                        >
                                                            {l.title}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                        </div>
                                    )}
                                    <div className="grid gap-2">
                                        {(
                                            [
                                                [
                                                    'shuffle_questions',
                                                    'Shuffle the order of questions for each student',
                                                ],
                                                [
                                                    'shuffle_options',
                                                    'Shuffle the options of each question',
                                                ],
                                                [
                                                    'show_answers',
                                                    'Show right answers and explanations with the results',
                                                ],
                                            ] as const
                                        ).map(([name, label]) => (
                                            <label
                                                key={name}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name={name}
                                                    value="1"
                                                    defaultChecked={a[name]}
                                                    className="size-4"
                                                />
                                                {t(label)}
                                            </label>
                                        ))}
                                    </div>
                                    {canManage && (
                                        <div>
                                            <Button disabled={processing}>
                                                {t('Save settings')}
                                            </Button>
                                        </div>
                                    )}
                                </fieldset>
                            )}
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

EditAssessment.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
