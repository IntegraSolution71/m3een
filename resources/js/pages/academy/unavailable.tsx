import { Head, usePage } from '@inertiajs/react';
import { useTrans } from '@/lib/i18n';

/** Shown on a suspended or cancelled academy. Its data is kept. */
export default function Unavailable({ status }: { status: string }) {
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
        </>
    );
}

Unavailable.layout = {
    title: 'Academy unavailable',
    description: '',
};
