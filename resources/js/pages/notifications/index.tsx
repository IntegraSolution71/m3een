import { Form, Head, Link, router } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import {
    index,
    messaging as saveMessaging,
    open,
    preferences as savePreferences,
    readAll,
} from '@/routes/notifications';

type Props = {
    notifications: {
        id: string;
        type: string;
        data: Record<string, string | number | null>;
        url: string | null;
        read_at: string | null;
        created_at: string;
    }[];
    preferences: {
        email_enabled: boolean;
        email_muted_types: string[];
        sms: boolean;
        whatsapp: boolean;
        phone: string | null;
    };
    channels: ('sms' | 'whatsapp')[];
    types: string[];
};

/** A member's notifications in this academy, and which ones also come by email. */
export default function Notifications({
    notifications,
    preferences,
    channels,
    types,
}: Props) {
    const { t, locale } = useTrans();
    const unread = notifications.some((n) => !n.read_at);
    const values = (n: Props['notifications'][number]) =>
        Object.fromEntries(
            Object.entries(n.data).map(([k, v]) => [k, String(v ?? '')]),
        );

    return (
        <>
            <Head title={t('Notifications')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">
                        {t('Notifications')}
                    </h1>
                    {unread && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    readAll.url(),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <CheckCheck className="size-4" />
                            {t('Mark all as read')}
                        </Button>
                    )}
                </div>
                {notifications.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-10 text-center text-muted-foreground">
                        <Bell className="size-10" />
                        <p>{t('Nothing new.')}</p>
                    </div>
                ) : (
                    <ul className="grid gap-2">
                        {notifications.map((n) => (
                            <li key={n.id}>
                                <Link
                                    href={open(n.id)}
                                    className={`grid gap-0.5 rounded-xl border p-3 text-sm hover:border-[var(--brand-primary)] ${n.read_at ? 'bg-card' : 'border-[var(--brand-primary)] bg-muted'}`}
                                    data-test="notification"
                                >
                                    <span className="font-medium">
                                        {t(
                                            `notification.${n.type}.title`,
                                            values(n),
                                        )}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {t(
                                            `notification.${n.type}.body`,
                                            values(n),
                                        )}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {formatDateTime(n.created_at, locale)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Email')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...savePreferences.form()}
                            options={{ preserveScroll: true }}
                            transform={(data) => ({
                                email_enabled: data.email_enabled === '1',
                                email_muted_types: types.filter(
                                    (type) => data[`send_${type}`] !== '1',
                                ),
                            })}
                            className="grid gap-3 text-sm"
                        >
                            {({ processing }) => (
                                <>
                                    <label className="flex items-center gap-2 font-medium">
                                        <input
                                            type="checkbox"
                                            name="email_enabled"
                                            value="1"
                                            defaultChecked={
                                                preferences.email_enabled
                                            }
                                        />
                                        {t(
                                            'Also send me notifications by email',
                                        )}
                                    </label>
                                    <div className="grid gap-1 ps-6 sm:grid-cols-2">
                                        {types.map((type) => (
                                            <label
                                                key={type}
                                                className="flex items-center gap-2"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name={`send_${type}`}
                                                    value="1"
                                                    defaultChecked={
                                                        !preferences.email_muted_types.includes(
                                                            type,
                                                        )
                                                    }
                                                />
                                                {t(`notification.${type}.kind`)}
                                            </label>
                                        ))}
                                    </div>
                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Save')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                {channels.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('SMS and WhatsApp')}</CardTitle>
                            <CardDescription>
                                {t(
                                    'Get live session reminders, results and payment notices on your phone. Off until you turn it on; you can turn it off here at any time. The kinds you turned off for email are not sent here either.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...saveMessaging.form()}
                                options={{ preserveScroll: true }}
                                transform={(data) => ({
                                    phone: data.phone,
                                    sms: data.sms === '1',
                                    whatsapp: data.whatsapp === '1',
                                })}
                                className="grid max-w-md gap-3 text-sm"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <label className="grid gap-1">
                                            <span className="font-medium">
                                                {t('Mobile number')}
                                            </span>
                                            <Input
                                                name="phone"
                                                type="tel"
                                                dir="ltr"
                                                autoComplete="tel"
                                                placeholder="+201001234567"
                                                defaultValue={
                                                    preferences.phone ?? ''
                                                }
                                            />
                                            <InputError
                                                message={errors.phone}
                                            />
                                        </label>
                                        {channels.includes('sms') && (
                                            <label className="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    name="sms"
                                                    value="1"
                                                    defaultChecked={
                                                        preferences.sms
                                                    }
                                                />
                                                {t('Send me SMS messages')}
                                            </label>
                                        )}
                                        {channels.includes('whatsapp') && (
                                            <label className="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    name="whatsapp"
                                                    value="1"
                                                    defaultChecked={
                                                        preferences.whatsapp
                                                    }
                                                />
                                                {t('Send me WhatsApp messages')}
                                            </label>
                                        )}
                                        <div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Save')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [{ title: 'Notifications', href: index() }],
};
