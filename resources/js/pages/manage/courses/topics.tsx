import { Head, Link } from '@inertiajs/react';
import { Target } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { useTrans } from '@/lib/i18n';
import { index as assessments } from '@/routes/manage/assessments';

type Topic = {
    topic: string;
    percent: number;
    answers: number;
    students: number;
    weak_students: number;
};

type Student = {
    membership_id: string;
    name: string;
    weak: { topic: string; percent: number; answers: number }[];
};

type Props = {
    course: { id: string; title: string };
    rules: { weak_percent: number; min_answers: number };
    topics: Topic[];
    students: Student[];
};

/** How the class does on each question topic, and who is weak where. */
export default function Topics({ course, rules, topics, students }: Props) {
    const { t } = useTrans();
    const weak = (percent: number, answers: number) =>
        answers >= rules.min_answers && percent < rules.weak_percent;

    return (
        <>
            <Head title={`${t('Weak topics')} - ${course.title}`} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        {t('Weak topics')} · {course.title}
                    </h1>
                    <Button
                        asChild
                        size="sm"
                        variant="outline"
                        className="ms-auto"
                    >
                        <Link href={assessments(course.id)}>{t('Exams')}</Link>
                    </Button>
                </div>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Mastery is the marks earned on a topic out of the marks available, over all graded exams of the course. A topic is weak below :percent% once it has :answers answers or more. Give questions a topic in the question bank.',
                        {
                            percent: rules.weak_percent,
                            answers: rules.min_answers,
                        },
                    )}
                </p>

                {topics.length === 0 ? (
                    <EmptyState
                        icon={Target}
                        title={t(
                            'No graded answers to questions with a topic yet.',
                        )}
                    />
                ) : (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Class mastery')}</CardTitle>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground">
                                        <tr>
                                            <th className="py-1 text-start font-medium">
                                                {t('Topic')}
                                            </th>
                                            <th className="py-1 text-start font-medium">
                                                {t('Mastery')}
                                            </th>
                                            <th className="py-1 text-start font-medium">
                                                {t('Answers')}
                                            </th>
                                            <th className="py-1 text-start font-medium">
                                                {t('Weak students')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {topics.map((topic) => (
                                            <tr
                                                key={topic.topic}
                                                className="border-t"
                                                data-test="topic-row"
                                            >
                                                <td className="py-2 font-medium">
                                                    {topic.topic}
                                                </td>
                                                <td className="py-2">
                                                    <Badge
                                                        variant={
                                                            weak(
                                                                topic.percent,
                                                                topic.answers,
                                                            )
                                                                ? 'destructive'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        <span dir="ltr">
                                                            {topic.percent}%
                                                        </span>
                                                    </Badge>
                                                </td>
                                                <td className="py-2">
                                                    {topic.answers}
                                                </td>
                                                <td className="py-2">
                                                    {t(':weak of :count', {
                                                        weak: topic.weak_students,
                                                        count: topic.students,
                                                    })}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('Students with weak topics')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {students.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('No student has a weak topic.')}
                                    </p>
                                ) : (
                                    <ul className="divide-y rounded-lg border">
                                        {students.map((s) => (
                                            <li
                                                key={s.membership_id}
                                                className="flex flex-wrap items-center gap-2 p-3"
                                                data-test="weak-student"
                                            >
                                                <span className="font-medium">
                                                    {s.name}
                                                </span>
                                                {s.weak.map((w) => (
                                                    <Badge
                                                        key={w.topic}
                                                        variant="outline"
                                                    >
                                                        {w.topic}{' '}
                                                        <span dir="ltr">
                                                            {w.percent}%
                                                        </span>
                                                    </Badge>
                                                ))}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}
