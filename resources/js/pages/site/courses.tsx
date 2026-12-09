import { Head } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { useTrans } from '@/lib/i18n';

/** The academy's course catalogue. Courses arrive with phase 4. */
export default function SiteCourses() {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Courses')} />
            <section className="mx-auto max-w-6xl px-4 py-12">
                <h1 className="mb-8 text-3xl font-bold">{t('Courses')}</h1>
                <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                    <BookOpen className="size-10 text-[var(--brand-primary)]" />
                    <p>{t('New courses are coming soon.')}</p>
                </div>
            </section>
        </>
    );
}
