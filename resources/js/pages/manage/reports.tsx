import { Form, Head } from '@inertiajs/react';
import { Cell, Section, Table, localName } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/manage/reports';

type Metrics = Partial<
    Record<
        | 'staff'
        | 'courses'
        | 'published'
        | 'students'
        | 'enrollments'
        | 'completion'
        | 'attendance'
        | 'average_score',
        number | null
    >
>;

type Props = {
    period: { from: string; to: string };
    branches: { id: string; name: Record<string, string> }[];
    rows: Record<string, Metrics>;
    revenue:
        | {
              branch_id: string;
              currency: string;
              orders: number;
              paid: number;
              refunded: number;
              net: number;
          }[]
        | null;
};

/** Learning (and, for finance staff, money) per branch. */
export default function Reports({ period, branches, rows, revenue }: Props) {
    const { t, locale } = useTrans();
    const lines = [
        ...branches.map((b) => ({ id: b.id, name: localName(b.name, locale) })),
        ...('' in rows
            ? [{ id: '', name: t('Academy-wide (no branch)') }]
            : []),
    ];
    const pct = (v: number | null | undefined) =>
        v === null || v === undefined ? '—' : `${v}%`;

    return (
        <>
            <Head title={t('Reports')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Reports')}</h1>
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
                </Form>
                <Section
                    title={t('Learning by branch')}
                    description={t(
                        'New enrollments, completion, attendance and exam scores are for the chosen period; students and courses are as of today.',
                    )}
                >
                    <Table
                        headers={[
                            'Branch',
                            'Staff',
                            'Courses',
                            'Active students',
                            'New enrollments',
                            'Completion',
                            'Attendance',
                            'Average exam score',
                        ]}
                        empty={lines.length === 0}
                    >
                        {lines.map((l) => {
                            const r = rows[l.id] ?? {};

                            return (
                                <tr key={l.id || 'none'} className="border-t">
                                    <Cell>{l.name}</Cell>
                                    <Cell>{r.staff ?? 0}</Cell>
                                    <Cell>
                                        {r.published ?? 0} / {r.courses ?? 0}
                                    </Cell>
                                    <Cell>{r.students ?? 0}</Cell>
                                    <Cell>{r.enrollments ?? 0}</Cell>
                                    <Cell>{pct(r.completion)}</Cell>
                                    <Cell>{pct(r.attendance)}</Cell>
                                    <Cell>{pct(r.average_score)}</Cell>
                                </tr>
                            );
                        })}
                    </Table>
                </Section>
                {revenue && (
                    <Section title={t('Revenue by branch')}>
                        <Table
                            headers={[
                                'Branch',
                                'Paid orders',
                                'Collected',
                                'Refunded',
                                'Net',
                            ]}
                            empty={revenue.length === 0}
                        >
                            {revenue.map((r) => (
                                <tr
                                    key={`${r.branch_id}-${r.currency}`}
                                    className="border-t"
                                >
                                    <Cell>
                                        {lines.find((l) => l.id === r.branch_id)
                                            ?.name ??
                                            t('Academy-wide (no branch)')}
                                    </Cell>
                                    <Cell>{r.orders}</Cell>
                                    <Cell ltr>
                                        {formatPrice(
                                            r.paid,
                                            r.currency,
                                            locale,
                                        )}
                                    </Cell>
                                    <Cell ltr>
                                        {formatPrice(
                                            r.refunded,
                                            r.currency,
                                            locale,
                                        )}
                                    </Cell>
                                    <Cell ltr>
                                        {formatPrice(r.net, r.currency, locale)}
                                    </Cell>
                                </tr>
                            ))}
                        </Table>
                    </Section>
                )}
            </div>
        </>
    );
}

Reports.layout = {
    breadcrumbs: [{ title: 'Reports', href: index() }],
};
