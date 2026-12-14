import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    ExternalLink,
    Eye,
    EyeOff,
    LayoutTemplate,
    Monitor,
    Plus,
    Smartphone,
    Trash2,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useMemo, useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { AcademySections } from '@/components/academy/site/sections';
import type {
    SiteTemplate,
    CategoryData,
    CourseCardData,
    PageBlock,
    SectionData,
    SectionType,
    StatKey,
    TeacherCardData,
} from '@/components/academy/site/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useSiteTemplate } from '@/hooks/use-site-template';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import { index, update } from '@/routes/manage/pages';
import { about, contact, privacy, terms } from '@/routes/site';

type Catalog = {
    categories: CategoryData[];
    courses: CourseCardData[];
    teachers: TeacherCardData[];
    stats: Partial<Record<StatKey, number>>;
};

type Props = {
    slug: string;
    locale: string;
    exists: boolean;
    page: { title: string; status: string; blocks: PageBlock[] };
    blockTypes: SectionType[];
    stats: StatKey[];
    catalog: Catalog;
    defaultHome: PageBlock[] | null;
};

type FormData = { title: string; status: string; blocks: PageBlock[] };

const MAX_BLOCKS = 20;

/** Which fields each section type shows in the editor. */
const fieldsOf: Record<SectionType, (keyof PageBlock)[]> = {
    hero: [
        'eyebrow',
        'heading',
        'body',
        'cta_label',
        'cta_href',
        'cta2_label',
        'cta2_href',
    ],
    categories: ['heading', 'body', 'limit'],
    courses: ['heading', 'body', 'source', 'category', 'course_ids', 'limit'],
    teachers: ['heading', 'body', 'teacher_ids', 'limit'],
    features: ['heading', 'body', 'items'],
    steps: ['heading', 'body', 'items'],
    stats: ['heading', 'show'],
    promo: [
        'placement',
        'heading',
        'body',
        'cta_label',
        'cta_href',
        'starts_on',
        'ends_on',
    ],
    testimonials: ['heading', 'body', 'testimonials'],
    faq: ['heading', 'body', 'faqs'],
    cta: ['heading', 'body', 'cta_label', 'cta_href'],
    text: ['heading', 'body'],
    contact: ['heading', 'body'],
};

/** A new section starts with sensible settings. */
const starter = (type: SectionType): PageBlock => {
    switch (type) {
        case 'courses':
            return { type, source: 'latest', limit: 8 };
        case 'categories':
            return { type, limit: 8 };
        case 'teachers':
            return { type, limit: 4 };
        case 'stats':
            return {
                type,
                show: ['courses', 'lessons', 'students', 'teachers'],
            };
        case 'promo':
            return { type, placement: 'section' };
        case 'features':
        case 'steps':
            return { type, items: [] };
        case 'testimonials':
            return { type, testimonials: [{ quote: '', name: '', role: '' }] };
        case 'faq':
            return { type, faqs: [{ question: '', answer: '' }] };
        default:
            return { type };
    }
};

/**
 * What a data section shows in the preview. Mirrors SiteSections.php, from
 * the catalogue the server sent for this academy.
 */
function previewData(
    block: PageBlock,
    catalog: Catalog,
    template: SiteTemplate,
): SectionData {
    const limit = block.limit ?? 8;

    switch (block.type) {
        case 'hero':
            return template === 'creator'
                ? { lead: catalog.teachers[0] ?? null }
                : template === 'school'
                  ? { stats: catalog.stats }
                  : null;
        case 'categories':
            return { categories: catalog.categories.slice(0, limit) };
        case 'courses': {
            if (block.source === 'selected') {
                const ids = block.course_ids ?? [];

                return {
                    courses: ids
                        .map((id) => catalog.courses.find((c) => c.id === id))
                        .filter((c): c is CourseCardData => !!c),
                };
            }

            const list =
                block.source === 'category'
                    ? catalog.courses.filter(
                          (c) => c.category?.slug === block.category,
                      )
                    : catalog.courses;

            return { courses: list.slice(0, limit) };
        }
        case 'teachers': {
            const ids = block.teacher_ids ?? [];

            return {
                teachers:
                    ids.length > 0
                        ? ids
                              .map((id) =>
                                  catalog.teachers.find((x) => x.id === id),
                              )
                              .filter((x): x is TeacherCardData => !!x)
                        : catalog.teachers.slice(0, limit),
            };
        }
        case 'stats':
            return {
                stats: Object.fromEntries(
                    (block.show ?? [])
                        .filter((k) => catalog.stats[k])
                        .map((k) => [k, catalog.stats[k]]),
                ),
            };
        default:
            return null;
    }
}

