import { Form, Head, Link } from '@inertiajs/react';
import { ClipboardCheck, Library, Plus, Target } from 'lucide-react';
import { Field, selectClass } from '@/components/academy/field';
import type { AssessmentType } from '@/components/exams/types';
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
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { attempts, edit, store } from '@/routes/manage/assessments';
import { show as showBank, store as storeBank } from '@/routes/manage/banks';
import {
    edit as editCourse,
    index as courses,
    topics,
} from '@/routes/manage/courses';

type Props = {
    course: { id: string; title: string };
    canManage: boolean;
    banks: { id: string; title: string; questions_count: number }[];
    assessments: {
        id: string;
        title: string;
        type: AssessmentType;
        status: 'draft' | 'published' | 'closed';
        questions_count: number;
        attempts_count: number;
        to_grade: number;
        lesson: string | null;
        closes_at: string | null;
    }[];
    types: AssessmentType[];
};

/** A course's question banks and exams. */
export default function AssessmentsIndex({
    course,
    canManage,
    banks,
    assessments,
    types,
}: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={`${t('Exams')} - ${course.title}`} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold">
                        <Link
                            href={editCourse(course.id)}
                            className="hover:underline"
                        >
                            {course.title}
                        </Link>
                        {' · '}
                        {t('Exams')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Write questions once in a bank, then build quizzes, exams and assignments from them.',
                        )}
                    </p>
                    <Button
                        asChild
                        size="sm"
                        variant="outline"
                        className="mt-2"
                    >
                        <Link href={topics(course.id)}>
                            <Target className="size-4" />
                            {t('Weak topics')}
                        </Link>
                    </Button>
                </div>
                <StatusNote
                    messages={{
                        'assessment-deleted': 'Exam deleted.',
                        'bank-deleted': 'Question bank deleted.',
                    }}
                />

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <ClipboardCheck className="size-5" />
                            {t('Exams')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {assessments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No exams yet.')}
                            </p>
                        ) : (
                            <ul className="divide-y rounded-lg border">
                                {assessments.map((a) => (
                                    <li
                                        key={a.id}
                                        className="flex flex-wrap items-center gap-2 p-3"
                                    >
                                        <Link
                                            href={edit({
                                                course: course.id,
                                                assessment: a.id,
                                            })}
                                            className="font-medium hover:underline"
                                        >
                                            {a.title}
                                        </Link>
                                        <Badge variant="secondary">
                                            {t(`assessment_type.${a.type}`)}
                                        </Badge>
                                        <Badge
                                            variant={
                                                a.status === 'published'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            {t(`assessment_status.${a.status}`)}
                                        </Badge>
                                        {a.lesson && (
                                            <span className="text-xs text-muted-foreground">
                                                {t('Lesson')}: {a.lesson}
                                            </span>
                                        )}
                                        <span className="ms-auto flex flex-wrap items-center gap-3 text-sm text-muted-foreground">
                                            <span>
                                                {t(':count questions', {
                                                    count: a.questions_count,
                                                })}
                                            </span>
                                            {a.closes_at && (
                                                <span>
                                                    {t('Closes :date', {
                                                        date: formatDateTime(
                                                            a.closes_at,
                                                            locale,
                                                        ),
                                                    })}
                                                </span>
                                            )}
                                            <Link
                                                href={attempts({
                                                    course: course.id,
                                                    assessment: a.id,
                                                })}
                                                className="hover:underline"
                                            >
                                                {t(':count attempts', {
                                                    count: a.attempts_count,
                                                })}
                                            </Link>
                                            {a.to_grade > 0 && (
                                                <Badge variant="destructive">
                                                    {t(':count to grade', {
                                                        count: a.to_grade,
                                                    })}
                                                </Badge>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {canManage && (
                            <Form
                                action={store.url(course.id)}
                                method="post"
                                className="grid gap-3 sm:grid-cols-[1fr_12rem_auto] sm:items-end"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="new-title"
                                            label={t('New exam')}
                                            error={errors.title}
                                        >
                                            <Input
                                                id="new-title"
                                                name="title"
                                                required
                                                maxLength={200}
                                                placeholder={t(
                                                    'e.g. Unit 1 quiz',
                                                )}
                                            />
                                        </Field>
                                        <Field
                                            id="new-type"
                                            label={t('Type')}
                                            error={errors.type}
                                        >
                                            <select
                                                id="new-type"
                                                name="type"
                                                className={selectClass}
                                                defaultValue="quiz"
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
                                        <Button disabled={processing}>
                                            <Plus className="size-4" />
                                            {t('Create')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                    </CardContent>
                </Card>

                {canManage && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Library className="size-5" />
                                {t('Question banks')}
                            </CardTitle>
                            <CardDescription>
                                {t(
                                    'Banks belong to this course; any of its exams can use their questions.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {banks.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('No question banks yet.')}
                                </p>
                            ) : (
                                <ul className="grid gap-2 sm:grid-cols-2">
                                    {banks.map((b) => (
                                        <li key={b.id}>
                                            <Link
                                                href={showBank({
                                                    course: course.id,
                                                    bank: b.id,
                                                })}
                                                className="flex items-center justify-between rounded-lg border p-3 hover:bg-muted/50"
                                            >
                                                <span className="font-medium">
                                                    {b.title}
                                                </span>
                                                <span className="text-sm text-muted-foreground">
                                                    {t(':count questions', {
                                                        count: b.questions_count,
                                                    })}
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <Form
                                action={storeBank.url(course.id)}
                                method="post"
                                className="flex flex-wrap items-end gap-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="min-w-60 flex-1">
                                            <Field
                                                id="bank-title"
                                                label={t('New question bank')}
                                                error={errors.title}
                                            >
                                                <Input
                                                    id="bank-title"
                                                    name="title"
                                                    required
                                                    maxLength={200}
                                                />
                                            </Field>
                                        </div>
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            <Plus className="size-4" />
                                            {t('Add bank')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

AssessmentsIndex.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
