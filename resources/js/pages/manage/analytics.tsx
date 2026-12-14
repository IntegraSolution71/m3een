import { Form, Head } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Cell, Section, Table } from '@/components/admin/ui';
import { DailyBars } from '@/components/analytics/daily-bars';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { exportMethod, index } from '@/routes/manage/analytics';

type Totals = {
    visits: number;
    new_students: number;
    enrollments: number;
    conversion: number | null;
    completion: number | null;
    exam_attempts: number;
    average_score: number | null;
};

type Props = {
    period: { from: string; to: string };
    scope: 'academy' | 'branches';
    totals: Totals;
    sales:
        | {
              currency: string;
              orders: number;
              paid: number;
              refunded: number;
              discounts: number;
              net: number;
          }[]
        | null;
    daily: {
        day: string;
        visits: number;
        enrollments: number;
        orders: number;
    }[];
    courses: {
        id: string;
        title: string;
        visits: number;
        enrollments: number;
        conversion: number | null;
        completion: number | null;
        orders: number | null;
        revenue: number | null;
        currency: string | null;
    }[];
    coupons:
        | {
              id: string;
              code: string;
              currency: string;
              uses: number;
              discount: number;
          }[]
        | null;
    links:
        | {
              id: string;
              name: string;
              slug: string;
              clicks: number;
              orders: number;
              revenue: number | null;
              currency: string | null;
          }[]
        | null;
    canExport: boolean;
};

