import { Link } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTrans } from '@/lib/i18n';
import { suggestions as suggestionsRoute } from '@/routes/learn';
import { show } from '@/routes/site/courses';

type Suggestion = {
    slug: string;
    title: string;
    cover_url: string | null;
    reason: string;
};

/** Up to three suggested next courses, loaded after the page shows. */
export function CourseSuggestions() {
    const { t } = useTrans();
    const [items, setItems] = useState<Suggestion[]>([]);

    useEffect(() => {
        let alive = true;
        fetch(suggestionsRoute.url(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((res) => (res.ok ? res.json() : { suggestions: [] }))
            .then((data: { suggestions?: Suggestion[] }) => {
                if (alive) {
                    setItems(data.suggestions ?? []);
                }
            })
            .catch(() => undefined);

        return () => {
            alive = false;
        };
    }, []);

    if (items.length === 0) {
        return null;
    }

    return (
        <section data-test="course-suggestions" className="grid gap-3">
            <h2 className="flex items-center gap-2 font-semibold">
                <Sparkles className="size-4" />
                {t('Suggested for you')}
            </h2>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {items.map((s) => (
                    <Link
                        key={s.slug}
                        href={show(s.slug)}
                        className="flex gap-3 rounded-xl border bg-card p-3 hover:bg-muted"
                    >
                        {s.cover_url && (
                            <img
                                src={s.cover_url}
                                alt=""
                                className="aspect-video w-24 shrink-0 rounded-md object-cover"
                            />
                        )}
                        <div className="grid content-start gap-1">
                            <span className="font-medium">{s.title}</span>
                            <span className="text-sm text-muted-foreground">
                                {s.reason}
                            </span>
                        </div>
                    </Link>
                ))}
            </div>
        </section>
    );
}
