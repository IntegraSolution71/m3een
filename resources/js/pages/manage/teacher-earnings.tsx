import { Form, Head } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { StatusNote } from '@/components/people/status-note';
import { PeriodPicker } from '@/components/payments/period-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { csv, index } from '@/routes/manage/teacher-earnings';
import { update as updateShare } from '@/routes/manage/teacher-earnings/shares';

type Line = {
    course_id: string;
    course: string;
    currency: string;
    percent: number;
    sold: number;
    basis: number;
    earned: number;
};

type Props = {
    period: { from: string; to: string };
    teachers: {
        membership_id: string;
        name: string;
        totals: { currency: string; basis: number; earned: number }[];
        courses: Line[];
    }[];
    shares: {
        id: string;
        course: string;
        teacher: string;
        role: 'lead' | 'assistant';
        percent: number | null;
    }[];
    canExport: boolean;
};

/**
 * What each teacher earns from course sales in a period, and the share
 * set for each teacher on each course.
 */
export default function TeacherEarnings({
    period,
    teachers,
    shares,
    canExport,
}: Props) {
    const { t, locale } = useTrans();
    const money = (minor: number, currency: string) =>
        formatPrice(minor, currency, locale);

    return (
        <>
            <Head title={t('Teacher earnings')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">
                        {t('Teacher earnings')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            "Each teacher's share of course sales: what students paid for the course, less discounts and refunds, before gateway fees. Bundles are not split. M3een does not pay teachers; use this to pay them yourself.",
                        )}
                    </p>
                </div>
                <PeriodPicker url={index.url()} period={period}>
                    {(range) =>
                        canExport && (
                            <Button asChild variant="outline">
                                <a href={csv.url({ query: range })}>
                                    <Download className="size-4" />
                                    {t('Download CSV')}
                                </a>
                            </Button>
                        )
                    }
                </PeriodPicker>

                {teachers.length === 0 ? (
                    <EmptyState
                        title={t(
                            'No earnings in this period. Set teacher shares below.',
                        )}
                    />
                ) : (
                    teachers.map((teacher) => (
                        <Card
                            key={teacher.membership_id}
                            data-test="earnings-teacher"
                        >
                            <CardHeader>
                                <CardTitle className="flex flex-wrap items-center gap-3">
                                    <span>{teacher.name}</span>
                                    {teacher.totals.map((total) => (
                                        <span
                                            key={total.currency}
                                            className="text-base text-brand"
                                        >
                                            {money(
                                                total.earned,
                                                total.currency,
                                            )}
                                        </span>
                                    ))}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground">
                                        <tr className="text-start">
                                            <th className="py-1 text-start font-medium">
                                                {t('Course')}
                                            </th>
                                            <th className="py-1 text-start font-medium">
                                                {t('Share')}
                                            </th>
                                            <th className="py-1 text-start font-medium">
                                                {t('Sold')}
                                            </th>
                                            <th className="py-1 text-start font-medium">
                                                {t('Net sales')}
                                            </th>
                                            <th className="py-1 text-start font-medium">
                                                {t('Earned')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {teacher.courses.map((line) => (
                                            <tr
                                                key={`${line.course_id}-${line.currency}`}
                                                className="border-t"
                                            >
                                                <td className="py-2">
                                                    {line.course}
                                                </td>
                                                <td className="py-2" dir="ltr">
                                                    {line.percent}%
                                                </td>
                                                <td className="py-2">
                                                    {line.sold}
                                                </td>
                                                <td className="py-2">
                                                    {money(
                                                        line.basis,
                                                        line.currency,
                                                    )}
                                                </td>
                                                <td className="py-2 font-semibold">
                                                    {money(
                                                        line.earned,
                                                        line.currency,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    ))
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Teacher shares')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3">
                        <p className="text-sm text-muted-foreground">
                            {t(
                                "The percentage of each course's net sales a teacher earns. Leave it empty for no share. Teachers are added to a course on the course page.",
                            )}
                        </p>
                        <StatusNote messages={{ 'share-saved': 'Saved.' }} />
                        {shares.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No course has teachers yet.')}
                            </p>
                        ) : (
                            <ul className="grid gap-2">
                                {shares.map((s) => (
                                    <li key={s.id} data-test="share-row">
                                        <Form
                                            {...updateShare.form(s.id)}
                                            options={{ preserveScroll: true }}
                                            className="flex flex-wrap items-center gap-2 rounded-lg border p-2"
                                        >
                                            {({ errors, processing }) => (
                                                <>
                                                    <span className="min-w-0 flex-1 text-sm">
                                                        <span className="font-medium">
                                                            {s.teacher}
                                                        </span>
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            · {s.course}
                                                        </span>
                                                    </span>
                                                    <Input
                                                        name="percent"
                                                        type="number"
                                                        min={0.01}
                                                        max={100}
                                                        step={0.01}
                                                        dir="ltr"
                                                        className="w-24"
                                                        aria-label={t(
                                                            'Share (%)',
                                                        )}
                                                        defaultValue={
                                                            s.percent ?? ''
                                                        }
                                                    />
                                                    <span className="text-sm">
                                                        %
                                                    </span>
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={processing}
                                                    >
                                                        {t('Save')}
                                                    </Button>
                                                    {errors.percent && (
                                                        <p className="w-full text-sm text-destructive">
                                                            {errors.percent}
                                                        </p>
                                                    )}
                                                </>
                                            )}
                                        </Form>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
