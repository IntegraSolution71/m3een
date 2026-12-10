export type LiveStatus = 'scheduled' | 'live' | 'ended' | 'cancelled';

export type LiveRow = {
    id: string;
    title: string;
    course: string | null;
    class: string | null;
    host: string | null;
    starts_at: string;
    duration_minutes: number;
    provider?: 'zoom' | 'link';
    status: LiveStatus;
    started_at?: string | null;
    ended_at?: string | null;
    recording_url: string | null;
    joinable?: boolean;
    opens_at?: string;
};

export const statusClass: Record<LiveStatus, string> = {
    scheduled: 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-200',
    live: 'bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-200',
    ended: 'bg-muted text-muted-foreground',
    cancelled: 'bg-muted text-muted-foreground line-through',
};
