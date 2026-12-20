import { Head, Link } from '@inertiajs/react';
import { MessageCircleQuestion } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/manage/lesson-questions';

type Question = {
    id: string;
    body: string;
    course: string;
    lesson: string;
    author: string;
    answers_count: number;
    answered: boolean;
    hidden: boolean;
    created_at: string;
    url: string;
};

type Props = {
    questions: Question[];
    status: 'unanswered' | 'answered' | 'all';
};

const TABS = [
    ['unanswered', 'Waiting for an answer'],
    ['answered', 'Answered'],
    ['all', 'All questions'],
] as const;

/** Students' questions under lessons of the courses this staff member manages. */
export default function StudentQuestions({ questions, status }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Student questions')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('Student questions')}
                </h1>
                <div className="flex flex-wrap gap-2">
                    {TABS.map(([value, label]) => (
                        <Button
                            key={value}
                            asChild
                            size="sm"
                            variant={status === value ? 'default' : 'outline'}
                        >
                            <Link
                                href={index.url({ query: { status: value } })}
                                preserveScroll
                            >
                                {t(label)}
                            </Link>
                        </Button>
                    ))}
                </div>
                {questions.length === 0 ? (
                    <EmptyState
                        title={
                            status === 'unanswered'
                                ? t('No questions are waiting. Well done.')
                                : t('No questions yet.')
                        }
                    />
                ) : (
                    <div className="grid gap-3">
                        {questions.map((q) => (
                            <Card key={q.id} data-test="question-row">
                                <CardContent className="grid gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <MessageCircleQuestion className="size-4 text-muted-foreground" />
                                        <span className="font-semibold">
                                            {q.author}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            · {q.course} · {q.lesson}
                                        </span>
                                        {q.answered ? (
                                            <Badge variant="secondary">
                                                {t('Answered')}
                                            </Badge>
                                        ) : (
                                            <Badge variant="outline">
                                                {t('Waiting')}
                                            </Badge>
                                        )}
                                        {q.hidden && (
                                            <Badge variant="outline">
                                                {t('Hidden')}
                                            </Badge>
                                        )}
                                        <span className="ms-auto text-xs text-muted-foreground">
                                            {formatDateTime(
                                                q.created_at,
                                                locale,
                                            )}
                                        </span>
                                    </div>
                                    <p className="text-sm whitespace-pre-line">
                                        {q.body}
                                    </p>
                                    <div className="flex items-center gap-3">
                                        <Button asChild size="sm">
                                            <Link href={q.url}>
                                                {q.answered
                                                    ? t('Open in the lesson')
                                                    : t('Answer in the lesson')}
                                            </Link>
                                        </Button>
                                        <span className="text-xs text-muted-foreground">
                                            {t(':count replies', {
                                                count: String(q.answers_count),
                                            })}
                                        </span>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
