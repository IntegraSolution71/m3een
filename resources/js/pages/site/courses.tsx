import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Package, Search } from 'lucide-react';
import { useState } from 'react';
import { CourseCard } from '@/components/courses/course-card';
import type { CourseCardData } from '@/components/courses/course-card';
import { Input } from '@/components/ui/input';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { courses as coursesRoute } from '@/routes/site';
import { show as showBundle } from '@/routes/site/bundles';

type Props = {
    courses: CourseCardData[];
    categories: { name: string; slug: string }[];
    subjects: { name: string; slug: string }[];
    filters: { q?: string; category?: string; subject?: string };
    bundles: {
        slug: string;
        title: string;
        price_minor: number;
        currency: string;
        is_free: boolean;
        courses_count: number;
    }[];
};

/** The academy's course catalogue, with search and category filters. */
export default function SiteCourses({
    courses,
    categories,
    subjects,
    filters,
    bundles,
}: Props) {
    const { t, locale } = useTrans();
    const [q, setQ] = useState(filters.q ?? '');

    const filterLink = (key: 'category' | 'subject', slug?: string) =>
        coursesRoute({
            query: { ...filters, [key]: slug },
        });

    const chip = (active: boolean) =>
        cn(
            'rounded-full border px-3 py-1 text-sm',
            active
                ? 'border-[var(--brand-primary)] bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                : 'hover:bg-muted',
        );

    return (
        <>
            <Head title={t('Courses')} />
            <section className="mx-auto grid max-w-6xl gap-6 px-4 py-12">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <h1 className="text-3xl font-bold">{t('Courses')}</h1>
                    <form
                        role="search"
                        className="relative w-full max-w-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get(
                                coursesRoute.url({
                                    query: { ...filters, q: q || undefined },
                                }),
                                {},
                                { preserveState: true },
                            );
                        }}
                    >
                        <Search className="pointer-events-none absolute start-3 top-2.5 size-4 text-muted-foreground" />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder={t('Search courses')}
                            aria-label={t('Search courses')}
                            className="ps-9"
                        />
                    </form>
                </div>

                {(categories.length > 0 || subjects.length > 0) && (
                    <nav
                        aria-label={t('Filter courses')}
                        className="flex flex-wrap gap-2"
                    >
                        <Link
                            href={coursesRoute({
                                query: { q: filters.q },
                            })}
                            className={chip(
                                !filters.category && !filters.subject,
                            )}
                        >
                            {t('All')}
                        </Link>
                        {categories.map((c) => (
                            <Link
                                key={c.slug}
                                href={filterLink('category', c.slug)}
                                className={chip(filters.category === c.slug)}
                            >
                                {c.name}
                            </Link>
                        ))}
                        {subjects.map((s) => (
                            <Link
                                key={s.slug}
                                href={filterLink('subject', s.slug)}
                                className={chip(filters.subject === s.slug)}
                            >
                                {s.name}
                            </Link>
                        ))}
                    </nav>
                )}

                {bundles.length > 0 &&
                    !filters.q &&
                    !filters.category &&
                    !filters.subject && (
                        <div className="grid gap-3">
                            <h2 className="text-xl font-semibold">
                                {t('Bundles')}
                            </h2>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {bundles.map((b) => (
                                    <Link
                                        key={b.slug}
                                        href={showBundle(b.slug)}
                                        className="flex items-center gap-3 rounded-xl border bg-card p-4 hover:shadow-md"
                                    >
                                        <Package className="size-8 shrink-0 text-[var(--brand-primary)]" />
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
                                ))}
                            </div>
                        </div>
                    )}

                {courses.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <BookOpen className="size-10 text-[var(--brand-primary)]" />
                        <p>
                            {filters.q || filters.category || filters.subject
                                ? t('No courses match your search.')
                                : t('New courses are coming soon.')}
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {courses.map((course) => (
                            <CourseCard key={course.id} course={course} />
                        ))}
                    </div>
                )}
            </section>
        </>
    );
}
