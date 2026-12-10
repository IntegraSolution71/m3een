import { router } from '@inertiajs/react';
import { Loader2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import * as tus from 'tus-js-client';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { refresh, start } from '@/routes/manage/lessons/video';

type Ticket = {
    media_asset_id: string;
    upload: {
        endpoint: string;
        headers: Record<string, string>;
        expires_at: number;
    };
};

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function postJson<T>(url: string, body: object = {}): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return (await response.json()) as T;
}

/**
 * Uploads a lesson video straight from the browser to the video host
 * (Bunny Stream) over TUS, resumable. M3een only signs the upload; the
 * file never passes through M3een's servers.
 */
export function VideoUploader({
    courseId,
    lessonId,
}: {
    courseId: string;
    lessonId: string;
}) {
    const { t } = useTrans();
    const input = useRef<HTMLInputElement>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);

    const upload = async (file: File) => {
        setError(null);
        setProgress(0);

        try {
            const ticket = await postJson<Ticket>(
                start.url({ course: courseId, lesson: lessonId }),
                { title: file.name.replace(/\.[^.]+$/, '') },
            );

            await new Promise<void>((resolve, reject) => {
                const task = new tus.Upload(file, {
                    endpoint: ticket.upload.endpoint,
                    retryDelays: [0, 3000, 5000, 10000, 20000, 60000],
                    headers: ticket.upload.headers,
                    metadata: { filetype: file.type, title: file.name },
                    onError: reject,
                    onProgress: (sent, total) =>
                        setProgress(Math.round((sent / total) * 100)),
                    onSuccess: () => resolve(),
                });

                void task.findPreviousUploads().then((previous) => {
                    if (previous.length > 0) {
                        task.resumeFromPreviousUpload(previous[0]);
                    }

                    task.start();
                });
            });

            await postJson(refresh.url({ course: courseId, lesson: lessonId }));
            router.reload({ only: ['lesson'] });
        } catch {
            setError(t('The upload failed. Please try again.'));
        } finally {
            setProgress(null);
        }
    };

    return (
        <div className="grid gap-2">
            <input
                ref={input}
                type="file"
                accept="video/*"
                className="hidden"
                onChange={(e) => {
                    const file = e.target.files?.[0];

                    if (file) {
                        void upload(file);
                    }
                }}
            />
            <Button
                type="button"
                variant="outline"
                className="w-fit"
                disabled={progress !== null}
                onClick={() => input.current?.click()}
            >
                {progress !== null ? (
                    <Loader2 className="size-4 animate-spin" />
                ) : (
                    <Upload className="size-4" />
                )}
                {progress !== null
                    ? t('Uploading… :percent%', { percent: progress })
                    : t('Upload video')}
            </Button>
            {progress !== null && (
                <div className="h-2 max-w-sm overflow-hidden rounded-full bg-muted">
                    <div
                        className="h-full bg-[var(--brand-primary)] transition-all"
                        style={{ width: `${progress}%` }}
                    />
                </div>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
