import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useMainNav } from '@/hooks/use-main-nav';
import { useTrans } from '@/lib/i18n';
import { dashboard } from '@/routes';

type Props = {
    staffRole: string | null;
    permissions: string[];
    stats: {
        academies: number;
        individual: number;
        institutions: number;
        openTickets: number;
        supportAccess: number;
    } | null;
};

/** admin.m3een.io: the Super Admin home, with a tile per section the staff member may open. */
export default function AdminDashboard({
    staffRole,
    permissions,
    stats,
}: Props) {
    const { t } = useTrans();
    const sections = useMainNav().slice(1);

    return (
        <>
            <Head title={t('M3een administration')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {t('M3een administration')}
                </h1>
                <p className="text-muted-foreground">
                    {t('Your role')}: {staffRole ? t(`role.${staffRole}`) : '—'}
                </p>
                {stats && (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        {[
                            ['Academies', stats.academies],
                            ['Individual teachers', stats.individual],
                            ['Institutions', stats.institutions],
                            ['Open tickets', stats.openTickets],
                            ['Support access in force', stats.supportAccess],
                        ].map(([label, value]) => (
                            <Card key={label as string}>
                                <CardHeader className="pb-1">
                                    <CardTitle className="text-sm font-normal text-muted-foreground">
                                        {t(label as string)}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-2xl font-semibold">
                                    {value}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {sections.map((item) => (
                        <Link
                            key={item.title}
                            href={item.href}
                            className="rounded-lg border p-4 hover:bg-muted"
                        >
                            <div className="flex items-center gap-2 font-medium">
                                {item.icon && <item.icon className="size-4" />}
                                {t(item.title)}
                            </div>
                        </Link>
                    ))}
                </div>
                <details className="text-sm">
                    <summary className="cursor-pointer text-muted-foreground">
                        {t('Your permissions')}
                    </summary>
                    <div className="mt-2 flex flex-wrap gap-2" dir="ltr">
                        {permissions.map((p) => (
                            <Badge key={p} variant="outline">
                                {p}
                            </Badge>
                        ))}
                    </div>
                </details>
            </div>
        </>
    );
}

AdminDashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
