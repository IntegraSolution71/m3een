import { usePage } from '@inertiajs/react';
import type { SiteTemplate } from '@/components/academy/site/types';

/**
 * The academy's website template (Classic, Bold, Minimal, School or
 * Creator). Every public page and the sign-in screens follow it; outside
 * an academy's host it is Classic.
 */
export function useSiteTemplate(): SiteTemplate {
    const { brand } = usePage().props;

    return brand?.template ?? 'classic';
}
