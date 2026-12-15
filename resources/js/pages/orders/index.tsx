import { Head, Link } from '@inertiajs/react';
import { Receipt } from 'lucide-react';
import { OrderStatusBadge } from '@/components/payments/order-status';
import type { OrderSummary } from '@/components/payments/order-status';
import { Card, CardContent } from '@/components/ui/card';
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/orders';

/** A student's own orders in this academy. */
export default function MyOrders({
    orders,
}: {
    orders: (OrderSummary & { for?: string | null })[];
}) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('My orders')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('My orders')}</h1>
                {orders.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('You have no orders yet.')}
                    </p>
                )}
                {orders.map((o) => (
                    <Card key={o.id}>
                        <CardContent className="flex flex-wrap items-center justify-between gap-3">
                            <div className="grid gap-1">
                                <Link
                                    href={show(o.id)}
                                    className="font-medium hover:underline"
                                >
                                    {o.title}
                                </Link>
                                <span className="text-xs text-muted-foreground">
                                    <Receipt className="me-1 inline size-3" />
                                    <span dir="ltr">{o.number}</span> ·{' '}
                                    {formatDate(o.created_at, locale)}
                                    {o.for &&
                                        ` · ${t('For :name', { name: o.for })}`}
                                </span>
                            </div>
                            <div className="flex items-center gap-3">
                                <span className="font-semibold">
                                    {formatPrice(
                                        o.total_minor,
                                        o.currency,
                                        locale,
                                    )}
                                </span>
                                <OrderStatusBadge status={o.status} />
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>
        </>
    );
}
