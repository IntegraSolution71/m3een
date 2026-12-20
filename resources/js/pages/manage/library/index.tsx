import { Form, Head, Link } from '@inertiajs/react';
import { Library } from 'lucide-react';
import { selectClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { edit, store } from '@/routes/manage/library';
import { library } from '@/routes/site';

type Row = {
    id: string;
    slug: string;
    kind: 'article' | 'resource';
    title: string;
    status: 'draft' | 'published';
    category: string | null;
    files_count: number;
    downloads: number;
    published_at: string | null;
    updated_at: string;
};

/** The academy's library posts, newest changes first. */
export default function ManageLibrary({ posts }: { posts: Row[] }) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Library')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <div className="grid gap-1">
                        <h1 className="text-xl font-semibold">
                            {t('Library')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'Articles and downloadable resources on your site. Published posts appear under Library in the site menu.',
                            )}
                        </p>
                    </div>
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="ms-auto"
                    >
                        <a href={library.url()} target="_blank" rel="noopener">
                            {t('View on the site')}
                        </a>
                    </Button>
                </div>
                <Card>
                    <CardContent>
                        <Form
                            {...store.form()}
                            className="flex flex-wrap items-end gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <label className="grid flex-1 gap-1 text-sm">
                                        <span>{t('Title')}</span>
                                        <Input
                                            name="title"
                                            required
                                            maxLength={200}
                                        />
                                        <InputError message={errors.title} />
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        <span>{t('Type')}</span>
                                        <select
                                            name="kind"
                                            defaultValue="article"
                                            className={selectClass}
                                        >
                                            <option value="article">
                                                {t('Article')}
                                            </option>
                                            <option value="resource">
                                                {t('Resource')}
                                            </option>
                                        </select>
                                    </label>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test="library-create"
                                    >
                                        {t('New post')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>
                {posts.length === 0 ? (
                    <EmptyState
                        icon={Library}
                        title={t('No posts yet. Write your first article.')}
                    />
                ) : (
                    <div className="grid gap-3">
                        {posts.map((p) => (
                            <Card key={p.id} data-test="library-row">
                                <CardContent className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={edit.url(p.id)}
                                        className="font-semibold hover:underline"
                                    >
                                        {p.title}
                                    </Link>
                                    <Badge variant="outline">
                                        {p.kind === 'resource'
                                            ? t('Resource')
                                            : t('Article')}
                                    </Badge>
                                    <Badge
                                        variant={
                                            p.status === 'published'
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {p.status === 'published'
                                            ? t('Published')
                                            : t('Draft')}
                                    </Badge>
                                    {p.category && (
                                        <span className="text-sm text-muted-foreground">
                                            {p.category}
                                        </span>
                                    )}
                                    <span className="ms-auto text-xs text-muted-foreground">
                                        {t(
                                            ':files files · :downloads downloads',
                                            {
                                                files: String(p.files_count),
                                                downloads: String(p.downloads),
                                            },
                                        )}{' '}
                                        · {formatDateTime(p.updated_at, locale)}
                                    </span>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
