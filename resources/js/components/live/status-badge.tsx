import { statusClass } from '@/components/live/types';
import type { LiveStatus } from '@/components/live/types';
import { useTrans } from '@/lib/i18n';

const labels: Record<LiveStatus, string> = {
    scheduled: 'Scheduled',
    live: 'Live now',
    ended: 'Ended',
    cancelled: 'Cancelled',
};

export function LiveStatusBadge({ status }: { status: LiveStatus }) {
    const { t } = useTrans();

    return (
        <span
            className={`rounded-full px-2 py-0.5 text-xs font-medium ${statusClass[status]}`}
        >
            {t(labels[status])}
        </span>
    );
}