/** How the academy is doing: visits, students, sales, learning. */
export default function Analytics({
    period,
    scope,
    totals,
    sales,
    daily,
    courses,
    coupons,
    links,
    canExport,
}: Props) {
    const { t, locale } = useTrans();
    const num = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-GB');
    const pct = (v: number | null) => (v === null ? '—' : `${num.format(v)}%`);
    const money = sales !== null;

    const tiles: { label: string; value: string; hint?: string }[] = [
        { label: t('Visits'), value: num.format(totals.visits) },
        { label: t('New students'), value: num.format(totals.new_students) },
        { label: t('New enrollments'), value: num.format(totals.enrollments) },
        {
            label: t('Visit to enrollment'),
            value: pct(totals.conversion),
            hint: t('Enrollments for every 100 visits'),
        },
        { label: t('Completion'), value: pct(totals.completion) },
        {
            label: t('Average exam score'),
            value: pct(totals.average_score),
            hint: t(':count marked attempts', {
                count: num.format(totals.exam_attempts),
            }),
        },
    ];

    return (
        <>
            <Head title={t('Analytics')} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold">
                            {t('Analytics')}
                        </h1>
                        {scope === 'branches' && (
                            <p className="text-sm text-muted-foreground">
                                {t('Figures for your branches only.')}
                            </p>
                        )}
                    </div>
                    <Form
                        {...index.form()}
                        className="flex flex-wrap items-end gap-2"
                    >
                        <Input
                            type="date"
                            name="from"
                            defaultValue={period.from}
                            className="w-44"
                            aria-label={t('From')}
                        />
                        <Input
                            type="date"
                            name="to"
                            defaultValue={period.to}
                            className="w-44"
                            aria-label={t('To')}
                        />
                        <Button type="submit" variant="outline">
                            {t('Show')}
                        </Button>
                        {canExport && (
                            <Button variant="outline" asChild>
                                <a
                                    href={exportMethod.url({
                                        query: {
                                            from: period.from,
                                            to: period.to,
                                        },
                                    })}
                                >
                                    <Download className="size-4" />
                                    {t('Export CSV')}
                                </a>
                            </Button>
                        )}
                    </Form>
                </div>

                <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    {tiles.map((tile) => (
                        <Card key={tile.label} className="py-4">
                            <CardContent className="grid gap-1 px-4">
                                <span className="text-xs text-muted-foreground">
                                    {tile.label}
                                </span>
                                <span className="text-2xl font-semibold tabular-nums">
                                    {tile.value}
                                </span>
                                {tile.hint && (
                                    <span className="text-xs text-muted-foreground">
                                        {tile.hint}
                                    </span>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <Section
                    title={t('Day by day')}
                    description={t(
                        'Visits count views of your home, course and bundle pages, without cookies. Your own staff are not counted.',
                    )}
                >
                    <div
                        className={`grid gap-6 ${money ? 'lg:grid-cols-3' : 'lg:grid-cols-2'}`}
                    >
                        <DailyBars
                            title={t('Visits')}
                            points={daily.map((d) => ({
                                day: d.day,
                                value: d.visits,
                            }))}
                        />
                        <DailyBars
                            title={t('New enrollments')}
                            points={daily.map((d) => ({
                                day: d.day,
                                value: d.enrollments,
                            }))}
                        />
                        {money && (
                            <DailyBars
                                title={t('Paid orders')}
                                points={daily.map((d) => ({
                                    day: d.day,
                                    value: d.orders,
                                }))}
                            />
                        )}
                    </div>
                    <details className="mt-4 text-sm">
                        <summary className="cursor-pointer text-muted-foreground">
                            {t('Show as a table')}
                        </summary>
                        <Table
                            headers={
                                money
                                    ? [
                                          'Day',
                                          'Visits',
                                          'New enrollments',
                                          'Paid orders',
                                      ]
                                    : ['Day', 'Visits', 'New enrollments']
                            }
                        >
                            {daily.map((d) => (
                                <tr key={d.day} className="border-t">
                                    <Cell ltr>{d.day}</Cell>
                                    <Cell>{num.format(d.visits)}</Cell>
                                    <Cell>{num.format(d.enrollments)}</Cell>
                                    {money && (
                                        <Cell>{num.format(d.orders)}</Cell>
                                    )}
                                </tr>
                            ))}
                        </Table>
                    </details>
                </Section>

                {sales && (
                    <Section title={t('Sales')}>
                        <Table
                            headers={[
                                'Currency',
                                'Paid orders',
                                'Collected',
                                'Discounts given',
                                'Refunded',
                                'Net',
                            ]}
                            empty={sales.length === 0}
                        >
                            {sales.map((s) => (
                                <tr key={s.currency} className="border-t">
                                    <Cell ltr>{s.currency}</Cell>
                                    <Cell>{num.format(s.orders)}</Cell>
                                    <Cell ltr>
                                        {formatPrice(
                                            s.paid,
                                            s.currency,
                                            locale,
                                        )}
                                    </Cell>
                                    <Cell ltr>
                                        {formatPrice(
                                            s.discounts,
                                            s.currency,
                                            locale,
                                        )}
                                    </Cell>
                                    <Cell ltr>
                                        {formatPrice(
                                            s.refunded,
                                            s.currency,
                                            locale,
                                        )}
                                    </Cell>
                                    <Cell ltr>
                                        {formatPrice(s.net, s.currency, locale)}
                                    </Cell>
                                </tr>
                            ))}
                        </Table>
                    </Section>
                )}

                <Section
                    title={t('Courses')}
                    description={t(
                        'The 20 courses with the most activity in the period.',
                    )}
                >
                    <Table
                        headers={[
                            'Course',
                            'Visits',
                            'New enrollments',
                            'Visit to enrollment',
                            'Completion',
                            ...(money ? ['Paid orders', 'Net'] : []),
                        ]}
                        empty={courses.length === 0}
                    >
                        {courses.map((c) => (
                            <tr key={c.id} className="border-t">
                                <Cell>{c.title}</Cell>
                                <Cell>{num.format(c.visits)}</Cell>
                                <Cell>{num.format(c.enrollments)}</Cell>
                                <Cell>{pct(c.conversion)}</Cell>
                                <Cell>{pct(c.completion)}</Cell>
                                {money && (
                                    <>
                                        <Cell>{num.format(c.orders ?? 0)}</Cell>
                                        <Cell ltr>
                                            {c.currency
                                                ? formatPrice(
                                                      c.revenue ?? 0,
                                                      c.currency,
                                                      locale,
                                                  )
                                                : '—'}
                                        </Cell>
                                    </>
                                )}
                            </tr>
                        ))}
                    </Table>
                </Section>

                {coupons && (
                    <Section title={t('Coupons used')}>
                        <Table
                            headers={['Code', 'Uses', 'Discount given']}
                            empty={coupons.length === 0}
                        >
                            {coupons.map((c) => (
                                <tr
                                    key={`${c.id}-${c.currency}`}
                                    className="border-t"
                                >
                                    <Cell ltr>{c.code}</Cell>
                                    <Cell>{num.format(c.uses)}</Cell>
                                    <Cell ltr>
                                        {formatPrice(
                                            c.discount,
                                            c.currency,
                                            locale,
                                        )}
                                    </Cell>
                                </tr>
                            ))}
                        </Table>
                    </Section>
                )}

                {links && (
                    <Section
                        title={t('Tracking links')}
                        description={t(
                            'Clicks are counted since the link was made; orders are for the period.',
                        )}
                    >
                        <Table
                            headers={[
                                'Link',
                                'Clicks',
                                'Paid orders',
                                ...(money ? ['Net'] : []),
                            ]}
                            empty={links.length === 0}
                        >
                            {links.map((l) => (
                                <tr
                                    key={`${l.id}-${l.currency ?? ''}`}
                                    className="border-t"
                                >
                                    <Cell>
                                        {l.name}{' '}
                                        <span
                                            dir="ltr"
                                            className="text-xs text-muted-foreground"
                                        >
                                            /go/{l.slug}
                                        </span>
                                    </Cell>
                                    <Cell>{num.format(l.clicks)}</Cell>
                                    <Cell>{num.format(l.orders)}</Cell>
                                    {money && (
                                        <Cell ltr>
                                            {l.currency
                                                ? formatPrice(
                                                      l.revenue ?? 0,
                                                      l.currency,
                                                      locale,
                                                  )
                                                : '—'}
                                        </Cell>
                                    )}
                                </tr>
                            ))}
                        </Table>
                    </Section>
                )}
            </div>
        </>
    );
}

Analytics.layout = {
    breadcrumbs: [{ title: 'Analytics', href: index() }],
};
