import { Head, Link } from '@inertiajs/react';
import { MonitorSmartphone } from 'lucide-react';
import type { Device } from '@/components/people/devices';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index as learn } from '@/routes/learn';

type Props = {
    course: { id: string; title: string; slug: string };
    limit: number | null;
    devices: Device[];
};

/**
 * Shown instead of a lesson when the student opens it on one device more
 * than the academy allows.
 */
export default function DeviceLimit({ course, limit, devices }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Device limit reached')} />
            <div className="grid max-w-2xl gap-4 p-4">
                <Card data-test="device-limit">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <MonitorSmartphone className="size-5" />
                            {t('Device limit reached')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 text-sm">
                        <p>
                            {t(
                                'This academy allows :limit devices per student, and your account already uses them. To watch :course here, ask the academy to remove one of your devices.',
                                {
                                    limit: String(limit ?? devices.length),
                                    course: course.title,
                                },
                            )}
                        </p>
                        <div className="grid gap-2">
                            <span className="font-medium">
                                {t('Your devices')}
                            </span>
                            {devices.map((d) => (
                                <div
                                    key={d.id}
                                    className="flex flex-wrap justify-between gap-2 rounded-md border p-2"
                                >
                                    <span>{d.label}</span>
                                    <span className="text-muted-foreground">
                                        {t('Last used :date', {
                                            date: formatDate(
                                                d.last_seen_at,
                                                locale,
                                            ),
                                        })}
                                    </span>
                                </div>
                            ))}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t(
                                'Clearing your browser data or using a private window counts as a new device.',
                            )}
                        </p>
                        <Button
                            asChild
                            variant="outline"
                            className="justify-self-start"
                        >
                            <Link href={learn()}>{t('My courses')}</Link>
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
