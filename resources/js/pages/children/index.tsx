import { Head, Link } from '@inertiajs/react';
import { Baby } from 'lucide-react';
import { useTrans } from '@/lib/i18n';
import { index, show } from '@/routes/children';
import { index as family } from '@/routes/family';

type Props = {
    linked: {
        id: string;
        name: string;
        active_courses: number;
        completed_courses: number;
    }[];
};

/** A parent's linked children. */
export default function Children({ linked }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('My children')} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('My children')}</h1>
                {linked.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <Baby className="size-10" />
                        <p>
                            {t(
                                'No children are linked to your account yet. Ask the academy to link them, or enter your child’s code.',
                            )}
                        </p>
                        <Link
                            href={family()}
                            className="font-medium text-foreground underline-offset-4 hover:underline"
                        >
                            {t('Enter a code')}
                        </Link>
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {linked.map((c) => (
                            <Link
                                key={c.id}
                                href={show(c.id)}
                                className="grid gap-1 rounded-xl border bg-card p-4 hover:border-[var(--brand-primary)]"
                            >
                                <span className="font-semibold">{c.name}</span>
                                <span className="text-sm text-muted-foreground">
                                    {t(
                                        ':active active courses, :completed completed',
                                        {
                                            active: c.active_courses,
                                            completed: c.completed_courses,
                                        },
                                    )}
                                </span>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

Children.layout = {
    breadcrumbs: [{ title: 'My children', href: index() }],
};
