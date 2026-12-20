import { Link } from '@inertiajs/react';
import { BookOpenText, Download } from 'lucide-react';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { show } from '@/routes/site/library';

export type LibraryCard = {
    id: string;
    slug: string;
    kind: 'article' | 'resource';
    title: string;
    excerpt: string | null;
    category: string | null;
    published_at: string | null;
    cover_url: string | null;
    files_count: number;
};

/** A library post in a grid: cover, kind, title and excerpt. */
export function LibraryPostCard({ post }: { post: LibraryCard }) {
    const { t, locale } = useTrans();
    const Icon = post.kind === 'resource' ? Download : BookOpenText;

    return (
        <Link
            href={show.url(post.slug)}
            data-test="library-card"
            className="flex h-full flex-col overflow-hidden rounded-2xl border bg-card shadow-xs transition hover:shadow-md"
        >
            {post.cover_url ? (
                <img
                    src={post.cover_url}
                    alt=""
                    loading="lazy"
                    className="aspect-[16/9] w-full object-cover"
                />
            ) : (
                <div className="flex aspect-[16/9] w-full items-center justify-center bg-brand/10 text-brand">
                    <Icon className="size-10" aria-hidden="true" />
                </div>
            )}
            <div className="grid flex-1 content-start gap-2 p-4">
                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                    <span className="inline-flex items-center gap-1 font-medium text-brand">
                        <Icon className="size-3.5" aria-hidden="true" />
                        {post.kind === 'resource'
                            ? t('Resource')
                            : t('Article')}
                    </span>
                    {post.category && <span>· {post.category}</span>}
                    {post.published_at && (
                        <span>· {formatDate(post.published_at, locale)}</span>
                    )}
                </div>
                <h3 className="text-lg leading-snug font-semibold">
                    {post.title}
                </h3>
                {post.excerpt && (
                    <p className="line-clamp-3 text-sm text-muted-foreground">
                        {post.excerpt}
                    </p>
                )}
                {post.files_count > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {t(':count files to download', {
                            count: String(post.files_count),
                        })}
                    </p>
                )}
            </div>
        </Link>
    );
}
