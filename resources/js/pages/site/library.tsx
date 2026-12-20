import { Link, router } from '@inertiajs/react';
import { Library } from 'lucide-react';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type { LibraryCard } from '@/components/library/post-card';
import { LibraryPostCard } from '@/components/library/post-card';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { library } from '@/routes/site';

type Props = {
    posts: {
        data: LibraryCard[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    categories: string[];
    filters: {
        kind: 'article' | 'resource' | null;
        category: string | null;
        q: string;
    };
};

/** The academy's library: articles and resources to download. */
export default function SiteLibrary({ posts, categories, filters }: Props) {
    const { t } = useTrans();
    const go = (next: Partial<Props['filters']>) => {
        const query = { ...filters, ...next };
        router.get(
            library.url(),
            Object.fromEntries(
                Object.entries(query).filter(([, v]) => v !== null && v !== ''),
            ),
            { preserveScroll: true, preserveState: true },
        );
    };
    const kinds = [
        [null, t('Everything')],
        ['article', t('Articles')],
        ['resource', t('Resources')],
    ] as const;

    return (
        <>
            <SiteMeta title={t('Library')} />
            <section className="border-b bg-card">
                <div className="site-container grid gap-2 py-8 md:py-10">
                    <h1
                        data-brand-heading=""
                        className="text-3xl font-bold text-brand md:text-4xl"
                    >
                        {t('Library')}
                    </h1>
                    <p className="text-muted-foreground">
                        {t('Articles, guides and files from the academy.')}
                    </p>
                </div>
            </section>
            <section className="site-container site-section grid gap-6">
                <div className="flex flex-wrap items-center gap-2">
                    {kinds.map(([value, label]) => (
                        <Button
                            key={label}
                            size="sm"
                            variant={
                                filters.kind === value ? 'default' : 'outline'
                            }
                            onClick={() => go({ kind: value })}
                        >
                            {label}
                        </Button>
                    ))}
                    {categories.length > 0 && (
                        <select
                            aria-label={t('Category')}
                            value={filters.category ?? ''}
                            onChange={(e) =>
                                go({ category: e.target.value || null })
                            }
                            className="h-9 rounded-lg border bg-card px-3 text-sm"
                        >
                            <option value="">{t('All categories')}</option>
                            {categories.map((c) => (
                                <option key={c} value={c}>
                                    {c}
                                </option>
                            ))}
                        </select>
                    )}
                    <form
                        className="ms-auto w-full sm:w-64"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const q = new FormData(e.currentTarget).get('q');
                            go({ q: typeof q === 'string' ? q : '' });
                        }}
                    >
                        <Input
                            type="search"
                            name="q"
                            defaultValue={filters.q}
                            placeholder={t('Search the library')}
                            aria-label={t('Search the library')}
                        />
                    </form>
                </div>
                {posts.data.length === 0 ? (
                    <EmptyState icon={Library} title={t('Nothing here yet.')} />
                ) : (
                    <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {posts.data.map((post) => (
                            <li key={post.id}>
                                <LibraryPostCard post={post} />
                            </li>
                        ))}
                    </ul>
                )}
                {(posts.prev_page_url || posts.next_page_url) && (
                    <nav className="flex justify-between gap-2">
                        {posts.prev_page_url ? (
                            <Button asChild variant="outline" size="sm">
                                <Link href={posts.prev_page_url}>
                                    {t('Previous')}
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        {posts.next_page_url && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={posts.next_page_url}>
                                    {t('Next')}
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </section>
        </>
    );
}
