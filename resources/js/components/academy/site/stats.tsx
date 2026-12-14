import { useTrans } from '@/lib/i18n';
import type { PageBlock, StatKey } from './types';

const labels: Record<StatKey, string> = {
    courses: 'Courses',
    lessons: 'Lessons',
    students: 'Students',
    teachers: 'Teachers',
};

/** Live figures from the academy's records; nothing typed by hand. */
export function AcademyStats({
    block,
    stats,
}: {
    block: PageBlock;
    stats: Partial<Record<StatKey, number>>;
}) {
    const { t, locale } = useTrans();
    const entries = Object.entries(stats) as [StatKey, number][];
    const number = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-US');

    if (entries.length === 0) {
        return null;
    }

    return (
        <section data-block="stats" className="site-container site-section">
            {block.heading && (
                <h2
                    data-brand-heading=""
                    className="mb-6 text-center text-2xl font-bold text-brand md:text-3xl"
                >
                    {block.heading}
                </h2>
            )}
            <dl className="grid grid-cols-2 gap-4 rounded-3xl bg-brand p-6 text-brand-foreground md:grid-cols-4 md:p-10">
                {entries.map(([key, value]) => (
                    <div key={key} className="grid gap-1 text-center">
                        <dt className="order-2 text-sm opacity-80">
                            {t(labels[key])}
                        </dt>
                        <dd className="order-1 text-3xl font-bold md:text-4xl">
                            {number.format(value)}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
