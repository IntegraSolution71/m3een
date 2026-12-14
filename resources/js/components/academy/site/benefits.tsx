import {
    Award,
    BookOpenCheck,
    CalendarClock,
    CheckCircle2,
    ClipboardCheck,
    MonitorPlay,
    Users,
    Video,
} from 'lucide-react';
import { SectionHeading } from '@/components/ui/section-heading';
import { useTrans } from '@/lib/i18n';
import type { PageBlock } from './types';

const icons = [
    MonitorPlay,
    Video,
    ClipboardCheck,
    Award,
    Users,
    CalendarClock,
    BookOpenCheck,
    CheckCircle2,
];

/** "Why choose us": the academy's selling points as icon cards. */
export function AcademyBenefits({ block }: { block: PageBlock }) {
    const { t } = useTrans();
    const items = block.items ?? [];

    if (items.length === 0) {
        return null;
    }

    return (
        <section data-block="features" className="site-container site-section">
            <SectionHeading
                title={block.heading || t('Why learn with us')}
                description={block.body}
            />
            <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {items.map((item, i) => {
                    const Icon = icons[i % icons.length];

                    return (
                        <li
                            key={i}
                            className="flex items-start gap-4 rounded-2xl border bg-card p-5 shadow-xs"
                        >
                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand">
                                <Icon className="size-5" aria-hidden="true" />
                            </span>
                            <span className="pt-2 font-medium">{item}</span>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
