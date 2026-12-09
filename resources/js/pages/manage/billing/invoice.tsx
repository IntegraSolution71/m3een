import { Head, Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import {
    formatDate,
    invoiceStatusLabels,
    purposeLabels,
} from '@/components/billing/labels';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { show as billingShow } from '@/routes/manage/billing';
import { pay } from '@/routes/manage/billing/invoices';

type Props = {
    invoice: {
        id: string;
        number: string;
        purpose: string;
        status: string;
        total: number;
        currency: string;
        dueAt: string;
        paidAt: string | null;
        issuedAt: string;
        subtotal: number;
        credit: number;
        periodStart: string | null;
        periodEnd: string | null;
        notes: string | null;
        lines: {
            description: string;
            quantity: number;
            unit: number;
            amount: number;
        }[];
        payments: {
            method: string;
            reference: string;
            amount: number;
            currency: string;
            at: string;
        }[];
    };
    billTo: { name: string; address: string };
    canPay: boolean;
    canPayOnline: boolean;
    bankInstructions: string | null;
};

const methodLabels: Record<string, string> = {
    gateway: 'Online payment',
    bank_transfer: 'Bank transfer',
    cash: 'Cash',
};

/** One M3een invoice, printable. Paying online goes through Bedaya's own gateway. */
export default function Invoice({
    invoice,
    billTo,
    canPay,
    canPayOnline,
    bankInstructions,
}: Props) {
    const { t, locale } = useTrans();
    const money = (minor: number) =>
        formatPrice(minor, invoice.currency, locale);

    return (
        <>
            <Head title={`${t('Invoice')} ${invoice.number}`} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2 print:hidden">
                    <Link
                        href={billingShow.url()}
                        className="text-sm underline"
                    >
                        {t('Back to plan and billing')}
                    </Link>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => window.print()}
                    >
                        <Printer className="size-4" />
                        {t('Print')}
                    </Button>
                </div>

                <Card data-test="invoice">
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            {t('Invoice')}{' '}
                            <span dir="ltr">{invoice.number}</span>
                            <Badge
                                variant={
                                    invoice.status === 'open'
                                        ? 'destructive'
                                        : 'secondary'
                                }
                            >
                                {t(
                                    invoiceStatusLabels[invoice.status] ??
                                        invoice.status,
                                )}
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            {t('From M3een (Bedaya) to :name', {
                                name: billTo.name,
                            })}{' '}
                            · <span dir="ltr">{billTo.address}</span>
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 text-sm">
                        <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('For')}
                                </dt>
                                <dd>
                                    {t(
                                        purposeLabels[invoice.purpose] ??
                                            invoice.purpose,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('Issued')}
                                </dt>
                                <dd>{formatDate(invoice.issuedAt, locale)}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('Due')}
                                </dt>
                                <dd>{formatDate(invoice.dueAt, locale)}</dd>
                            </div>
                            {invoice.periodStart && (
                                <div>
                                    <dt className="text-muted-foreground">
                                        {t('Period')}
                                    </dt>
                                    <dd>
                                        {formatDate(
                                            invoice.periodStart,
                                            locale,
                                        )}{' '}
                                        –{' '}
                                        {formatDate(invoice.periodEnd, locale)}
                                    </dd>
                                </div>
                            )}
                        </dl>

                        <table className="w-full">
                            <thead className="text-muted-foreground">
                                <tr>
                                    <th className="p-1 text-start">
                                        {t('Description')}
                                    </th>
                                    <th className="p-1 text-end">
                                        {t('Quantity')}
                                    </th>
                                    <th className="p-1 text-end">
                                        {t('Amount')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {invoice.lines.map((l, n) => (
                                    <tr key={n} className="border-t">
                                        <td className="p-1">{l.description}</td>
                                        <td className="p-1 text-end">
                                            {l.quantity}
                                        </td>
                                        <td className="p-1 text-end" dir="ltr">
                                            {money(l.amount)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                {invoice.credit > 0 && (
                                    <>
                                        <tr className="border-t">
                                            <td className="p-1" colSpan={2}>
                                                {t('Subtotal')}
                                            </td>
                                            <td
                                                className="p-1 text-end"
                                                dir="ltr"
                                            >
                                                {money(invoice.subtotal)}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td className="p-1" colSpan={2}>
                                                {t(
                                                    'Credit for the unused part of your previous plan',
                                                )}
                                            </td>
                                            <td
                                                className="p-1 text-end"
                                                dir="ltr"
                                            >
                                                −{money(invoice.credit)}
                                            </td>
                                        </tr>
                                    </>
                                )}
                                <tr className="border-t font-semibold">
                                    <td className="p-1" colSpan={2}>
                                        {t('Total')}
                                    </td>
                                    <td
                                        className="p-1 text-end"
                                        dir="ltr"
                                        data-test="invoice-total"
                                    >
                                        {money(invoice.total)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>

                        {invoice.notes && (
                            <p className="whitespace-pre-line text-muted-foreground">
                                {invoice.notes}
                            </p>
                        )}

                        {invoice.payments.length > 0 && (
                            <div className="grid gap-1">
                                <h2 className="font-medium">{t('Payments')}</h2>
                                <ul className="grid gap-1">
                                    {invoice.payments.map((p, n) => (
                                        <li
                                            key={n}
                                            className="flex flex-wrap justify-between gap-2"
                                        >
                                            <span>
                                                {t(
                                                    methodLabels[p.method] ??
                                                        p.method,
                                                )}{' '}
                                                · {formatDate(p.at, locale)}
                                            </span>
                                            <span dir="ltr">
                                                {formatPrice(
                                                    p.amount,
                                                    p.currency,
                                                    locale,
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        {canPay && (
                            <div className="grid gap-2 border-t pt-3 print:hidden">
                                {canPayOnline ? (
                                    <Button
                                        className="justify-self-start"
                                        data-test="pay"
                                        onClick={() =>
                                            router.post(pay.url(invoice.id))
                                        }
                                    >
                                        {t('Pay :amount', {
                                            amount: money(invoice.total),
                                        })}
                                    </Button>
                                ) : (
                                    <p className="text-muted-foreground">
                                        {t(
                                            'Online payment is not available yet. Please pay by bank transfer.',
                                        )}
                                    </p>
                                )}
                                {bankInstructions && (
                                    <div className="rounded-md bg-muted p-3">
                                        <p className="font-medium">
                                            {t('Bank transfer')}
                                        </p>
                                        <p className="whitespace-pre-line">
                                            {bankInstructions}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {t(
                                                'Write the invoice number :number in the transfer note.',
                                                { number: invoice.number },
                                            )}
                                        </p>
                                    </div>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Invoice.layout = {
    breadcrumbs: [{ title: 'Plan and billing', href: billingShow() }],
};
