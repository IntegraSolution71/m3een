import { Head, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import type { PageBlock } from '@/components/academy/page-blocks';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { index, update } from '@/routes/manage/pages';

type Props = {
    slug: string;
    locale: string;
    exists: boolean;
    page: { title: string; status: string; blocks: PageBlock[] };
    blockTypes: PageBlock['type'][];
};

type FormData = { title: string; status: string; blocks: PageBlock[] };

const fieldsOf: Record<PageBlock['type'], (keyof PageBlock)[]> = {
    hero: ['heading', 'body', 'cta_label', 'cta_href'],
    cta: ['heading', 'body', 'cta_label', 'cta_href'],
    text: ['heading', 'body'],
    features: ['heading', 'items'],
};

/** Block editor for one page in one language. Content is plain text. */
export default function EditPage({
    slug,
    locale,
    exists,
    page,
    blockTypes,
}: Props) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const form = useForm<FormData>(page);
    const errors = form.errors as Record<string, string>;
    const dir = locale === 'ar' ? 'rtl' : 'ltr';

    const setBlock = (i: number, patch: Partial<PageBlock>) =>
        form.setData(
            'blocks',
            form.data.blocks.map((b, j) => (j === i ? { ...b, ...patch } : b)),
        );

    const move = (i: number, by: number) => {
        const blocks = [...form.data.blocks];
        const [b] = blocks.splice(i, 1);
        blocks.splice(i + by, 0, b);
        form.setData('blocks', blocks);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(update.url({ slug, locale }), { preserveScroll: true });
    };

    return (
        <>
            <Head title={t(`page.${slug}`)} />
            <form onSubmit={submit} className="grid max-w-3xl gap-4 p-4">
                {!exists && (
                    <p className="rounded-md bg-muted p-3 text-sm">
                        {t(
                            'This language has no version yet. The text below is a starting copy; saving creates it.',
                        )}
                    </p>
                )}
                {flash.status === 'page-saved' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('Saved.')}
                    </p>
                )}
                <div className="grid gap-4 md:grid-cols-[1fr_12rem]">
                    <Field
                        id="title"
                        label={t('Page title')}
                        error={errors.title}
                    >
                        <Input
                            id="title"
                            dir={dir}
                            value={form.data.title}
                            maxLength={160}
                            required
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="status"
                        label={t('Status')}
                        error={errors.status}
                    >
                        <select
                            id="status"
                            className={selectClass}
                            value={form.data.status}
                            disabled={slug === 'home'}
                            onChange={(e) =>
                                form.setData('status', e.target.value)
                            }
                        >
                            <option value="published">
                                {t('page_status.published')}
                            </option>
                            <option value="draft">
                                {t('page_status.draft')}
                            </option>
                        </select>
                    </Field>
                </div>

                {form.data.blocks.map((block, i) => (
                    <Card key={i} data-test="block-editor">
                        <CardHeader className="flex flex-row items-center justify-between gap-2">
                            <CardTitle className="text-base">
                                {t(`block.${block.type}`)}
                            </CardTitle>
                            <div className="flex gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Move up')}
                                    disabled={i === 0}
                                    onClick={() => move(i, -1)}
                                >
                                    <ArrowUp className="size-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Move down')}
                                    disabled={i === form.data.blocks.length - 1}
                                    onClick={() => move(i, 1)}
                                >
                                    <ArrowDown className="size-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Remove')}
                                    onClick={() =>
                                        form.setData(
                                            'blocks',
                                            form.data.blocks.filter(
                                                (_, j) => j !== i,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent className="grid gap-3" dir={dir}>
                            {fieldsOf[block.type].map((field) => {
                                const id = `b${i}-${field}`;
                                const error = errors[`blocks.${i}.${field}`];

                                if (field === 'body') {
                                    return (
                                        <Field
                                            key={field}
                                            id={id}
                                            label={t('Text')}
                                            error={error}
                                        >
                                            <textarea
                                                id={id}
                                                className={textareaClass}
                                                value={block.body ?? ''}
                                                maxLength={5000}
                                                onChange={(e) =>
                                                    setBlock(i, {
                                                        body: e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                    );
                                }

                                if (field === 'items') {
                                    return (
                                        <Field
                                            key={field}
                                            id={id}
                                            label={t('Points (one per line)')}
                                            error={error}
                                        >
                                            <textarea
                                                id={id}
                                                className={textareaClass}
                                                value={(block.items ?? []).join(
                                                    '\n',
                                                )}
                                                onChange={(e) =>
                                                    setBlock(i, {
                                                        items: e.target.value
                                                            .split('\n')
                                                            .slice(0, 12),
                                                    })
                                                }
                                            />
                                        </Field>
                                    );
                                }

                                const label = {
                                    heading: 'Heading',
                                    cta_label: 'Button text',
                                    cta_href: 'Button link',
                                }[
                                    field as
                                        | 'heading'
                                        | 'cta_label'
                                        | 'cta_href'
                                ];

                                return (
                                    <Field
                                        key={field}
                                        id={id}
                                        label={t(label)}
                                        error={error}
                                        hint={
                                            field === 'cta_href'
                                                ? t(
                                                      'A page of your site such as /courses, or a full https:// link.',
                                                  )
                                                : undefined
                                        }
                                    >
                                        <Input
                                            id={id}
                                            dir={
                                                field === 'cta_href'
                                                    ? 'ltr'
                                                    : undefined
                                            }
                                            value={
                                                (block[field] as
                                                    | string
                                                    | null) ?? ''
                                            }
                                            onChange={(e) =>
                                                setBlock(i, {
                                                    [field]: e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                );
                            })}
                        </CardContent>
                    </Card>
                ))}

                <div className="flex flex-wrap gap-2">
                    {blockTypes.map((type) => (
                        <Button
                            key={type}
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={form.data.blocks.length >= 12}
                            onClick={() =>
                                form.setData('blocks', [
                                    ...form.data.blocks,
                                    {
                                        type,
                                        items:
                                            type === 'features'
                                                ? []
                                                : undefined,
                                    },
                                ])
                            }
                        >
                            <Plus className="size-4" />
                            {t(`block.${type}`)}
                        </Button>
                    ))}
                </div>

                <div>
                    <Button type="submit" disabled={form.processing}>
                        {t('Save')}
                    </Button>
                </div>
            </form>
        </>
    );
}

EditPage.layout = {
    breadcrumbs: [{ title: 'Pages', href: index() }],
};
