import { Head } from '@inertiajs/react';
import { PeriodPicker } from '@/components/payments/period-picker';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { myEarnings } from '@/routes';

type Props = {
    period: { from: string; to: string };
    lines: {
        course_id: string;
        course: string;
        currency: string;
        percent: number;
        sold: number;
        basis: number;
        earned: number;
    }[];
    totals: { currency: string; basis: number; earned: number }[];
    shares: { course: string; percent: number }[];
};

/** A teacher's own share of course sales. */
export default function MyEarnings({ period, lines, totals, shares }: Props) {
    const { t, locale } = useTrans();
    const money = (minor: number, currency: string) =>
        formatPrice(minor, currency, locale);

    return (
        <>
            <Head title={t('My earnings')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">
                        {t('My earnings')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            "Your share of your courses' sales, as the academy set it. The academy pays you directly.",
                        )}
                    </p>
                </div>
                <PeriodPicker url={myEarnings.url()} period={period} />
                <div className="grid gap-3 sm:grid-cols-2">
                    {totals.length === 0 ? (
                        <Card>
                            <CardContent className="text-sm text-muted-foreground">
                                {t('No sales in this period.')}
                            </CardContent>
                        </Card>
                    ) : (
                        totals.map((total) => (
                            <Card
                                key={total.currency}
                                data-test="my-earnings-total"
                            >
                                <CardContent className="grid gap-1">
                                    <span className="text-sm text-muted-foreground">
                                        {t('Earned')}
                                    </span>
                                    <span className="text-2xl font-semibold">
                                        {money(total.earned, total.currency)}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {t('From :amount net sales', {
                                            amount: money(
                                                total.basis,
                                                total.currency,
                                            ),
                                        })}
                                    </span>
                                </CardContent>
                            </Card>
                        ))
                    )}
                </div>
                {lines.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('By course')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="grid gap-2 text-sm">
                                {lines.map((l) => (
                                    <li
                                        key={`${l.course_id}-${l.currency}`}
                                        className="flex flex-wrap items-center gap-2 border-t pt-2"
                                    >
                                        <span className="flex-1">
                                            {l.course}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {t(':count sold', {
                                                count: String(l.sold),
                                            })}{' '}
                                            · {l.percent}%
                                        </span>
                                        <span className="font-semibold">
                                            {money(l.earned, l.currency)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>{t('My shares')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul className="grid gap-1 text-sm">
                            {shares.map((s) => (
                                <li key={s.course} className="flex gap-2">
                                    <span className="flex-1">{s.course}</span>
                                    <span dir="ltr">{s.percent}%</span>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
