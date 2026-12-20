import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import {
    attempts as attemptsRoute,
    regrade,
} from '@/routes/manage/assessments';
import { index as courses } from '@/routes/manage/courses';

type Item = {
    item_id: string;
    question_id: string;
    number: number;
    type: string;
    body: string;
    points: number;
    manual: boolean;
    award_full_marks: boolean;
    answered: number;
    blank: number;
    scored: number;
    correct: number;
    facility: number | null;
    average: number | null;
    discrimination: number | null;
    options: {
        id: string;
        text: string;
        is_correct: boolean;
        chosen: number;
    }[];
    accepted_answers: string[] | null;
    wrong_answers: { text: string; count: number }[] | null;
};

type Props = {
    course: { id: string; title: string };
    assessment: { id: string; title: string };
    canGrade: boolean;
    handedIn: number;
    items: Item[];
};

/** How each question of an exam went, and regrading a faulty one. */
export default function Analysis({
    course,
    assessment,
    canGrade,
    handedIn,
    items,
}: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={`${t('Question analysis')} - ${assessment.title}`} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        {t('Question analysis')} · {assessment.title}
                    </h1>
                    <Button
                        asChild
                        size="sm"
                        variant="outline"
                        className="ms-auto"
                    >
                        <Link
                            href={attemptsRoute({
                                course: course.id,
                                assessment: assessment.id,
                            })}
                        >
                            {t('Attempts')}
                        </Link>
                    </Button>
                </div>
                <StatusNote
                    messages={{
                        regraded:
                            'Saved. Every handed-in attempt was marked again.',
                    }}
                />
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Based on :count handed-in attempts. "Got it right" is the share with full marks. Discrimination compares the top and bottom 27% of students (needs 6 graded attempts): near 0 or below 0 often means a faulty question or answer key.',
                        { count: handedIn },
                    )}
                </p>
                {items.map((item) => (
                    <QuestionCard
                        key={item.item_id}
                        item={item}
                        canGrade={canGrade}
                        url={regrade.url({
                            course: course.id,
                            assessment: assessment.id,
                            question: item.question_id,
                        })}
                    />
                ))}
            </div>
        </>
    );
}

