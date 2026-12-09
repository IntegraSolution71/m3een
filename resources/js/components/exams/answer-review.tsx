import { CheckCircle2, Download, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { formatBytes } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { OptionText } from './option-text';
import type { AttemptQuestion } from './types';

/**
 * One answered question, read-only: what the student chose or wrote,
 * the score, the grader's feedback, and (when the answer key is included)
 * the right options, accepted answers and explanation.
 */
export function AnswerReview({
    question,
    index,
    children,
}: {
    question: AttemptQuestion;
    index: number;
    children?: React.ReactNode;
}) {
    const { t } = useTrans();
    const chosen = new Set(question.answer.option_ids);
    const hasKey = question.options.some((o) => o.is_correct !== undefined);

    return (
        <li className="grid gap-3 rounded-xl border p-4">
            <div className="flex flex-wrap items-start gap-2">
                <span className="font-semibold">{index + 1}.</span>
                <p className="flex-1 whitespace-pre-wrap">{question.body}</p>
                <Badge variant="outline" className="tabular-nums">
                    {question.score !== undefined && question.score !== null
                        ? `${question.score} / ${question.points}`
                        : t(':points pts', { points: question.points })}
                </Badge>
            </div>

            {question.options.length > 0 && (
                <ul className="grid gap-1">
                    {question.options.map((o) => {
                        const picked = chosen.has(o.id);
                        const tone =
                            o.is_correct === true
                                ? 'border-green-500 bg-green-50 dark:bg-green-950/40'
                                : picked && hasKey
                                  ? 'border-red-400 bg-red-50 dark:bg-red-950/40'
                                  : picked
                                    ? 'border-primary'
                                    : '';

                        return (
                            <li
                                key={o.id}
                                className={`flex items-center gap-2 rounded-md border px-3 py-2 text-sm ${tone}`}
                            >
                                {picked ? (
                                    o.is_correct === false ? (
                                        <XCircle className="size-4 text-red-600" />
                                    ) : (
                                        <CheckCircle2 className="size-4" />
                                    )
                                ) : (
                                    <span className="size-4" />
                                )}
                                <OptionText
                                    type={question.type}
                                    text={o.text}
                                />
                                {picked && (
                                    <span className="ms-auto text-xs text-muted-foreground">
                                        {t('Your choice')}
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            {(question.type === 'short' || question.type === 'essay') && (
                <p className="rounded-md bg-muted/50 p-3 text-sm whitespace-pre-wrap">
                    {question.answer.text?.trim() || (
                        <span className="text-muted-foreground">
                            {t('No answer')}
                        </span>
                    )}
                </p>
            )}

            {question.type === 'file' &&
                (question.answer.file ? (
                    <a
                        href={question.answer.file.url}
                        className="flex items-center gap-2 text-sm text-primary hover:underline"
                    >
                        <Download className="size-4" />
                        {question.answer.file.name} (
                        {formatBytes(question.answer.file.size_bytes)})
                    </a>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('No file was handed in.')}
                    </p>
                ))}

            {question.accepted_answers &&
                question.accepted_answers.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('Accepted answers')}:{' '}
                        {question.accepted_answers.join('، ')}
                    </p>
                )}
            {question.explanation && (
                <p className="rounded-md border-s-4 border-primary/40 ps-3 text-sm whitespace-pre-wrap text-muted-foreground">
                    {question.explanation}
                </p>
            )}
            {question.feedback && !children && (
                <p className="rounded-md bg-amber-50 p-3 text-sm whitespace-pre-wrap dark:bg-amber-950/40">
                    <span className="font-medium">{t('Feedback')}: </span>
                    {question.feedback}
                </p>
            )}
            {children}
        </li>
    );
}