/** What a visitor sees: hidden sections and out-of-date promotions are left out. */
function visible(blocks: PageBlock[]): PageBlock[] {
    const today = new Date().toISOString().slice(0, 10);

    return blocks.filter(
        (b) =>
            !b.hidden &&
            (b.type !== 'promo' ||
                ((!b.starts_on || b.starts_on <= today) &&
                    (!b.ends_on || b.ends_on >= today))),
    );
}

/**
 * Website section editor for one page in one language: add, hide, reorder
 * and edit sections, with a live preview built from the same components
 * as the academy's real site. Content is plain text.
 */
export default function EditPage({
    slug,
    locale,
    exists,
    page,
    blockTypes,
    stats,
    catalog,
    defaultHome,
}: Props) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const template = useSiteTemplate();
    const form = useForm<FormData>(page);
    const errors = form.errors as Record<string, string>;
    const dir = locale === 'ar' ? 'rtl' : 'ltr';
    const [open, setOpen] = useState<number | null>(
        page.blocks.length > 0 ? 0 : null,
    );
    const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
    const publicUrl = { home, about, contact, terms, privacy }[
        slug as 'home'
    ]?.().url;

    const shown = useMemo(() => visible(form.data.blocks), [form.data.blocks]);
    const data = useMemo(
        () => shown.map((b) => previewData(b, catalog, template)),
        [shown, catalog, template],
    );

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
        setOpen(i + by);
    };

    const add = (type: SectionType) => {
        form.setData('blocks', [...form.data.blocks, starter(type)]);
        setOpen(form.data.blocks.length);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(update.url({ slug, locale }), { preserveScroll: true });
    };

    const usesOldTemplate =
        slug === 'home' &&
        defaultHome !== null &&
        !form.data.blocks.some((b) =>
            ['courses', 'categories', 'teachers'].includes(b.type),
        );

    return (
        <>
            <Head title={t(`page.${slug}`)} />
            <form
                onSubmit={submit}
                className="grid gap-6 p-4 xl:grid-cols-[minmax(0,32rem)_minmax(0,1fr)]"
            >
                <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h1 className="text-2xl font-bold">
                            {t(`page.${slug}`)}
                        </h1>
                        <div className="flex items-center gap-2">
                            {publicUrl && (
                                <Button asChild variant="outline" size="sm">
                                    <a
                                        href={publicUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <ExternalLink />
                                        {t('View site')}
                                    </a>
                                </Button>
                            )}
                            <Button
                                type="submit"
                                disabled={form.processing}
                                data-test="save-page"
                            >
                                {form.data.status === 'published'
                                    ? t('Save and publish')
                                    : t('Save draft')}
                            </Button>
                        </div>
                    </div>

                    {!exists && (
                        <p className="rounded-xl bg-muted p-3 text-sm">
                            {t(
                                'This language has no version yet. The text below is a starting copy; saving creates it.',
                            )}
                        </p>
                    )}
                    {flash.status === 'page-saved' && (
                        <p
                            role="status"
                            className="rounded-xl bg-teal-soft p-3 text-sm text-teal dark:bg-teal/20 dark:text-teal-soft"
                        >
                            {t('Saved.')}
                        </p>
                    )}
                    {usesOldTemplate && (
                        <div className="grid gap-3 rounded-2xl border border-dashed bg-card p-4">
                            <p className="flex items-center gap-2 font-semibold">
                                <LayoutTemplate
                                    className="size-5 text-teal"
                                    aria-hidden="true"
                                />
                                {t('Use the full academy homepage')}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    'Adds categories, featured courses, teachers, benefits, a learning journey and live figures. Your current sections are replaced; nothing is saved until you press Save.',
                                )}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                className="w-fit"
                                onClick={() => {
                                    form.setData('blocks', defaultHome ?? []);
                                    setOpen(0);
                                }}
                            >
                                {t('Use the full template')}
                            </Button>
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-[1fr_11rem]">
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

                    <h2 className="mt-2 text-sm font-semibold text-muted-foreground">
                        {t('Sections')} ({form.data.blocks.length}/{MAX_BLOCKS})
                    </h2>
                    <ol className="grid grid-cols-[minmax(0,1fr)] gap-3">
                        {form.data.blocks.map((block, i) => (
                            <li
                                key={i}
                                data-test="block-editor"
                                className={cn(
                                    'rounded-2xl border bg-card shadow-xs',
                                    block.hidden && 'opacity-70',
                                )}
                            >
                                <div className="flex items-center gap-1 p-2 ps-4">
                                    <button
                                        type="button"
                                        className="flex min-w-0 flex-1 items-center gap-2 py-1 text-start font-semibold"
                                        aria-expanded={open === i}
                                        onClick={() =>
                                            setOpen(open === i ? null : i)
                                        }
                                    >
                                        <ChevronDown
                                            className={cn(
                                                'size-4 shrink-0 transition',
                                                open === i && 'rotate-180',
                                            )}
                                            aria-hidden="true"
                                        />
                                        <span className="truncate">
                                            {t(`block.${block.type}`)}
                                            {block.heading && (
                                                <span className="font-normal text-muted-foreground">
                                                    {' '}
                                                    · {block.heading}
                                                </span>
                                            )}
                                        </span>
                                        {block.hidden && (
                                            <Badge variant="outline">
                                                {t('Hidden')}
                                            </Badge>
                                        )}
                                    </button>
                                    <IconButton
                                        label={
                                            block.hidden
                                                ? t('Show section')
                                                : t('Hide section')
                                        }
                                        onClick={() =>
                                            setBlock(i, {
                                                hidden: !block.hidden,
                                            })
                                        }
                                    >
                                        {block.hidden ? <EyeOff /> : <Eye />}
                                    </IconButton>
                                    <IconButton
                                        label={t('Move up')}
                                        disabled={i === 0}
                                        onClick={() => move(i, -1)}
                                    >
                                        <ArrowUp />
                                    </IconButton>
                                    <IconButton
                                        label={t('Move down')}
                                        disabled={
                                            i === form.data.blocks.length - 1
                                        }
                                        onClick={() => move(i, 1)}
                                    >
                                        <ArrowDown />
                                    </IconButton>
                                    <IconButton
                                        label={t('Remove')}
                                        onClick={() => {
                                            form.setData(
                                                'blocks',
                                                form.data.blocks.filter(
                                                    (_, j) => j !== i,
                                                ),
                                            );
                                            setOpen(null);
                                        }}
                                    >
                                        <Trash2 />
                                    </IconButton>
                                </div>
                                {open === i && (
                                    <div
                                        className="grid gap-3 border-t p-4"
                                        dir={dir}
                                    >
                                        <SectionFields
                                            block={block}
                                            index={i}
                                            errors={errors}
                                            catalog={catalog}
                                            stats={stats}
                                            onChange={(patch) =>
                                                setBlock(i, patch)
                                            }
                                        />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ol>

                    <div className="grid gap-2 rounded-2xl border border-dashed p-4">
                        <p className="text-sm font-semibold">
                            {t('Add a section')}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {blockTypes.map((type) => (
                                <Button
                                    key={type}
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        form.data.blocks.length >= MAX_BLOCKS
                                    }
                                    onClick={() => add(type)}
                                    data-test={`add-${type}`}
                                >
                                    <Plus />
                                    {t(`block.${type}`)}
                                </Button>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-3 xl:sticky xl:top-4">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="font-semibold">{t('Live preview')}</h2>
                        <div
                            className="flex rounded-lg border bg-card p-0.5"
                            role="group"
                            aria-label={t('Preview size')}
                        >
                            <IconButton
                                label={t('Desktop')}
                                pressed={device === 'desktop'}
                                onClick={() => setDevice('desktop')}
                            >
                                <Monitor />
                            </IconButton>
                            <IconButton
                                label={t('Mobile')}
                                pressed={device === 'mobile'}
                                onClick={() => setDevice('mobile')}
                            >
                                <Smartphone />
                            </IconButton>
                        </div>
                    </div>
                    <div className="overflow-hidden rounded-2xl border bg-muted/50">
                        <div
                            data-test="page-preview"
                            data-site-template={template}
                            lang={locale}
                            dir={dir}
                            className={cn(
                                'mx-auto max-h-[75vh] overflow-y-auto bg-background pb-6 transition-[max-width]',
                                device === 'mobile'
                                    ? 'max-w-[390px] border-x'
                                    : 'max-w-full',
                            )}
                            // Links in the preview do not navigate away from the editor.
                            onClickCapture={(e) => {
                                if ((e.target as HTMLElement).closest('a')) {
                                    e.preventDefault();
                                }
                            }}
                        >
                            {shown.length > 0 ? (
                                <AcademySections blocks={shown} data={data} />
                            ) : (
                                <p className="p-10 text-center text-sm text-muted-foreground">
                                    {t('Add a section to see it here.')}
                                </p>
                            )}
                        </div>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'The preview uses your real courses, teachers and brand. Visitors see the page after you save.',
                        )}{' '}
                        <Link href={index()} className="underline">
                            {t('All pages')}
                        </Link>
                    </p>
                </div>
            </form>
        </>
    );
}

function IconButton({
    label,
    onClick,
    disabled,
    pressed,
    children,
}: {
    label: string;
    onClick: () => void;
    disabled?: boolean;
    pressed?: boolean;
    children: ReactNode;
}) {
    return (
        <Button
            type="button"
            variant={pressed ? 'secondary' : 'ghost'}
            size="icon"
            className="size-9"
            aria-label={label}
            title={label}
            aria-pressed={pressed}
            disabled={disabled}
            onClick={onClick}
        >
            {children}
        </Button>
    );
}

const labels: Partial<Record<keyof PageBlock, string>> = {
    eyebrow: 'Small label above the heading',
    heading: 'Heading',
    body: 'Text',
    cta_label: 'Button text',
    cta_href: 'Button link',
    cta2_label: 'Second button text',
    cta2_href: 'Second button link',
    limit: 'How many to show',
    starts_on: 'Show from',
    ends_on: 'Show until',
};

/** The fields of one section, by type. */
function SectionFields({
    block,
    index: i,
    errors,
    catalog,
    stats,
    onChange,
}: {
    block: PageBlock;
    index: number;
    errors: Record<string, string>;
    catalog: Catalog;
    stats: StatKey[];
    onChange: (patch: Partial<PageBlock>) => void;
}) {
    const { t } = useTrans();

    return (
        <>
            {fieldsOf[block.type].map((field) => {
                const id = `b${i}-${field}`;
                const error = errors[`blocks.${i}.${field}`];

                switch (field) {
                    case 'body':
                        return (
                            <Field
                                key={field}
                                id={id}
                                label={t(
                                    block.type === 'hero' ||
                                        block.type === 'text' ||
                                        block.type === 'contact' ||
                                        block.type === 'cta' ||
                                        block.type === 'promo'
                                        ? 'Text'
                                        : 'Short line under the heading',
                                )}
                                error={error}
                            >
                                <textarea
                                    id={id}
                                    className={textareaClass}
                                    value={block.body ?? ''}
                                    maxLength={5000}
                                    onChange={(e) =>
                                        onChange({ body: e.target.value })
                                    }
                                />
                            </Field>
                        );
                    case 'items':
                        return (
                            <Field
                                key={field}
                                id={id}
                                label={t('Points (one per line)')}
                                error={error ?? errors[`blocks.${i}.items.0`]}
                            >
                                <textarea
                                    id={id}
                                    className={textareaClass}
                                    value={(block.items ?? []).join('\n')}
                                    onChange={(e) =>
                                        onChange({
                                            items: e.target.value
                                                .split('\n')
                                                .slice(0, 12),
                                        })
                                    }
                                />
                            </Field>
                        );
                    case 'limit':
                        return (
                            <Field
                                key={field}
                                id={id}
                                label={t(labels.limit!)}
                                error={error}
                            >
                                <Input
                                    id={id}
                                    type="number"
                                    min={1}
                                    max={12}
                                    value={block.limit ?? 8}
                                    onChange={(e) =>
                                        onChange({
                                            limit: Number(e.target.value) || 1,
                                        })
                                    }
                                    className="w-28"
                                />
                            </Field>
                        );
                    case 'source':
                        return (
                            <Field
                                key={field}
                                id={id}
                                label={t('Which courses')}
                                error={error}
                            >
                                <select
                                    id={id}
                                    className={selectClass}
                                    value={block.source ?? 'latest'}
                                    onChange={(e) =>
                                        onChange({
                                            source: e.target
                                                .value as PageBlock['source'],
                                        })
                                    }
                                >
                                    <option value="latest">
                                        {t('The newest courses')}
                                    </option>
                                    <option value="category">
                                        {t('Courses in one category')}
                                    </option>
                                    <option value="selected">
                                        {t('Courses I choose')}
                                    </option>
                                </select>
                            </Field>
                        );
                    case 'category':
                        return block.source === 'category' ? (
                            <Field
                                key={field}
                                id={id}
                                label={t('Category')}
                                error={error}
                            >
                                <select
                                    id={id}
                                    className={selectClass}
                                    value={block.category ?? ''}
                                    onChange={(e) =>
                                        onChange({ category: e.target.value })
                                    }
                                >
                                    <option value="">
                                        {t('Choose a category')}
                                    </option>
                                    {catalog.categories.map((c) => (
                                        <option key={c.slug} value={c.slug}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        ) : null;
                    case 'course_ids':
                        return block.source === 'selected' ? (
                            <CheckList
                                key={field}
                                legend={t(
                                    'Courses to show, in order (up to 12)',
                                )}
                                options={catalog.courses.map((c) => ({
                                    id: c.id,
                                    label: c.title,
                                }))}
                                value={block.course_ids ?? []}
                                onChange={(ids) =>
                                    onChange({ course_ids: ids })
                                }
                                empty={t(
                                    'Publish a public course to choose it here.',
                                )}
                            />
                        ) : null;
                    case 'teacher_ids':
                        return (
                            <CheckList
                                key={field}
                                legend={t(
                                    'Teachers to show (none ticked shows all public teachers)',
                                )}
                                options={catalog.teachers.map((x) => ({
                                    id: x.id,
                                    label: x.name,
                                }))}
                                value={block.teacher_ids ?? []}
                                onChange={(ids) =>
                                    onChange({ teacher_ids: ids })
                                }
                                empty={t(
                                    'Make a teacher profile public to show it here.',
                                )}
                            />
                        );
                    case 'show':
                        return (
                            <CheckList
                                key={field}
                                legend={t(
                                    'Figures to show (live counts; zero is hidden)',
                                )}
                                options={stats.map((k) => ({
                                    id: k,
                                    label: t(
                                        k.charAt(0).toUpperCase() + k.slice(1),
                                    ),
                                }))}
                                value={block.show ?? []}
                                onChange={(ids) =>
                                    onChange({ show: ids as StatKey[] })
                                }
                            />
                        );
                    case 'placement':
                        return (
                            <Field
                                key={field}
                                id={id}
                                label={t('Where it appears')}
                                error={error}
                            >
                                <select
                                    id={id}
                                    className={selectClass}
                                    value={block.placement ?? 'section'}
                                    onChange={(e) =>
                                        onChange({
                                            placement: e.target
                                                .value as PageBlock['placement'],
                                        })
                                    }
                                >
                                    <option value="section">
                                        {t('As a banner between sections')}
                                    </option>
                                    <option value="bar">
                                        {t(
                                            'As a thin bar at the top of the page',
                                        )}
                                    </option>
                                </select>
                            </Field>
                        );
                    case 'starts_on':
                    case 'ends_on':
                        return (
                            <Field
                                key={field}
                                id={id}
                                label={t(labels[field]!)}
                                error={error}
                            >
                                <Input
                                    id={id}
                                    type="date"
                                    dir="ltr"
                                    value={block[field] ?? ''}
                                    onChange={(e) =>
                                        onChange({
                                            [field]: e.target.value || null,
                                        })
                                    }
                                    className="w-48"
                                />
                            </Field>
                        );
                    case 'testimonials':
                        return (
                            <Rows
                                key={field}
                                legend={t('Testimonials')}
                                hint={t(
                                    'Add only real quotes, with the permission of the person quoted.',
                                )}
                                rows={block.testimonials ?? []}
                                max={9}
                                blank={{ quote: '', name: '', role: '' }}
                                onChange={(rows) =>
                                    onChange({ testimonials: rows })
                                }
                                render={(row, set) => (
                                    <>
                                        <textarea
                                            aria-label={t('Quote')}
                                            placeholder={t('Quote')}
                                            className={textareaClass}
                                            value={row.quote}
                                            maxLength={500}
                                            onChange={(e) =>
                                                set({ quote: e.target.value })
                                            }
                                        />
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            <Input
                                                aria-label={t('Name')}
                                                placeholder={t('Name')}
                                                value={row.name}
                                                maxLength={80}
                                                onChange={(e) =>
                                                    set({
                                                        name: e.target.value,
                                                    })
                                                }
                                            />
                                            <Input
                                                aria-label={t(
                                                    'Role, e.g. Grade 12 student',
                                                )}
                                                placeholder={t(
                                                    'Role, e.g. Grade 12 student',
                                                )}
                                                value={row.role}
                                                maxLength={80}
                                                onChange={(e) =>
                                                    set({
                                                        role: e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                    </>
                                )}
                            />
                        );
                    case 'faqs':
                        return (
                            <Rows
                                key={field}
                                legend={t('Questions')}
                                rows={block.faqs ?? []}
                                max={12}
                                blank={{ question: '', answer: '' }}
                                onChange={(rows) => onChange({ faqs: rows })}
                                render={(row, set) => (
                                    <>
                                        <Input
                                            aria-label={t('Question')}
                                            placeholder={t('Question')}
                                            value={row.question}
                                            maxLength={200}
                                            onChange={(e) =>
                                                set({
                                                    question: e.target.value,
                                                })
                                            }
                                        />
                                        <textarea
                                            aria-label={t('Answer')}
                                            placeholder={t('Answer')}
                                            className={textareaClass}
                                            value={row.answer}
                                            maxLength={2000}
                                            onChange={(e) =>
                                                set({ answer: e.target.value })
                                            }
                                        />
                                    </>
                                )}
                            />
                        );
                    default: {
                        const isLink =
                            field === 'cta_href' || field === 'cta2_href';

                        return (
                            <Field
                                key={field}
                                id={id}
                                label={t(labels[field] ?? String(field))}
                                error={error}
                                hint={
                                    isLink
                                        ? t(
                                              'A page of your site such as /courses, or a full https:// link.',
                                          )
                                        : undefined
                                }
                            >
                                <Input
                                    id={id}
                                    dir={isLink ? 'ltr' : undefined}
                                    value={
                                        (block[field] as string | null) ?? ''
                                    }
                                    onChange={(e) =>
                                        onChange({ [field]: e.target.value })
                                    }
                                />
                            </Field>
                        );
                    }
                }
            })}
        </>
    );
}

function CheckList({
    legend,
    options,
    value,
    onChange,
    empty,
}: {
    legend: string;
    options: { id: string; label: string }[];
    value: string[];
    onChange: (ids: string[]) => void;
    empty?: string;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-1 text-sm font-medium">{legend}</legend>
            {options.length === 0 && empty && (
                <p className="text-sm text-muted-foreground">{empty}</p>
            )}
            <div className="grid max-h-56 gap-1 overflow-y-auto rounded-lg border p-2">
                {options.map((o) => (
                    <label
                        key={o.id}
                        className="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted"
                    >
                        <input
                            type="checkbox"
                            className="size-4 accent-[var(--brand-primary)]"
                            checked={value.includes(o.id)}
                            disabled={
                                !value.includes(o.id) && value.length >= 12
                            }
                            onChange={(e) =>
                                onChange(
                                    e.target.checked
                                        ? [...value, o.id]
                                        : value.filter((v) => v !== o.id),
                                )
                            }
                        />
                        {o.label}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

function Rows<T extends Record<string, string>>({
    legend,
    hint,
    rows,
    max,
    blank,
    onChange,
    render,
}: {
    legend: string;
    hint?: string;
    rows: T[];
    max: number;
    blank: T;
    onChange: (rows: T[]) => void;
    render: (row: T, set: (patch: Partial<T>) => void) => ReactNode;
}) {
    const { t } = useTrans();

    return (
        <fieldset className="grid gap-3">
            <legend className="mb-1 text-sm font-medium">{legend}</legend>
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {rows.map((row, r) => (
                <div key={r} className="grid gap-2 rounded-xl border p-3">
                    {render(row, (patch) =>
                        onChange(
                            rows.map((x, j) =>
                                j === r ? { ...x, ...patch } : x,
                            ),
                        ),
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="w-fit"
                        onClick={() => onChange(rows.filter((_, j) => j !== r))}
                    >
                        <Trash2 />
                        {t('Remove')}
                    </Button>
                </div>
            ))}
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="w-fit"
                disabled={rows.length >= max}
                onClick={() => onChange([...rows, { ...blank }])}
            >
                <Plus />
                {t('Add')}
            </Button>
        </fieldset>
    );
}

EditPage.layout = {
    breadcrumbs: [{ title: 'Pages', href: index() }],
};
