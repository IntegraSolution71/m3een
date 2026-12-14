import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Layers } from 'lucide-react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import { courses } from '@/routes/site';
import type { CategoryData, PageBlock } from './types';

/** Course categories as cards, each opening the catalogue filtered to it. */
export function AcademyCategoryGrid({
    block,
    categories,
}: {
    block: PageBlock;
    categories: CategoryData[];
}) {
    const { t, isRtl } = useTrans();
    const Arrow = isRtl ? ArrowLeft : ArrowRight;

    if (categories.length === 0) {
        return null;
    }

    return (
        <section
            id="categories"
            data-block="categories"
            className="site-container site-section scroll-mt-20"
        >
            <SectionHeading
                title={block.heading || t('Browse by category')}
                description={block.body}
                action={
                    <Link
                        href={courses()}
                        className="inline-flex items-center gap-1 font-semibold text-brand-secondary hover:underline"
                    >
                        {t('All courses')}
                        <Arrow className="size-4" aria-hidden="true" />
                    </Link>
                }
            />
            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-4 lg:grid-cols-4 xl:grid-cols-6">
                {categories.map((c) => (
                    <li key={c.slug}>
                        <Link
                            href={courses({ query: { category: c.slug } })}
                            className="group flex h-full flex-col gap-3 rounded-2xl border bg-card p-4 shadow-xs transition hover:-translate-y-0.5 hover:border-brand/30 hover:shadow-md md:p-5"
                        >
                            <span className="flex size-11 items-center justify-center rounded-xl bg-brand-accent/10 text-brand-accent">
                                <Layers className="size-5" aria-hidden="true" />
                            </span>
                            <span className="font-semibold group-hover:text-brand">
                                {c.name}
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {t(':count courses', {
                                    count: c.courses_count,
                                })}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
