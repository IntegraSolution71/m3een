import { Head } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/lib/i18n';
import { dashboard } from '@/routes';

type Props = { staffRole: string | null; permissions: string[] };

/** admin.m3een.io. The Super Admin tools arrive in P7. */
export default function AdminDashboard({ staffRole, permissions }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('M3een administration')} />
            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('M3een administration')}
                </h1>
                <p className="text-muted-foreground">
                    {t('Your role')}: {staffRole ? t(`role.${staffRole}`) : '—'}
                </p>
                <div className="flex flex-wrap gap-2" dir="ltr">
                    {permissions.map((p) => (
                        <Badge key={p} variant="outline">
                            {p}
                        </Badge>
                    ))}
                </div>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Plans, academy subscriptions and M3een revenue are in the menu. Tenant management and monitoring are planned for phase 7.',
                    )}
                </p>
            </div>
        </>
    );
}

AdminDashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
