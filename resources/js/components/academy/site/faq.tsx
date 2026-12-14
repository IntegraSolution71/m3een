import { ChevronDown } from 'lucide-react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import type { PageBlock } from './types';

/** Questions and answers; native <details> so it works without script. */
export function AcademyFaq({ block }: { block: PageBlock }) {
    const { t } = useTrans();
    const faqs = block.faqs ?? [];

    if (faqs.length === 0) {
        return null;
    }

    return (
        <section data-block="faq" className="site-container site-section">
            <SectionHeading
                title={block.heading || t('Frequently asked questions')}
                description={block.body}
            />
            <div className="grid gap-3">
                {faqs.map((f, i) => (
                    <details
                        key={i}
                        className="group rounded-2xl border bg-card px-5 shadow-xs open:shadow-sm"
                    >
                        <summary className="flex cursor-pointer list-none items-center justify-between gap-4 py-4 font-semibold [&::-webkit-details-marker]:hidden">
                            {f.question}
                            <ChevronDown
                                className="size-5 shrink-0 text-muted-foreground transition group-open:rotate-180"
                                aria-hidden="true"
                            />
                        </summary>
                        <p className="pb-5 whitespace-pre-line text-muted-foreground">
                            {f.answer}
                        </p>
                    </details>
                ))}
            </div>
        </section>
    );
}
