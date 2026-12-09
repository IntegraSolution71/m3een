import { Head, Link, usePage } from '@inertiajs/react';
import { BookOpen, FileText, Globe, Mail, Palette } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { edit as branding } from '@/routes/manage/branding';
import { index as domains } from '@/routes/manage/domains';
import { edit as email } from '@/routes/manage/email';
import { index as pages } from '@/routes/manage/pages';
import { courses } from '@/routes/site';

/**
 * Academy dashboard (an academy's own host), in the academy's brand. Staff
 * who can set the academy up get shortcuts; everyone sees "my learning".
 * Course, student and payment widgets arrive with P4 and P5.
 */
export default function Dashboard({
    memberSince,
}: {
    memberSince: string | null;
}) {
    const { t } = useTrans();
    const { academy, auth } = usePage().props;
    const permissions = auth.membership?.permissions ?? [];
    const setup = [
        permissions.includes('settings.manage') && {
            label: 'Branding',
            href: branding(),
            icon: Palette,
        },
        permissions.includes('settings.manage') && {
            label: 'Pages',
            href: pages(),
            icon: FileText,
        },
        permissions.includes('domains.manage') && {
            label: 'Domains',
            href: domains(),
            icon: Globe,
        },
        permissions.includes('domains.manage') && {
            label: 'Email',
            href: email(),
            icon: Mail,
        },
    ].filter((item) => item !== false);

    return (
        <>
            <Head title={t('Dashboard')} />
            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-2xl font-semibold">{academy?.name}</h1>
                <div className="grid gap-4 md:grid-cols-2">
                    {setup.length > 0 && (
                        <Card className="md:col-span-2" data-test="setup">
                            <CardHeader>
                                <CardTitle>
                                    {t('Set up your academy')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-wrap gap-2">
                                {setup.map((item) => (
                                    <Button
                                        key={item.label}
                                        asChild
                                        variant="outline"
                                    >
                                        <Link href={item.href}>
                                            <item.icon className="size-4" />
                                            {t(item.label)}
                                        </Link>
                                    </Button>
                                ))}
                            </CardContent>
                        </Card>
                    )}
                    <Card className="md:col-span-2">
                        <CardHeader>
                            <CardTitle>{t('My learning')}</CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-col items-start gap-3 text-sm text-muted-foreground">
                            <p>
                                {t('You are not enrolled in any course yet.')}
                            </p>
                            <Button asChild>
                                <Link href={courses()}>
                                    <BookOpen className="size-4" />
                                    {t('Browse courses')}
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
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
