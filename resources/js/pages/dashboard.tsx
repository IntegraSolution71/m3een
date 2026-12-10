import { Head, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import { dashboard } from '@/routes';

/**
 * Academy dashboard (an academy's own host). Shows the person's roles in
 * this academy; course, student and payment widgets arrive with P4 and P5.
 */
export default function Dashboard({
    memberSince,
}: {
    memberSince: string | null;
}) {
    const { t } = useTrans();
    const { academy, auth } = usePage().props;

    return (
        <>
            <Head title={t('Dashboard')} />
            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-2xl font-semibold">{academy?.name}</h1>
                <div className="grid gap-4 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {t('Your roles in this academy')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-wrap gap-2">
                            {(auth.membership?.roles ?? []).map((role) => (
                                <Badge key={role} data-test="role">
                                    {t(`role.${role}`)}
                                </Badge>
                            ))}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Academy')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-1 text-sm text-muted-foreground">
                            <span>{academy && t(`type.${academy.type}`)}</span>
                            <span>
                                {academy && t(`status.${academy.status}`)}
                            </span>
                            {memberSince && (
                                <span>
                                    {t('Member since :date', {
                                        date: memberSince,
                                    })}
                                </span>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
