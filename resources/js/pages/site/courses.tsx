import { Link, router, usePage } from '@inertiajs/react';
import {
    BookOpen,
    ClipboardCheck,
    Package,
    Search,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { CourseGrid } from '@/components/academy/site/course-grid';
import { SiteMeta } from '@/components/academy/site/site-meta';
import type { CourseCardData } from '@/components/academy/site/types';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { update as saveGrade } from '@/routes/my-grade';
import { courses as coursesRoute } from '@/routes/site';
import { show as showBundle } from '@/routes/site/bundles';

type Filters = {
    q?: string;
    category?: string;
    subject?: string;
    level?: string;
    price?: 'free' | 'paid';
    sort?: 'newest' | 'price_asc' | 'price_desc' | 'title';
    grade?: string;
};

type Props = {
    courses: CourseCardData[];
    categories: { name: string; slug: string; courses_count: number }[];
    subjects: { name: string; slug: string }[];
    levels: string[];
    filters: Filters;
    /** The academy's school grades (empty when it does not use them). */
    grades: string[];
    /** The grade shown: the chosen one, else the student's own. */
    grade: string | null;
    myGrade: string | null;
    /** The academy's open placement test, if any. */
    placement: { title: string; url: string } | null;
    bundles: {
        slug: string;
        title: string;
        price_minor: number;
        currency: string;
        is_free: boolean;
        courses_count: number;
    }[];
};

/** The academy's course catalogue: search, filters, sort, results. */
export default function SiteCourses({
    courses,
    categories,
    subjects,
    levels,
    filters,
    bundles,
    grades,
    grade,
    myGrade,
    placement,
}: Props) {
    const { t, locale, isRtl } = useTrans();
    const { auth } = usePage().props;
    const [q, setQ] = useState(filters.q ?? '');
    const filtered = !!(
        filters.q ||
        filters.category ||
        filters.subject ||
        filters.level ||
        filters.price
    );

    const visit = (next: Filters) =>
        router.get(
            coursesRoute.url({ query: { ...filters, ...next } }),
            {},
            { preserveState: true, preserveScroll: true },
        );
    const href = (next: Filters) =>
        coursesRoute({ query: { ...filters, ...next } });

    const option = (active: boolean) =>
        cn(
            'flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-start text-sm transition-colors',
            active ? 'bg-brand/10 font-semibold text-brand' : 'hover:bg-muted',
        );

    const filterPanel = (
        <div className="grid gap-6">
            {grades.length > 0 && (
                <FilterGroup title={t('Grade')}>
                    <Link
                        href={href({ grade: 'all' })}
                        className={option(grade === null)}
                        preserveScroll
                        data-test="grade-all"
                    >
                        {t('All grades')}
                    </Link>
                    {grades.map((g) => (
                        <Link
                            key={g}
                            href={href({ grade: g })}
                            className={option(grade === g)}
                            preserveScroll
                        >
                            {g}
                            {g === myGrade && (
                                <span className="text-xs text-muted-foreground">
                                    {t('My grade')}
                                </span>
                            )}
                        </Link>
                    ))}
                    {auth.user && grade !== null && grade !== myGrade && (
                        <button
                            type="button"
                            className="px-3 text-start text-xs text-brand underline-offset-4 hover:underline"
                            onClick={() =>
                                router.put(
                                    saveGrade.url(),
                                    { grade },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {t('Save :grade as my grade', { grade })}
                        </button>
                    )}
                </FilterGroup>
            )}
            {categories.length > 0 && (
                <FilterGroup title={t('Categories')}>
                    <Link
                        href={href({ category: undefined })}
                        className={option(!filters.category)}
                        preserveScroll
                    >
                        {t('All')}
                    </Link>
                    {categories.map((c) => (
                        <Link
                            key={c.slug}
                            href={href({ category: c.slug })}
                            className={option(filters.category === c.slug)}
                            preserveScroll
                        >
                            <span>{c.name}</span>
                            <span className="text-xs text-muted-foreground">
                                {c.courses_count}
                            </span>
                        </Link>
                    ))}
                </FilterGroup>
            )}
            {subjects.length > 0 && (
                <FilterGroup title={t('Subjects')}>
                    <Link
                        href={href({ subject: undefined })}
                        className={option(!filters.subject)}
                        preserveScroll
                    >
                        {t('All')}
                    </Link>
                    {subjects.map((s) => (
                        <Link
                            key={s.slug}
                            href={href({ subject: s.slug })}
                            className={option(filters.subject === s.slug)}
                            preserveScroll
                        >
                            {s.name}
                        </Link>
                    ))}
                </FilterGroup>
            )}
            <FilterGroup title={t('Price')}>
                {([undefined, 'free', 'paid'] as const).map((p) => (
                    <Link
                        key={p ?? 'all'}
                        href={href({ price: p })}
                        className={option(filters.price === p)}
                        preserveScroll
                    >
                        {p === undefined
                            ? t('All')
                            : p === 'free'
                              ? t('Free')
                              : t('Paid')}
                    </Link>
                ))}
            </FilterGroup>
            {levels.length > 0 && (
                <FilterGroup title={t('Level')}>
                    <Link
                        href={href({ level: undefined })}
                        className={option(!filters.level)}
                        preserveScroll
                    >
                        {t('All')}
                    </Link>
                    {levels
                        .filter((l) => l !== 'all')
                        .map((l) => (
                            <Link
                                key={l}
                                href={href({ level: l })}
                                className={option(filters.level === l)}
                                preserveScroll
                            >
                                {t(`level.${l}`)}
                            </Link>
                        ))}
                </FilterGroup>
            )}
        </div>
    );

    return (
        <>
            <SiteMeta title={t('Courses')} />
            <section className="border-b bg-card">
                <div className="site-container grid gap-4 py-8 md:py-10">
                    <h1
                        data-brand-heading=""
                        className="text-3xl font-bold text-brand md:text-4xl"
                    >
                        {t('Courses')}
                    </h1>
                    <form
                        role="search"
                        className="relative w-full max-w-xl"
                        onSubmit={(e) => {
                            e.preventDefault();
                            visit({ q: q || undefined });
                        }}
                    >
                        <Search
                            className="pointer-events-none absolute start-3 top-3 size-5 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder={t('Search courses')}
                            aria-label={t('Search courses')}
                            className="h-11 ps-10 text-base"
                        />
                    </form>
                </div>
            </section>

            <div className="site-container grid gap-8 py-8 lg:grid-cols-[260px_minmax(0,1fr)]">
                <aside
                    className="hidden lg:block"
                    aria-label={t('Filter courses')}
                >
                    <div className="sticky top-24">{filterPanel}</div>
                </aside>

                <div className="grid content-start gap-6">
                    {placement && (
                        <div
                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                            data-test="placement-offer"
                        >
                            <div className="grid gap-1">
                                <p className="font-semibold">
                                    {t('Not sure where to start?')}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Take our free placement test and get the courses that fit your level.',
                                    )}
                                </p>
                            </div>
                            <Button asChild variant="outline">
                                <a href={placement.url}>
                                    <ClipboardCheck />
                                    {placement.title}
                                </a>
                            </Button>
                        </div>
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p
                            className="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {t(':count courses', { count: courses.length })}
                        </p>
                        <div className="flex items-center gap-2">
                            <Sheet>
                                <SheetTrigger asChild>
                                    <Button
                                        variant="outline"
                                        className="lg:hidden"
                                    >
                                        <SlidersHorizontal />
                                        {t('Filters')}
                                    </Button>
                                </SheetTrigger>
                                <SheetContent
                                    side={isRtl ? 'right' : 'left'}
                                    className="w-80 max-w-[85vw] overflow-y-auto"
                                >
                                    <SheetHeader>
                                        <SheetTitle>{t('Filters')}</SheetTitle>
                                    </SheetHeader>
                                    <div className="px-4 pb-6">
                                        {filterPanel}
                                    </div>
                                </SheetContent>
                            </Sheet>
                            <label className="sr-only" htmlFor="sort">
                                {t('Sort by')}
                            </label>
                            <select
                                id="sort"
                                value={filters.sort ?? 'newest'}
                                onChange={(e) =>
                                    visit({
                                        sort: e.target.value as Filters['sort'],
                                    })
                                }
                                className="h-10 rounded-lg border border-input bg-card px-3 text-sm"
                            >
                                <option value="newest">{t('Newest')}</option>
                                <option value="price_asc">
                                    {t('Price: low to high')}
                                </option>
                                <option value="price_desc">
                                    {t('Price: high to low')}
                                </option>
                                <option value="title">{t('Title')}</option>
                            </select>
                            {filtered && (
                                <Button asChild variant="ghost">
                                    <Link href={coursesRoute()}>
                                        <X />
                                        {t('Clear filters')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>

                    {bundles.length > 0 && !filtered && (
                        <div className="grid gap-3">
                            <h2 className="text-xl font-semibold">
                                {t('Bundles')}
                            </h2>
                            <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                {bundles.map((b) => (
                                    <li key={b.slug}>
                                        <Link
                                            href={showBundle(b.slug)}
                                            className="flex items-center gap-3 rounded-2xl border bg-card p-4 shadow-xs transition hover:shadow-md"
                                        >
                                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-accent/10 text-brand-accent">
                                                <Package
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <span className="grid gap-1">
                                                <span className="font-semibold">
                                                    {b.title}
                                                </span>
                                                <span className="text-sm text-muted-foreground">
                                                    {t(':count courses', {
                                                        count: b.courses_count,
                                                    })}
                                                    {' · '}
                                                    {b.is_free
                                                        ? t('Free')
                                                        : formatPrice(
                                                              b.price_minor,
                                                              b.currency,
                                                              locale,
                                                          )}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {courses.length === 0 ? (
                        <EmptyState
                            icon={BookOpen}
                            title={
                                filtered
                                    ? t('No courses match your search.')
                                    : t('New courses are coming soon.')
                            }
                            action={
                                filtered ? (
                                    <Button asChild variant="brand-outline">
                                        <Link href={coursesRoute()}>
                                            {t('Clear filters')}
                                        </Link>
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        <CourseGrid courses={courses} narrow />
                    )}
                </div>
            </div>
        </>
    );
}

function FilterGroup({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-1">
            <h2 className="mb-1 px-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {title}
            </h2>
            {children}
        </div>
    );
}
