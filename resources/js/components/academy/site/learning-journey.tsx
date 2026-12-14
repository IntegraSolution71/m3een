import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import type { PageBlock } from './types';

/** The steps from finding a course to a certificate, numbered. */
export function AcademyLearningJourney({ block }: { block: PageBlock }) {
    const { t, locale } = useTrans();
    const items = block.items ?? [];
    const number = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-US');

    if (items.length === 0) {
        return null;
    }

    return (
        <section data-block="steps" className="site-container site-section">
            <div className="rounded-3xl border bg-card p-6 shadow-xs md:p-10">
                <SectionHeading
                    title={block.heading || t('Your learning journey')}
                    description={block.body}
                />
                <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    {items.map((item, i) => (
                        <li
                            key={i}
                            className="relative flex flex-col gap-3 rounded-2xl bg-muted/60 p-5"
                        >
                            <span
                                className="flex size-10 items-center justify-center rounded-full bg-brand text-sm font-bold text-brand-foreground"
                                aria-hidden="true"
                            >
                                {number.format(i + 1)}
                            </span>
                            <span className="font-medium">{item}</span>
                        </li>
                    ))}
                </ol>
            </div>
        </section>
    );
}
