import { router, usePage } from '@inertiajs/react';
import { MonitorSmartphone, Stamp, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { selectClass } from '@/components/academy/field';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { update as updateLimit } from '@/routes/manage/students/device-limit';
import { destroy as removeDevice } from '@/routes/manage/students/devices';
import { update as updateWatermark } from '@/routes/manage/students/video-watermark';

export type Device = {
    id: string;
    label: string;
    first_seen_at: string;
    last_seen_at: string;
};

const choices = [1, 2, 3, 4, 5];

/** The academy-wide device limit, on the students list. */
export function DeviceLimitSetting({ limit }: { limit: number | null }) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const [value, setValue] = useState(limit === null ? '' : String(limit));
    const [busy, setBusy] = useState(false);

    return (
        <form
            className="flex flex-wrap items-end gap-2 rounded-xl border p-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                router.put(
                    updateLimit.url(),
                    { device_limit: value === '' ? null : Number(value) },
                    {
                        preserveScroll: true,
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    },
                );
            }}
        >
            <label className="grid gap-1" htmlFor="device_limit">
                <span className="flex items-center gap-2 font-medium">
                    <MonitorSmartphone className="size-4" />
                    {t('Devices per student')}
                </span>
                <span className="text-xs text-muted-foreground">
                    {t(
                        'How many phones or computers each student may use for lessons. Staff can free a device from the student’s page.',
                    )}
                </span>
                <select
                    id="device_limit"
                    className={selectClass}
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                >
                    <option value="">{t('No limit')}</option>
                    {choices.map((n) => (
                        <option key={n} value={String(n)}>
                            {n}
                        </option>
                    ))}
                </select>
            </label>
            <Button size="sm" disabled={busy}>
                {t('Save')}
            </Button>
            {flash.status === 'device-limit-saved' && (
                <span
                    role="status"
                    className="text-green-700 dark:text-green-300"
                >
                    {t('Saved.')}
                </span>
            )}
        </form>
    );
}

/** The moving name-and-e-mail watermark over lesson videos. */
export function VideoWatermarkSetting({ enabled }: { enabled: boolean }) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const [busy, setBusy] = useState(false);

    return (
        <div className="flex flex-wrap items-end gap-2 rounded-xl border p-3 text-sm">
            <div className="grid flex-1 gap-1">
                <span className="flex items-center gap-2 font-medium">
                    <Stamp className="size-4" />
                    {t('Name on videos')}
                </span>
                <span className="text-xs text-muted-foreground">
                    {t(
                        'Shows each student’s name and e-mail moving over lesson videos, so a screen recording shows who made it.',
                    )}
                </span>
            </div>
            <Button
                size="sm"
                variant={enabled ? 'outline' : 'default'}
                disabled={busy}
                onClick={() =>
                    router.put(
                        updateWatermark.url(),
                        { video_watermark: !enabled },
                        {
                            preserveScroll: true,
                            onStart: () => setBusy(true),
                            onFinish: () => setBusy(false),
                        },
                    )
                }
            >
                {enabled ? t('Turn off') : t('Turn on')}
            </Button>
            {flash.status === 'video-watermark-saved' && (
                <span
                    role="status"
                    className="text-green-700 dark:text-green-300"
                >
                    {enabled ? t('On.') : t('Off.')}
                </span>
            )}
        </div>
    );
}

/** A student's devices, on their page in the management area. */
export function StudentDevices({
    studentId,
    devices,
    limit,
    canManage,
}: {
    studentId: string;
    devices: Device[];
    limit: number | null;
    canManage: boolean;
}) {
    const { t, locale } = useTrans();

    return (
        <div className="grid gap-2 text-sm" data-test="student-devices">
            <p className="text-muted-foreground">
                {limit === null
                    ? t('This academy has no device limit.')
                    : t(':used of :limit devices used.', {
                          used: String(devices.length),
                          limit: String(limit),
                      })}
            </p>
            {devices.length === 0 ? (
                <p className="text-muted-foreground">
                    {t('No devices recorded yet.')}
                </p>
            ) : (
                devices.map((d) => (
                    <div
                        key={d.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-2"
                    >
                        <span className="grid">
                            <span className="font-medium">{d.label}</span>
                            <span className="text-xs text-muted-foreground">
                                {t('First used :first · last used :last', {
                                    first: formatDate(d.first_seen_at, locale),
                                    last: formatDate(d.last_seen_at, locale),
                                })}
                            </span>
                        </span>
                        {canManage && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.delete(
                                        removeDevice.url({
                                            student: studentId,
                                            device: d.id,
                                        }),
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                                {t('Remove device')}
                            </Button>
                        )}
                    </div>
                ))
            )}
        </div>
    );
}
