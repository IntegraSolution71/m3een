import { usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Paragraphs, SectionLink } from './section-link';
import type { PageBlock } from './types';

/**
 * The academy's hero: its cover image (or brand colour) behind a headline,
 * a short line and up to two buttons. A dark overlay keeps text readable
 * on any photo.
 */
export function AcademyHero({
    block,
    as: Tag = 'h1',
}: {
    block: PageBlock;
    as?: 'h1' | 'h2';
}) {
    const { brand } = usePage().props;
    const image = brand?.heroImageUrl;

    return (
        <section data-block="hero" className="site-container pt-4 md:pt-6">
            <div
                className={cn(
                    'relative isolate flex min-h-[360px] items-center overflow-hidden rounded-3xl bg-brand md:min-h-[440px]',
                    image ? 'text-white' : 'text-brand-foreground',
                )}
            >
                {image && (
                    <>
                        <img
                            src={image}
                            alt=""
                            className="absolute inset-0 -z-20 size-full object-cover"
                            fetchPriority="high"
                        />
                        <div className="absolute inset-0 -z-10 from-[#0a1228]/90 via-[#0a1228]/60 to-[#0a1228]/15 ltr:bg-linear-to-r rtl:bg-linear-to-l" />
                    </>
                )}
                {!image && (
                    <div
                        aria-hidden="true"
                        className="absolute -end-24 -top-24 -z-10 size-96 rounded-full bg-white/10 blur-2xl"
                    />
                )}
                <div className="grid max-w-2xl gap-5 px-6 py-12 md:px-14 md:py-16">
                    {block.eyebrow && (
                        <span className="w-fit rounded-full bg-white/15 px-3 py-1 text-sm font-semibold">
                            {block.eyebrow}
                        </span>
                    )}
                    {block.heading && (
                        <Tag
                            data-brand-heading=""
                            className="text-3xl leading-tight font-bold md:text-5xl"
                        >
                            {block.heading}
                        </Tag>
                    )}
                    <div className="grid gap-3 text-lg opacity-90">
                        <Paragraphs text={block.body} />
                    </div>
                    {(block.cta_label || block.cta2_label) && (
                        <div className="flex flex-wrap gap-3 pt-1">
                            {block.cta_label && block.cta_href && (
                                <Button
                                    asChild
                                    size="xl"
                                    variant="brand-accent"
                                >
                                    <SectionLink href={block.cta_href}>
                                        {block.cta_label}
                                    </SectionLink>
                                </Button>
                            )}
                            {block.cta2_label && block.cta2_href && (
                                <Button
                                    asChild
                                    size="xl"
                                    className="bg-white text-brand hover:bg-white/90"
                                >
                                    <SectionLink href={block.cta2_href}>
                                        {block.cta2_label}
                                    </SectionLink>
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}
