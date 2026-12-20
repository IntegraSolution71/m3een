import { Link } from '@inertiajs/react';
import { Download, Lock } from 'lucide-react';
import { Paragraphs } from '@/components/academy/site/section-link';
import { ShareButtons } from '@/components/academy/site/share-buttons';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type { LibraryCard } from '@/components/library/post-card';
import { LibraryPostCard } from '@/components/library/post-card';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { login } from '@/routes';
import { library } from '@/routes/site';

type Props = {
    post: LibraryCard & {
        body: string | null;
        author: string | null;
        files_for: 'everyone' | 'members';
    };
    files: {
        id: string;
        title: string;
        size_bytes: number;
        extension: string | null;
        url: string | null;
    }[];
    filesLocked: boolean;
    related: LibraryCard[];
};

function size(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** One article or resource from the academy's library. */
export default function SiteLibraryPost({
    post,
    files,
    filesLocked,
    related,
}: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <SiteMeta
                title={post.title}
                description={post.excerpt}
                image={post.cover_url}
                type="article"
            />
            <article className="site-container site-section mx-auto grid max-w-3xl gap-6">
                <div className="grid gap-2">
                    <Link
                        href={library.url()}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        {t('Library')}
                    </Link>
                    <h1
                        data-brand-heading=""
                        className="text-3xl font-bold text-brand md:text-4xl"
                    >
                        {post.title}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {[
                            post.kind === 'resource'
                                ? t('Resource')
                                : t('Article'),
                            post.category,
                            post.author,
                            formatDate(post.published_at, locale),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
                {post.cover_url && (
                    <img
                        src={post.cover_url}
                        alt=""
                        className="aspect-[16/9] w-full rounded-2xl object-cover"
                    />
                )}
                {post.excerpt && (
                    <p className="text-lg text-muted-foreground">
                        {post.excerpt}
                    </p>
                )}
                <div className="grid gap-4 leading-8">
                    <Paragraphs text={post.body} />
                </div>
                <ShareButtons title={post.title} />
                {files.length > 0 && (
                    <section className="grid gap-3 rounded-2xl border bg-card p-4">
                        <h2 className="font-semibold">{t('Downloads')}</h2>
                        {filesLocked && (
                            <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <Lock className="size-4" aria-hidden="true" />
                                {t(
                                    'Sign in as a member of the academy to download these files.',
                                )}
                                <Button asChild size="sm" variant="outline">
                                    <a href={login.url()}>{t('Log in')}</a>
                                </Button>
                            </p>
                        )}
                        <ul className="grid gap-2">
                            {files.map((f) => (
                                <li
                                    key={f.id}
                                    className="flex flex-wrap items-center gap-2 rounded-xl border p-3"
                                >
                                    <span className="font-medium">
                                        {f.title}
                                    </span>
                                    <span
                                        className="text-xs text-muted-foreground"
                                        dir="ltr"
                                    >
                                        {[
                                            f.extension?.toUpperCase(),
                                            size(f.size_bytes),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                    {f.url && (
                                        <Button
                                            asChild
                                            size="sm"
                                            className="ms-auto"
                                        >
                                            <a
                                                href={f.url}
                                                data-test="library-download"
                                            >
                                                <Download
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {t('Download')}
                                            </a>
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </article>
            {related.length > 0 && (
                <section className="site-container site-section grid gap-4">
                    <h2 className="text-xl font-semibold">
                        {t('More from the library')}
                    </h2>
                    <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {related.map((p) => (
                            <li key={p.id}>
                                <LibraryPostCard post={p} />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}
