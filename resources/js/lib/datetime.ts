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
