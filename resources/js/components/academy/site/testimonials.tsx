import { Quote } from 'lucide-react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import type { PageBlock } from './types';

/**
 * Student and parent quotes the academy added. They are labelled as
 * provided by the academy; M3een does not verify them.
 */
export function AcademyTestimonials({ block }: { block: PageBlock }) {
    const { t } = useTrans();
    const quotes = block.testimonials ?? [];

    if (quotes.length === 0) {
        return null;
    }

    return (
        <section
            data-block="testimonials"
            className="site-container site-section"
        >
            <SectionHeading
                title={block.heading || t('What our students say')}
                description={block.body}
            />
            <ul className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                {quotes.map((q, i) => (
                    <li key={i}>
                        <figure className="flex h-full flex-col gap-4 rounded-2xl border bg-card p-6 shadow-xs">
                            <Quote
                                className="size-6 text-brand-accent"
                                aria-hidden="true"
                            />
                            <blockquote className="flex-1 leading-relaxed">
                                {q.quote}
                            </blockquote>
                            {(q.name || q.role) && (
                                <figcaption className="text-sm text-muted-foreground">
                                    {q.name && (
                                        <span className="font-semibold text-foreground">
                                            {q.name}
                                        </span>
                                    )}
                                    {q.name && q.role && ' · '}
                                    {q.role}
                                </figcaption>
                            )}
                        </figure>
                    </li>
                ))}
            </ul>
            <p className="mt-3 text-xs text-muted-foreground">
                {t('Testimonials are provided by the academy.')}
            </p>
        </section>
    );
}
