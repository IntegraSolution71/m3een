/** Course prices are stored in minor units: the price times 100. */

export function formatPrice(
    minor: number,
    currency: string,
    locale: string,
): string {
    // The server stores price * 100 for every currency; see CourseController::update.
    const amount = minor / 100;

    return new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-US', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export function formatDuration(seconds: number | null | undefined): string {
    if (!seconds) {
        return '';
    }

    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;

    return h > 0
        ? `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
        : `${m}:${String(s).padStart(2, '0')}`;
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export function formatDate(iso: string | null, locale: string): string {
    if (!iso) {
        return '';
    }

    return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
        dateStyle: 'medium',
    }).format(new Date(iso));
}

export type OutlineLesson = {
    id: string;
    title: string;
    type: 'video' | 'text' | 'file' | 'live' | 'quiz' | 'embed';
    is_preview: boolean;
    duration_seconds: number | null;
    status: 'draft' | 'published';
    state: 'available' | 'completed' | 'locked';
    reason: 'enroll' | 'access_ended' | 'drip' | 'sequence' | null;
    available_at: string | null;
    completed: boolean;
};

export type OutlineSection = {
    id: string;
    title: string;
    lessons: OutlineLesson[];
};
