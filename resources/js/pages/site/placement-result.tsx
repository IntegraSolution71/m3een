import { Link } from '@inertiajs/react';
import { CourseGrid } from '@/components/academy/site/course-grid';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type { CourseCardData } from '@/components/academy/site/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import { register } from '@/routes';
import { show as retake } from '@/routes/placement';
import { courses as allCourses } from '@/routes/site';

type Props = {
    test: { title: string; code: string | null };
    result: {
        percent: number;
        score: number;
        max_score: number;
        taken_at: string;
    };
    band: { label: string; message: string | null } | null;
    courses: CourseCardData[];
    signedIn: boolean;
};

/** A placement test result: score, band and the suggested courses. */
export default function PlacementResult({
    test,
    result,
    band,
    courses,
    signedIn,
}: Props) {
    const { t } = useTrans();

    return (
        <>
            <SiteMeta title={t('Your placement result')} />
            <section className="border-b bg-card">
                <div className="site-container grid gap-4 py-8 md:py-10">
                    <p className="text-sm text-muted-foreground">
                        {test.title}
                    </p>
                    <h1
                        data-brand-heading=""
                        className="text-3xl font-bold text-brand md:text-4xl"
                    >
                        {t('Your placement result')}
                    </h1>
                    <Card className="max-w-xl" data-test="placement-score">
                        <CardContent className="grid gap-2 pt-6">
                            <p className="text-4xl font-bold" dir="ltr">
                                {result.percent}%
                            </p>
                            {band && (
                                <p className="text-xl font-semibold">
                                    {band.label}
                                </p>
                            )}
                            {band?.message && (
                                <p className="whitespace-pre-line text-muted-foreground">
                                    {band.message}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    {!signedIn && (
                        <div className="flex flex-wrap items-center gap-3">
                            <Button asChild>
                                <Link href={register()}>
                                    {t('Create an account to keep this result')}
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>
            </section>
            <div className="site-container grid gap-4 py-8">
                <h2 className="text-2xl font-bold">
                    {t('Courses we suggest for you')}
                </h2>
                {courses.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t('Browse our courses to find the right one.')}{' '}
                        <Link
                            href={allCourses()}
                            className="text-brand underline"
                        >
                            {t('All courses')}
                        </Link>
                    </p>
                ) : (
                    <CourseGrid courses={courses} />
                )}
                {test.code && (
                    <p>
                        <Link
                            href={retake(test.code)}
                            className="text-sm text-muted-foreground underline"
                        >
                            {t('Take the test again')}
                        </Link>
                    </p>
                )}
            </div>
        </>
    );
}
