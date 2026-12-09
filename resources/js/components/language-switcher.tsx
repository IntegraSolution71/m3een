import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { update } from '@/routes/locale';

const labels: Record<string, string> = {
    ar: 'العربية',
    en: 'English',
};

/** Switches between Arabic and English; the choice is kept for the session and the account. */
export function LanguageSwitcher({ className }: { className?: string }) {
    const { locale, locales } = usePage().props;
    const next = locales.find((l) => l !== locale) ?? 'ar';

    return (
        <Button
            type="button"
            variant="ghost"
            size="sm"
            className={cn('gap-2', className)}
            lang={next}
            onClick={() =>
                router.post(
                    update.url(),
                    { locale: next },
                    { preserveScroll: true },
                )
            }
            data-test="language-switcher"
        >
            <Languages className="size-4" />
            {labels[next] ?? next}
        </Button>
    );
}
