import { Head, Link, usePage } from '@inertiajs/react';
import { useTrans } from '@/lib/i18n';
import { show as billing } from '@/routes/manage/billing';

/**
 * Shown on a suspended or cancelled academy. Its data is kept. People who
 * may see the academy's plan get a way back to it.
 */
export default function Unavailable({
    status,
    canManageBilling,
}: {
    status: string;
    canManageBilling?: boolean;
}) {
    const { t } = useTrans();
    const { academy } = usePage().props;

    return (
        <>
            <Head title={academy?.name ?? ''} />
            <p
                className="text-center text-muted-foreground"
                data-status={status}
            >
                {t(
                    'This academy is not available right now. Please try again later or contact the academy.',
                )}
            </p>
            {canManageBilling && (
                <p className="text-center text-sm">
                    <Link href={billing.url()} className="underline">
                        {t('Open plan and billing')}
                    </Link>
                </p>
            )}
        </>
    );
}

Unavailable.layout = {
    title: 'Academy unavailable',
    description: '',
};
