import { Megaphone } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Paragraphs, SectionLink } from './section-link';
import type { PageBlock } from './types';

/**
 * A campaign the academy runs between two dates: a thin bar above the
 * page, or a card between sections. The server leaves it out of the page
 * outside its dates.
 */
export function AcademyPromotionalBanner({ block }: { block: PageBlock }) {
    if (block.placement === 'bar') {
        return (
            <div
                data-block="promo-bar"
                className="bg-brand-accent text-brand-accent-foreground"
            >
                <p className="site-container flex flex-wrap items-center justify-center gap-x-3 gap-y-1 py-2 text-center text-sm">
                    <span className="font-semibold">{block.heading}</span>
                    {block.body && (
                        <span className="opacity-90">{block.body}</span>
                    )}
                    {block.cta_label && block.cta_href && (
                        <SectionLink
                            href={block.cta_href}
                            className="font-semibold underline underline-offset-4"
                        >
                            {block.cta_label}
                        </SectionLink>
                    )}
                </p>
            </div>
        );
    }

    return (
        <section data-block="promo" className="site-container site-section">
            <div className="flex flex-col items-start gap-5 rounded-3xl bg-brand-accent p-6 text-brand-accent-foreground md:flex-row md:items-center md:justify-between md:p-10">
                <div className="flex items-start gap-4">
                    <span className="hidden size-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 sm:flex">
                        <Megaphone className="size-6" aria-hidden="true" />
                    </span>
                    <div className="grid gap-2">
                        {block.heading && (
                            <h2
                                data-brand-heading=""
                                className="text-2xl font-bold md:text-3xl"
                            >
                                {block.heading}
                            </h2>
                        )}
                        <Paragraphs text={block.body} className="opacity-90" />
                    </div>
                </div>
                {block.cta_label && block.cta_href && (
                    <Button
                        asChild
                        size="xl"
                        className="bg-white text-brand hover:bg-white/90"
                    >
                        <SectionLink href={block.cta_href}>
                            {block.cta_label}
                        </SectionLink>
                    </Button>
                )}
            </div>
        </section>
    );
}
