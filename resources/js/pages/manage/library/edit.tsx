import { Form, Head, Link, router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { FilePicker } from '@/components/file-picker';
import { StatusNote } from '@/components/people/status-note';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { cover, destroy, index, update } from '@/routes/manage/library';
import {
    destroy as removeFile,
    store as addFile,
} from '@/routes/manage/library/files';
import { show as viewPost } from '@/routes/site/library';

type Props = {
    post: {
        id: string;
        kind: 'article' | 'resource';
        slug: string;
        title: string;
        excerpt: string | null;
        body: string | null;
        category: string | null;
        files_for: 'everyone' | 'members';
        status: 'draft' | 'published';
        cover_url: string | null;
        published_at: string | null;
    };
    files: {
        id: string;
        title: string;
        name: string | null;
        size_bytes: number;
        downloads: number;
    }[];
    categories: string[];
    limits: { fileKb: number; coverKb: number; mimes: string[] };
};

const STATUSES = {
    'post-created': 'Post created. Write it, then publish.',
    'post-saved': 'Saved.',
    'cover-uploaded': 'Cover image saved.',
    'file-added': 'File added.',
    'file-removed': 'File removed.',
};

/** Writing one library post: text, settings, cover and downloads. */
export default function EditLibraryPost({
    post,
    files,
    categories,
    limits,
}: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={post.title} />
            <div className="grid max-w-5xl gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href={index.url()}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        {t('Library')}
                    </Link>
                    {post.status === 'published' && (
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="ms-auto"
                        >
                            <a
                                href={viewPost.url(post.slug)}
                                target="_blank"
                                rel="noopener"
                            >
                                {t('View on the site')}
                            </a>
                        </Button>
                    )}
                </div>
                <StatusNote messages={STATUSES} />
                <div className="grid gap-4 lg:grid-cols-[1fr_20rem]">
                    <Card>
                        <CardContent>
                            <Form
                                {...update.form(post.id)}
                                options={{ preserveScroll: true }}
                                className="grid gap-4"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="title"
                                            label={t('Title')}
                                            error={errors.title}
                                        >
                                            <Input
                                                id="title"
                                                name="title"
                                                required
                                                maxLength={200}
                                                defaultValue={post.title}
                                            />
                                        </Field>
                                        <Field
                                            id="excerpt"
                                            label={t('Short summary')}
                                            hint={t(
                                                'Shown on the library card and in search results.',
                                            )}
                                            error={errors.excerpt}
                                        >
                                            <textarea
                                                id="excerpt"
                                                name="excerpt"
                                                maxLength={400}
                                                rows={2}
                                                defaultValue={
                                                    post.excerpt ?? ''
                                                }
                                                className={textareaClass}
                                            />
                                        </Field>
                                        <Field
                                            id="body"
                                            label={t('Text')}
                                            hint={t(
                                                'Plain text. Leave an empty line between paragraphs.',
                                            )}
                                            error={errors.body}
                                        >
                                            <textarea
                                                id="body"
                                                name="body"
                                                maxLength={50000}
                                                rows={14}
                                                defaultValue={post.body ?? ''}
                                                className={textareaClass}
                                            />
                                        </Field>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <Field
                                                id="kind"
                                                label={t('Type')}
                                                error={errors.kind}
                                            >
                                                <select
                                                    id="kind"
                                                    name="kind"
                                                    defaultValue={post.kind}
                                                    className={selectClass}
                                                >
                                                    <option value="article">
                                                        {t('Article')}
                                                    </option>
                                                    <option value="resource">
                                                        {t('Resource')}
                                                    </option>
                                                </select>
                                            </Field>
                                            <Field
                                                id="category"
                                                label={t('Category (optional)')}
                                                error={errors.category}
                                            >
                                                <Input
                                                    id="category"
                                                    name="category"
                                                    maxLength={60}
                                                    list="library-categories"
                                                    defaultValue={
                                                        post.category ?? ''
                                                    }
                                                />
                                                <datalist id="library-categories">
                                                    {categories.map((c) => (
                                                        <option
                                                            key={c}
                                                            value={c}
                                                        />
                                                    ))}
                                                </datalist>
                                            </Field>
                                            <Field
                                                id="slug"
                                                label={t('Address')}
                                                hint={t(
                                                    'Letters, numbers and dashes.',
                                                )}
                                                error={errors.slug}
                                            >
                                                <Input
                                                    id="slug"
                                                    name="slug"
                                                    required
                                                    dir="ltr"
                                                    maxLength={120}
                                                    defaultValue={post.slug}
                                                />
                                            </Field>
                                            <Field
                                                id="files_for"
                                                label={t('Who can download')}
                                                error={errors.files_for}
                                            >
                                                <select
                                                    id="files_for"
                                                    name="files_for"
                                                    defaultValue={
                                                        post.files_for
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="everyone">
                                                        {t('Everyone')}
                                                    </option>
                                                    <option value="members">
                                                        {t(
                                                            'Signed-in members only',
                                                        )}
                                                    </option>
                                                </select>
                                            </Field>
                                            <Field
                                                id="status"
                                                label={t('Status')}
                                                error={errors.status}
                                            >
                                                <select
                                                    id="status"
                                                    name="status"
                                                    defaultValue={post.status}
                                                    className={selectClass}
                                                    data-test="library-status"
                                                >
                                                    <option value="draft">
                                                        {t('Draft')}
                                                    </option>
                                                    <option value="published">
                                                        {t('Published')}
                                                    </option>
                                                </select>
                                            </Field>
                                        </div>
                                        <div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                data-test="library-save"
                                            >
                                                {t('Save')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Cover image')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                {post.cover_url && (
                                    <img
                                        src={post.cover_url}
                                        alt=""
                                        className="aspect-[16/9] w-full rounded-lg object-cover"
                                    />
                                )}
                                <Form
                                    {...cover.form(post.id)}
                                    resetOnSuccess
                                    options={{ preserveScroll: true }}
                                    className="grid gap-2"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <Field
                                                id="cover"
                                                label={t('Image')}
                                                hint={t(
                                                    'PNG, JPG or WebP, up to :size KB.',
                                                    {
                                                        size: String(
                                                            limits.coverKb,
                                                        ),
                                                    },
                                                )}
                                                error={errors.file}
                                            >
                                                <FilePicker
                                                    id="cover"
                                                    name="file"
                                                    accept="image/png,image/jpeg,image/webp"
                                                    required
                                                />
                                            </Field>
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                {t('Upload')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Downloads')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                {files.length > 0 && (
                                    <ul className="grid gap-2 text-sm">
                                        {files.map((f) => (
                                            <li
                                                key={f.id}
                                                className="flex items-center gap-2"
                                                data-test="library-file"
                                            >
                                                <span className="min-w-0 flex-1 truncate">
                                                    {f.title}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {t(':count downloads', {
                                                        count: String(
                                                            f.downloads,
                                                        ),
                                                    })}
                                                </span>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t('Remove')}
                                                    onClick={() =>
                                                        router.delete(
                                                            removeFile.url({
                                                                post: post.id,
                                                                file: f.id,
                                                            }),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <Form
                                    {...addFile.form(post.id)}
                                    resetOnSuccess
                                    options={{ preserveScroll: true }}
                                    className="grid gap-2"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <Field
                                                id="file-title"
                                                label={t('Title (optional)')}
                                                error={errors.title}
                                            >
                                                <Input
                                                    id="file-title"
                                                    name="title"
                                                    maxLength={200}
                                                />
                                            </Field>
                                            <Field
                                                id="library-file"
                                                label={t('File')}
                                                hint={t(
                                                    ':types, up to :size MB.',
                                                    {
                                                        types: limits.mimes
                                                            .join(', ')
                                                            .toUpperCase(),
                                                        size: String(
                                                            Math.round(
                                                                limits.fileKb /
                                                                    1024,
                                                            ),
                                                        ),
                                                    },
                                                )}
                                                error={errors.file}
                                            >
                                                <FilePicker
                                                    id="library-file"
                                                    name="file"
                                                    required
                                                />
                                            </Field>
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={processing}
                                                data-test="library-add-file"
                                            >
                                                {t('Add file')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </CardContent>
                        </Card>
                        <Button
                            variant="outline"
                            className="text-destructive"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        t(
                                            'Delete this post and its files? This cannot be undone.',
                                        ),
                                    )
                                ) {
                                    router.delete(destroy.url(post.id));
                                }
                            }}
                        >
                            {t('Delete post')}
                        </Button>
                    </div>
                </div>
            </div>
        </>
    );
}