function QuestionCard({
    item,
    canGrade,
    url,
}: {
    item: Item;
    canGrade: boolean;
    url: string;
}) {
    const { t } = useTrans();
    const [editing, setEditing] = useState(false);
    const [key, setKey] = useState<string[]>(
        item.options.filter((o) => o.is_correct).map((o) => o.id),
    );
    const [accepted, setAccepted] = useState(
        (item.accepted_answers ?? []).join('\n'),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const total = Math.max(1, item.answered + item.blank);
    const flagged = item.discrimination !== null && item.discrimination < 0.1;

    const send = (data: Record<string, string | boolean | string[]>) =>
        router.put(url, data, {
            preserveScroll: true,
            onError: setErrors,
            onSuccess: () => {
                setErrors({});
                setEditing(false);
            },
        });

    return (
        <Card data-test="analysis-item">
            <CardContent className="grid gap-3">
                <div className="flex flex-wrap items-start gap-2">
                    <span className="font-semibold tabular-nums">
                        {item.number}.
                    </span>
                    <p className="flex-1 whitespace-pre-line">{item.body}</p>
                    <Badge variant="outline">
                        {t(':points points', { points: item.points })}
                    </Badge>
                    {item.award_full_marks && (
                        <Badge>{t('Full marks for everyone')}</Badge>
                    )}
                    {flagged && (
                        <Badge variant="destructive">
                            {t('Check this question')}
                        </Badge>
                    )}
                </div>
                <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                    <Stat
                        label={t('Got it right')}
                        value={
                            item.facility === null ? '—' : `${item.facility}%`
                        }
                    />
                    <Stat
                        label={t('Average score')}
                        value={
                            item.average === null
                                ? '—'
                                : `${item.average} / ${item.points}`
                        }
                    />
                    <Stat label={t('Left blank')} value={String(item.blank)} />
                    <Stat
                        label={t('Discrimination')}
                        value={
                            item.discrimination === null
                                ? '—'
                                : String(item.discrimination)
                        }
                    />
                </dl>
                {item.options.length > 0 && (
                    <ul className="grid gap-1 text-sm">
                        {item.options.map((o) => (
                            <li key={o.id} className="grid gap-1">
                                <div className="flex items-center gap-2">
                                    {editing ? (
                                        <input
                                            type={
                                                item.type === 'multiple'
                                                    ? 'checkbox'
                                                    : 'radio'
                                            }
                                            name={`key-${item.item_id}`}
                                            className="size-4"
                                            checked={key.includes(o.id)}
                                            onChange={(e) =>
                                                setKey(
                                                    item.type === 'multiple'
                                                        ? e.target.checked
                                                            ? [...key, o.id]
                                                            : key.filter(
                                                                  (k) =>
                                                                      k !==
                                                                      o.id,
                                                              )
                                                        : [o.id],
                                                )
                                            }
                                        />
                                    ) : null}
                                    <span
                                        className={
                                            o.is_correct ? 'font-semibold' : ''
                                        }
                                    >
                                        {o.text}
                                    </span>
                                    {o.is_correct && (
                                        <Badge variant="secondary">
                                            {t('Right answer')}
                                        </Badge>
                                    )}
                                    <span className="ms-auto text-xs text-muted-foreground tabular-nums">
                                        {o.chosen} (
                                        {Math.round((100 * o.chosen) / total)}%)
                                    </span>
                                </div>
                                <div className="h-1.5 rounded bg-muted">
                                    <div
                                        className={`h-1.5 rounded ${o.is_correct ? 'bg-primary' : 'bg-muted-foreground/40'}`}
                                        style={{
                                            width: `${(100 * o.chosen) / total}%`,
                                        }}
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                {item.accepted_answers !== null && (
                    <div className="grid gap-1 text-sm">
                        <span>
                            {t('Accepted answers')}:{' '}
                            <span className="font-medium">
                                {item.accepted_answers.join('، ')}
                            </span>
                        </span>
                        {(item.wrong_answers ?? []).length > 0 && (
                            <span className="text-muted-foreground">
                                {t('Most common wrong answers')}:{' '}
                                {(item.wrong_answers ?? [])
                                    .map((w) => `${w.text} (${w.count})`)
                                    .join('، ')}
                            </span>
                        )}
                        {editing && (
                            <label className="grid gap-1">
                                <span>
                                    {t('Accepted answers, one per line')}
                                </span>
                                <textarea
                                    className={textareaClass}
                                    rows={4}
                                    value={accepted}
                                    onChange={(e) =>
                                        setAccepted(e.target.value)
                                    }
                                />
                            </label>
                        )}
                    </div>
                )}
                <InputError
                    message={
                        errors.correct_option_ids ??
                        errors.accepted_answers ??
                        errors.regrade
                    }
                />
                {canGrade && !item.manual && (
                    <div className="flex flex-wrap gap-2">
                        {editing ? (
                            <>
                                <Button
                                    size="sm"
                                    data-test="save-key"
                                    onClick={() =>
                                        send(
                                            item.accepted_answers !== null
                                                ? {
                                                      accepted_answers: accepted
                                                          .split('\n')
                                                          .map((s) => s.trim())
                                                          .filter(Boolean),
                                                  }
                                                : { correct_option_ids: key },
                                        )
                                    }
                                >
                                    {t('Save the new key and remark')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing(false)}
                                >
                                    {t('Cancel')}
                                </Button>
                            </>
                        ) : (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setEditing(true)}
                            >
                                {t('Change the right answer')}
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="outline"
                            data-test="full-marks"
                            onClick={() =>
                                send({
                                    award_full_marks: !item.award_full_marks,
                                })
                            }
                        >
                            {item.award_full_marks
                                ? t('Stop giving full marks')
                                : t('Give everyone full marks')}
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border p-2">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="font-semibold tabular-nums">{value}</dd>
        </div>
    );
}

Analysis.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
