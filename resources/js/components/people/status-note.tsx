import { usePage } from '@inertiajs/react';
import { useTrans } from '@/lib/i18n';

/** Shows a translated confirmation when the last action flashed one of the given statuses. */
export function StatusNote({ messages }: { messages: Record<string, string> }) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const status = flash.status as string | null | undefined;

    if (!status || !messages[status]) {
        return null;
    }

    return (
        <p role="status" className="text-sm text-green-700 dark:text-green-300">
            {t(messages[status])}
        </p>
    );
}
