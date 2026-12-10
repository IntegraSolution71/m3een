/** Date and time in the viewer's language, e.g. "Mon, 14 Dec, 17:00". */
export function formatDateTime(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

export function formatTime(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

/** An ISO time as a value for <input type="datetime-local"> in the viewer's zone. */
export function toLocalInput(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const d = new Date(iso);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

/** A datetime-local value (viewer's zone) as an ISO time in UTC, or null. */
export function fromLocalInput(value: unknown): string | null {
    return typeof value === 'string' && value !== ''
        ? new Date(value).toISOString()
        : null;
}
