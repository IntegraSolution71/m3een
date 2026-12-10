import { Head, Link } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import type { AssessmentType } from '@/components/exams/types';
import { Badge } from '@/components/ui/badge';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/exams';
import { index as learnIndex } from '@/routes/learn';

type Props = {
    course: { id: string; title: string; slug: string };
    assessments: {
        id: string;
        title: string;
        type: AssessmentType;
        status: string;
        time_limit_minutes: number | null;
        attempts_allowed: number | null;
        pass_percent: number | null;
        opens_at: string | null;
        closes_at: string | null;
        is_open: boolean;
        released: boolean;
        attempts_used: number;
        best_percent: number | null;
    }[];
};

/** A course's exams, for its students. */
export default function ExamsIndex({ course, assessments }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={`${t('Exams')} - ${course.title}`} />
            <div className="grid max-w-3xl gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {course.title} · {t('Exams')}
                </h1>
                {assessments.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t('This course has no exams yet.')}
                    </p>
                ) : (
                    <ul className="grid gap-3">
                        {assessments.map((a) => (
                            <li key={a.id}>
                                <Link
                                    href={show({
                                        course: course.slug,
                                        assessment: a.id,
                                    })}
                                    className="grid gap-2 rounded-xl border p-4 hover:bg-muted/40"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <ClipboardCheck className="size-5" />
                                        <span className="font-medium">
                                            {a.title}
                                        </span>
                                        <Badge variant="secondary">
                                            {t(`assessment_type.${a.type}`)}
                                        </Badge>
                                        {!a.is_open && (
                                            <Badge variant="outline">
                                                {t('Not open now')}
                                            </Badge>
                                        )}
                                        {a.best_percent !== null &&
                                            a.best_percent !== undefined && (
                                                <Badge className="ms-auto">
                                                    {t('Best: :p%', {
                                                        p: a.best_percent,
                                                    })}
                                                </Badge>
                                            )}
                                    </div>
                                    <p className="flex flex-wrap gap-3 text-sm text-muted-foreground">
                                        {a.time_limit_minutes && (
                                            <span>
                                                {t(':m minutes', {
                                                    m: a.time_limit_minutes,
                                                })}
                                            </span>
                                        )}
                                        <span>
                                            {a.attempts_allowed === null
                                                ? t('Unlimited attempts')
                                                : t(
                                                      ':used of :allowed attempts used',
                                                      {
                                                          used: a.attempts_used,
                                                          allowed:
                                                              a.attempts_allowed,
                                                      },
                                                  )}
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
                                    </p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

ExamsIndex.layout = {
    breadcrumbs: [{ title: 'My courses', href: learnIndex() }],
};
