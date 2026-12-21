import { Bot, Loader2, Send } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { assistant as assistantRoute } from '@/routes/learn';

export type StudyAssistantProps = {
    available: boolean;
    reason: string | null;
    left: number;
};

type Turn = { role: 'user' | 'assistant'; content: string };

const ERRORS: Record<string, string> = {
    daily_cap:
        'You have used all your study assistant questions for today. Try again tomorrow.',
    no_credits:
        'The study assistant is resting until next month. Ask your teacher in the lesson questions instead.',
    turned_off: 'The study assistant is not available now.',
};

/** Questions about the course, answered by AI from the course's own lessons. */
export function StudyAssistant({
    assistant,
    courseSlug,
    lessonId,
}: {
    assistant: StudyAssistantProps;
    courseSlug: string;
    lessonId: string;
}) {
    const { t } = useTrans();
    const [turns, setTurns] = useState<Turn[]>([]);
    const [question, setQuestion] = useState('');
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(assistant.left);
    const [note, setNote] = useState<string | null>(
        assistant.available ? null : (ERRORS[assistant.reason ?? ''] ?? null),
    );
    const canAsk = assistant.available && left > 0;

    const ask = async (e: React.FormEvent) => {
        e.preventDefault();
        const text = question.trim();
        if (text.length < 2 || busy) {
            return;
        }
        setBusy(true);
        setNote(null);
        try {
            const res = await fetch(
                assistantRoute.url({ course: courseSlug, lesson: lessonId }),
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(
                            document.cookie.match(
                                /(?:^|; )XSRF-TOKEN=([^;]+)/,
                            )?.[1] ?? '',
                        ),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        question: text,
                        history: turns.slice(-6),
                    }),
                },
            );
            const data = (await res.json().catch(() => ({}))) as {
                answer?: string;
                left?: number;
                error?: string;
            };
            if (res.ok && typeof data.answer === 'string') {
                setTurns((all) => [
                    ...all,
                    { role: 'user', content: text },
                    { role: 'assistant', content: data.answer as string },
                ]);
                setQuestion('');
                setLeft(data.left ?? left - 1);
            } else {
                if (data.error === 'daily_cap') {
                    setLeft(0);
                }
                setNote(
                    ERRORS[data.error ?? ''] ??
                        'The assistant did not answer. Try again in a minute.',
                );
            }
        } catch {
            setNote('The assistant did not answer. Try again in a minute.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <section
            data-test="study-assistant"
            className="grid gap-3 rounded-xl border p-4"
        >
            <h2 className="flex items-center gap-2 font-semibold">
                <Bot className="size-5" />
                {t('Study assistant')}
            </h2>
            <p className="text-sm text-muted-foreground">
                {t(
                    'Ask about this course. The assistant answers from the course lessons only and can make mistakes; for anything important, ask your teacher.',
                )}
            </p>

            {turns.length > 0 && (
                <ol className="grid gap-2" aria-live="polite">
                    {turns.map((turn, i) => (
                        <li
                            key={i}
                            className={
                                turn.role === 'user'
                                    ? 'ms-8 rounded-lg bg-primary/10 p-3 text-sm whitespace-pre-line'
                                    : 'me-8 rounded-lg bg-muted p-3 text-sm leading-relaxed whitespace-pre-line'
                            }
                        >
                            {turn.content}
                        </li>
                    ))}
                </ol>
            )}

            {note && (
                <p role="status" className="text-sm text-muted-foreground">
                    {t(note)}
                </p>
            )}

            {canAsk && (
                <form onSubmit={ask} className="grid gap-2">
                    <textarea
                        className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm"
                        aria-label={t('Your question')}
                        placeholder={t('Your question')}
                        maxLength={1000}
                        value={question}
                        onChange={(e) => setQuestion(e.target.value)}
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={busy || question.trim().length < 2}
                        >
                            {busy ? (
                                <Loader2 className="size-4 animate-spin" />
                            ) : (
                                <Send className="size-4" />
                            )}
                            {t('Ask')}
                        </Button>
                        <span className="text-xs text-muted-foreground">
                            {t(':count questions left today', {
                                count: String(left),
                            })}
                        </span>
                    </div>
                </form>
            )}
        </section>
    );
}
