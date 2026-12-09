import { Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import { edit, index } from '@/routes/manage/pages';

type Props = {
    slugs: string[];
    locales: string[];
    pages: { slug: string; locale: string; title: string; status: string }[];
};

const languageNames: Record<string, string> = { ar: 'العربية', en: 'English' };

/** The academy's public pages, one version per language. */
export default function Pages({ slugs, locales, pages }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Pages')} />
            <div className="grid gap-4 p-4 md:grid-cols-3">
                {slugs.map((slug) => (
                    <Card key={slug}>
                        <CardHeader>
                            <CardTitle>{t(`page.${slug}`)}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            {locales.map((locale) => {
                                const page = pages.find(
                                    (p) =>
                                        p.slug === slug && p.locale === locale,
                                );

                                return (
                                    <div
                                        key={locale}
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <div className="grid">
                                            <span lang={locale}>
                                                {languageNames[locale] ??
                                                    locale}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {page ? (
                                                    <Badge variant="secondary">
                                                        {t(
                                                            `page_status.${page.status}`,
                                                        )}
                                                    </Badge>
                                                ) : (
                                                    t('Not written yet')
                                                )}
                                            </span>
                                        </div>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link href={edit({ slug, locale })}>
                                                <Pencil className="size-4" />
                                                {t(page ? 'Edit' : 'Write')}
                                            </Link>
                                        </Button>
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>
                ))}
            </div>
        </>
    );
}

Pages.layout = {
    breadcrumbs: [{ title: 'Pages', href: index() }],
};
