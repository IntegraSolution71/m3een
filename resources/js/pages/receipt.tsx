import { Head, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Fragment } from 'react';
import { BrandStyle } from '@/components/academy/brand-style';
import { providerNames } from '@/components/payments/order-status';
import { Button } from '@/components/ui/button';
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';

type Props = {
    receipt: {
        number: string;
        status: string;
        paid_at: string | null;
        academy: {
            name: string;
            url: string;
            email: string | null;
            phone: string | null;
            address: string | null;
        };
        student: { name: string; email: string } | null;
        paid_by: string | null;
        items: {
            title: string;
            type: string;
            quantity: number;
            unit_price_minor: number;
            total_minor: number;
        }[];
        subtotal_minor: number;
        discount_minor: number;
        total_minor: number;
        paid_minor: number;
        refunded_minor: number;
        currency: string;
        provider: string;
        payment_method: string | null;
        reference: string | null;
        refunds: { amount_minor: number; completed_at: string | null }[];
    };
};

/**
 * A payment receipt for one paid order, ready to print or save as PDF
 * from the browser. Shown to the student, the parent who paid, and staff.
 */
export default function ReceiptPage({ receipt: r }: Props) {
    const { t, locale } = useTrans();
    const { brand } = usePage().props as {
        brand?: { logoUrl?: string | null };
    };
    const money = (minor: number) => formatPrice(minor, r.currency, locale);

    return (
        <>
            <Head title={t('Receipt :number', { number: r.number })}>
                <meta name="robots" content="noindex" />
            </Head>
            <BrandStyle />
            <div className="min-h-screen bg-muted/40 p-4 print:bg-white print:p-0">
                <div className="mx-auto mb-4 flex max-w-3xl justify-end gap-2 print:hidden">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => history.back()}
                    >
                        {t('Back')}
                    </Button>
                    <Button size="sm" onClick={() => window.print()}>
                        <Printer className="size-4" />
                        {t('Print or save as PDF')}
                    </Button>
                </div>
                <article
                    className="mx-auto grid max-w-3xl gap-6 rounded-lg border bg-white p-8 text-sm text-gray-900 shadow-sm print:border-0 print:shadow-none"
                    data-test="receipt"
                >
                    <header className="flex flex-wrap items-start justify-between gap-4 border-b pb-4">
                        <div className="grid gap-1">
                            {brand?.logoUrl ? (
                                <img
                                    src={brand.logoUrl}
                                    alt={r.academy.name}
                                    className="h-12 w-auto object-contain"
                                />
                            ) : (
                                <span
                                    className="text-xl font-semibold"
                                    style={{
                                        color: 'var(--brand-primary, #111827)',
                                    }}
                                >
                                    {r.academy.name}
                                </span>
                            )}
                            {brand?.logoUrl && (
                                <span className="font-medium">
                                    {r.academy.name}
                                </span>
                            )}
                            {r.academy.address && (
                                <span className="whitespace-pre-line text-gray-600">
                                    {r.academy.address}
                                </span>
                            )}
                            <span
                                dir="ltr"
                                className="text-start text-gray-600"
                            >
                                {[r.academy.phone, r.academy.email]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                            <span
                                dir="ltr"
                                className="text-start text-gray-600"
                            >
                                {r.academy.url}
                            </span>
                        </div>
                        <div className="grid gap-1 text-end">
                            <h1 className="text-2xl font-semibold">
                                {t('Payment receipt')}
                            </h1>
                            <span>
                                {t('Number')}: <span dir="ltr">{r.number}</span>
                            </span>
                            <span>
                                {t('Paid on')}: {formatDate(r.paid_at, locale)}
                            </span>
                        </div>
                    </header>

                    <section className="grid gap-1">
                        <h2 className="font-semibold">{t('Student')}</h2>
                        <span>{r.student?.name}</span>
                        <span dir="ltr" className="text-start text-gray-600">
                            {r.student?.email}
                        </span>
                        {r.paid_by && (
                            <span className="text-gray-600">
                                {t('Paid by :name', { name: r.paid_by })}
                            </span>
                        )}
                    </section>

                    <table className="w-full border-collapse">
                        <thead>
                            <tr className="border-b text-gray-600">
                                <th className="py-2 text-start font-medium">
                                    {t('Item')}
                                </th>
                                <th className="py-2 text-end font-medium">
                                    {t('Quantity')}
                                </th>
                                <th className="py-2 text-end font-medium">
                                    {t('Amount')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {r.items.map((item, i) => (
                                <tr key={i} className="border-b">
                                    <td className="py-2">{item.title}</td>
                                    <td className="py-2 text-end">
                                        {item.quantity}
                                    </td>
                                    <td className="py-2 text-end">
                                        {money(item.total_minor)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    <dl className="ms-auto grid w-full max-w-xs grid-cols-2 gap-1">
                        <dt className="text-gray-600">{t('Subtotal')}</dt>
                        <dd className="text-end">{money(r.subtotal_minor)}</dd>
                        {r.discount_minor > 0 && (
                            <>
                                <dt className="text-gray-600">
                                    {t('Discount')}
                                </dt>
                                <dd className="text-end">
                                    −{money(r.discount_minor)}
                                </dd>
                            </>
                        )}
                        <dt className="font-semibold">{t('Total paid')}</dt>
                        <dd className="text-end font-semibold">
                            {money(r.paid_minor)}
                        </dd>
                        {r.refunds.map((refund, i) => (
                            <Fragment key={i}>
                                <dt className="text-gray-600">
                                    {t('Refunded on :date', {
                                        date: formatDate(
                                            refund.completed_at,
                                            locale,
                                        ),
                                    })}
                                </dt>
                                <dd className="text-end">
                                    −{money(refund.amount_minor)}
                                </dd>
                            </Fragment>
                        ))}
                        {r.refunded_minor > 0 && (
                            <>
                                <dt className="font-semibold">
                                    {t('Net paid')}
                                </dt>
                                <dd className="text-end font-semibold">
                                    {money(r.paid_minor - r.refunded_minor)}
                                </dd>
                            </>
                        )}
                    </dl>

                    <section className="grid gap-1 border-t pt-4 text-gray-600">
                        <span>
                            {t('Paid with')}:{' '}
                            {t(providerNames[r.provider] ?? r.provider)}
                            {r.payment_method && ` (${r.payment_method})`}
                        </span>
                        {r.reference && (
                            <span>
                                {t('Payment reference')}:{' '}
                                <span dir="ltr">{r.reference}</span>
                            </span>
                        )}
                        <span className="text-xs">
                            {t('This is a payment receipt, not a tax invoice.')}
                        </span>
                    </section>
                </article>
            </div>
        </>
    );
}
