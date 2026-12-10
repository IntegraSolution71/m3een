import { Link } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

export type PageBlock = {
    type: 'hero' | 'text' | 'features' | 'cta';
    heading?: string | null;
    body?: string | null;
    cta_label?: string | null;
    cta_href?: string | null;
    items?: string[] | null;
};

/** Text is rendered as text (React escapes it); line breaks are kept. */
function Paragraphs({ text }: { text?: string | null }) {
    if (!text) {
        return null;
    }

    return (
        <>
            {text.split(/\n{2,}/).map((p, i) => (
                <p key={i} className="whitespace-pre-line">
                    {p}
                </p>
            ))}
        </>
    );
}

function Cta({ label, href }: { label?: string | null; href?: string | null }) {
    if (!label || !href) {
        return null;
    }

    const external = href.startsWith('https://');

    return (
        <Button
            asChild
            size="lg"
            className="bg-[var(--brand-accent)] text-[var(--brand-accent-foreground)] hover:bg-[var(--brand-accent)]/90"
        >
            {external ? (
                <a href={href} rel="noopener noreferrer" target="_blank">
                    {label}
                </a>
            ) : (
                <Link href={href}>{label}</Link>
            )}
        </Button>
    );
}

export function PageBlocks({ blocks }: { blocks: PageBlock[] }) {
    return (
        <>
            {blocks.map((block, i) => {
                switch (block.type) {
                    case 'hero':
                        return (
                            <section
                                key={i}
                                data-block="hero"
                                className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                            >
                                <div className="mx-auto flex max-w-6xl flex-col items-start gap-5 px-4 py-16 md:py-24">
                                    <h1 className="max-w-3xl text-3xl leading-tight font-bold md:text-5xl">
                                        {block.heading}
                                    </h1>
                                    <div className="max-w-2xl text-lg opacity-90">
                                        <Paragraphs text={block.body} />
                                    </div>
                                    <Cta
                                        label={block.cta_label}
                                        href={block.cta_href}
                                    />
                                </div>
                            </section>
                        );
                    case 'features':
                        return (
                            <section
                                key={i}
                                data-block="features"
                                className="mx-auto max-w-6xl px-4 py-12"
                            >
                                {block.heading && (
                                    <h2 className="mb-6 text-2xl font-semibold">
                                        {block.heading}
                                    </h2>
                                )}
                                <ul className="grid gap-4 md:grid-cols-3">
                                    {(block.items ?? []).map((item, j) => (
                                        <li
                                            key={j}
                                            className="flex items-start gap-3 rounded-lg border p-4"
                                        >
                                            <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-[var(--brand-primary)]" />
                                            <span>{item}</span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        );
                    case 'cta':
                        return (
                            <section
                                key={i}
                                data-block="cta"
                                className="mx-auto max-w-6xl px-4 py-12"
                            >
                                <div className="flex flex-col items-start gap-4 rounded-xl border bg-muted/40 p-8">
                                    {block.heading && (
                                        <h2 className="text-2xl font-semibold">
                                            {block.heading}
                                        </h2>
                                    )}
                                    <div className="text-muted-foreground">
                                        <Paragraphs text={block.body} />
                                    </div>
                                    <Cta
                                        label={block.cta_label}
                                        href={block.cta_href}
                                    />
                                </div>
                            </section>
                        );
                    default:
                        return (
                            <section
                                key={i}
                                data-block="text"
                                className="mx-auto grid max-w-3xl gap-4 px-4 py-12 leading-relaxed"
                            >
                                {block.heading && (
                                    <h2 className="text-2xl font-semibold">
                                        {block.heading}
                                    </h2>
                                )}
                                <Paragraphs text={block.body} />
                            </section>
                        );
                }
            })}
        </>
    );
}
