import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, ExternalLink, X } from 'lucide-react';
import { useState } from 'react';
import {
    receiptMethodLabels,
    receiptStatusLabels,
} from '@/components/payments/order-status';
import type {
    OrderSummary,
    ReceiptData,
} from '@/components/payments/order-status';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDate, formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { show as showOrder } from '@/routes/manage/orders';
import {
    approve,
    file,
    index,
    reject,
} from '@/routes/manage/payments/receipts';

type Row = ReceiptData & {
    order: OrderSummary & {
        student: { name: string; email: string } | null;
    };
    reviewer: string | null;
    can_review: boolean;
};

type Props = {
    status: ReceiptData['status'] | 'all';
    waiting: number;
    receipts: Row[];
};

const tabs: Props['status'][] = ['submitted', 'approved', 'rejected', 'all'];

/**
 * Transfer receipts (InstaPay, wallets, bank) that students uploaded.
 * Approving one records the payment and enrolls the student.
 */
export default function Receipts({ status, waiting, receipts }: Props) {
    const { t } = useTrans();
    const { flash } = usePage().props;

    return (
        <>
            <Head title={t('Transfer receipts')} />
            <div className="grid gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">
                        {t('Transfer receipts')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Check that the money arrived in your account before you approve. Approving enrolls the student.',
                        )}
                    </p>
                </div>

                <nav className="flex flex-wrap gap-2" aria-label={t('Status')}>
                    {tabs.map((tab) => (
                        <Button
                            key={tab}
                            asChild
                            size="sm"
                            variant={tab === status ? 'default' : 'outline'}
                        >
                            <Link
                                href={index({ query: { status: tab } })}
                                preserveScroll
                            >
                                {tab === 'all'
                                    ? t('All')
                                    : t(receiptStatusLabels[tab])}
                                {tab === 'submitted' &&
                                    waiting > 0 &&
                                    ` (${waiting})`}
                            </Link>
                        </Button>
                    ))}
                </nav>

                {flash.status === 'receipt-approved' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('Payment recorded. The student is enrolled.')}
                    </p>
                )}
                {flash.status === 'receipt-rejected' && (
                    <p
                        role="status"
                        className="rounded-md bg-muted p-3 text-sm"
                    >
                        {t('Receipt rejected. The student was told why.')}
                    </p>
                )}

                {receipts.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('No receipts here.')}
                    </p>
                ) : (
                    <div className="grid gap-3">
                        {receipts.map((r) => (
                            <ReceiptCard key={r.id} receipt={r} />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

function ReceiptCard({ receipt: r }: { receipt: Row }) {
    const { t, locale } = useTrans();
    const [rejecting, setRejecting] = useState(false);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props as { errors?: Record<string, string> };

    return (
        <Card data-test="receipt-row">
            <CardContent className="grid gap-3 text-sm">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="grid gap-1">
                        <span className="font-medium">
                            {r.order.student?.name ?? t('Unknown student')}
                        </span>
                        {r.order.student?.email && (
                            <span
                                dir="ltr"
                                className="text-start text-muted-foreground"
                            >
                                {r.order.student.email}
                            </span>
                        )}
                    </div>
                    <span className="text-lg font-semibold">
                        {formatPrice(
                            r.order.total_minor,
                            r.order.currency,
                            locale,
                        )}
                    </span>
                </div>

                <dl className="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
                    <dt className="text-muted-foreground">{t('Order')}</dt>
                    <dd>
                        <Link
                            href={showOrder(r.order.id)}
                            dir="ltr"
                            className="underline-offset-4 hover:underline"
                        >
                            {r.order.number}
                        </Link>
                    </dd>
                    <dt className="text-muted-foreground">{t('For')}</dt>
                    <dd>{r.order.title}</dd>
                    <dt className="text-muted-foreground">{t('Method')}</dt>
                    <dd>{t(receiptMethodLabels[r.method])}</dd>
                    <dt className="text-muted-foreground">{t('Sent')}</dt>
                    <dd>{formatDate(r.created_at, locale)}</dd>
                    {r.sender_reference && (
                        <>
                            <dt className="text-muted-foreground">
                                {t('Sender / reference')}
                            </dt>
                            <dd dir="ltr" className="text-start">
                                {r.sender_reference}
                            </dd>
                        </>
                    )}
                    <dt className="text-muted-foreground">{t('Status')}</dt>
                    <dd>
                        {t(receiptStatusLabels[r.status])}
                        {r.reviewer && ` · ${r.reviewer}`}
                    </dd>
                </dl>

                {r.note && (
                    <p className="rounded-md bg-muted p-2 whitespace-pre-line">
                        {r.note}
                    </p>
                )}
                {r.rejection_reason && (
                    <p className="text-red-700 dark:text-red-300">
                        {t('Rejected: :reason', {
                            reason: r.rejection_reason,
                        })}
                    </p>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    {r.has_file && (
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={file.url(r.id)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink className="size-4" />
                                {t('Open receipt')}
                            </a>
                        </Button>
                    )}
                    {r.can_review && !rejecting && (
                        <>
                            <Button
                                size="sm"
                                disabled={busy}
                                data-test="approve-receipt"
                                onClick={() =>
                                    router.post(
                                        approve.url(r.id),
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setBusy(true),
                                            onFinish: () => setBusy(false),
                                        },
                                    )
                                }
                            >
                                <Check className="size-4" />
                                {t('Money arrived: approve')}
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setRejecting(true)}
                            >
                                <X className="size-4" />
                                {t('Reject')}
                            </Button>
                        </>
                    )}
                </div>

                {rejecting && (
                    <form
                        className="grid gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(
                                reject.url(r.id),
                                { reason },
                                {
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                    onSuccess: () => setRejecting(false),
                                },
                            );
                        }}
                    >
                        <Input
                            aria-label={t('Why? The student will see this.')}
                            placeholder={t('Why? The student will see this.')}
                            value={reason}
                            minLength={3}
                            maxLength={500}
                            required
                            onChange={(e) => setReason(e.target.value)}
                        />
                        {errors?.reason && (
                            <span className="text-red-700 dark:text-red-300">
                                {errors.reason}
                            </span>
                        )}
                        <div className="flex gap-2">
                            <Button
                                size="sm"
                                variant="destructive"
                                disabled={busy}
                            >
                                {t('Reject receipt')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => setRejecting(false)}
                            >
                                {t('Cancel')}
                            </Button>
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}
