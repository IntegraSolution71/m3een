import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';

const errors: Record<string, string> = {
    no_credits: "This month's AI credits are used up.",
    turned_off: 'AI features are turned off for your academy.',
    blank: 'The answer is blank.',
};

/**
 * Asks AI for a suggested score and feedback on one essay answer and hands
 * them to the grading form. The grader reviews and saves as usual.
 */
export function AiFeedbackButton({
    url,
    onSuggest,
}: {
    url: string;
    onSuggest: (s: { score: number; feedback: string }) => void;
}) {
    const { t } = useTrans();
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);

    const ask = async () => {
        setBusy(true);
        setNote(null);
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(
                        document.cookie.match(
                            /(?:^|; )XSRF-TOKEN=([^;]+)/,
                        )?.[1] ?? '',
                    ),
                },
                credentials: 'same-origin',
            });
            const data = (await res.json().catch(() => ({}))) as {
                score?: number;
                feedback?: string;
                error?: string;
            };
            if (
                res.ok &&
                typeof data.score === 'number' &&
                typeof data.feedback === 'string'
            ) {
                onSuggest({ score: data.score, feedback: data.feedback });
                setNote('AI suggestion filled in. Check it before saving.');
            } else {
                setNote(
                    errors[data.error ?? ''] ??
                        'AI did not answer. Try again in a few minutes.',
                );
            }
        } catch {
            setNote('AI did not answer. Try again in a few minutes.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={busy}
                onClick={() => void ask()}
            >
                <Sparkles className="size-4" />
                {busy ? t('Asking AI…') : t('Suggest with AI')}
            </Button>
            {note && (
                <span className="text-xs text-muted-foreground" role="status">
                    {t(note)}
                </span>
            )}
        </div>
    );
}
