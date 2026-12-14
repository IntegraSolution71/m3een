import { usePage } from '@inertiajs/react';

/** A notice set by M3een staff in the platform settings, shown on every page. */
export function PlatformBanner() {
    const { platformBanner } = usePage().props;

    if (!platformBanner) {
        return null;
    }

    return (
        <div
            role="status"
            className="border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
        >
            {platformBanner}
        </div>
    );
}
