import { Button } from '@/components/ui/button';
import { Paragraphs, SectionLink } from './section-link';
import type { PageBlock } from './types';

/** A closing call to action on the brand colour. */
export function AcademyCta({ block }: { block: PageBlock }) {
    return (
        <section data-block="cta" className="site-container site-section">
            <div className="flex flex-col items-start gap-5 rounded-3xl bg-brand p-6 text-brand-foreground md:flex-row md:items-center md:justify-between md:p-10">
                <div className="grid max-w-2xl gap-2">
                    {block.heading && (
                        <h2
                            data-brand-heading=""
                            className="text-2xl font-bold md:text-3xl"
                        >
                            {block.heading}
                        </h2>
                    )}
                    <Paragraphs text={block.body} className="opacity-85" />
                </div>
                {block.cta_label && block.cta_href && (
                    <Button asChild size="xl" variant="brand-accent">
                        <SectionLink href={block.cta_href}>
                            {block.cta_label}
                        </SectionLink>
                    </Button>
                )}
            </div>
        </section>
    );
}

/** Free text: the academy's own words, as text only. */
export function AcademyText({
    block,
    first,
}: {
    block: PageBlock;
    first?: boolean;
}) {
    const H = first ? 'h1' : 'h2';

    return (
        <section data-block="text" className="site-container site-section">
            <div className="mx-auto grid max-w-3xl gap-4 text-lg leading-relaxed">
                {block.heading && (
                    <H
                        data-brand-heading=""
                        className="text-2xl font-bold text-brand md:text-3xl"
                    >
                        {block.heading}
                    </H>
                )}
                <Paragraphs text={block.body} />
            </div>
        </section>
    );
}
