import { router, useForm } from '@inertiajs/react';
import { FileText, RefreshCw, Sparkles } from 'lucide-react';
import { useEffect } from 'react';
import { selectClass, textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { useTrans } from '@/lib/i18n';
import {
    generate as generateSummary,
    update as updateSummary,
} from '@/routes/manage/lessons/summary';
import {
    refresh as refreshTranscript,
    request as requestTranscript,
    update as updateTranscript,
} from '@/routes/manage/lessons/transcript';

export type LessonAiProps = {
    available: boolean;
    reason: string | null;
    languages: string[];
    transcript: string | null;
    transcript_status: 'requested' | 'ready' | 'failed' | null;
    transcript_language: string | null;
    can_transcribe: boolean;
    transcribe_credits: number | null;
    summary: string | null;
    summary_published: boolean;
    can_summarise: boolean;
};

const LANGUAGE_NAMES: Record<string, string> = {
    ar: 'Arabic',
    en: 'English',
    fr: 'French',
    de: 'German',
    es: 'Spanish',
    tr: 'Turkish',
};

/** The lesson's video transcript and its AI summary (draft until published). */
export function LessonAi({
    ai,
    courseId,
    lessonId,
    isVideo,
}: {
    ai: LessonAiProps;
    courseId: string;
    lessonId: string;
    isVideo: boolean;
}) {
    const { t, locale } = useTrans();
    const params = { course: courseId, lesson: lessonId };
    const request = useForm({
        language: ai.transcript_language ?? (locale === 'en' ? 'en' : 'ar'),
    });
    const transcript = useForm({ transcript: ai.transcript ?? '' });
    const summary = useForm({
        summary: ai.summary ?? '',
        published: ai.summary_published,
    });
    // A new AI draft or transcript arrives as fresh page props.
    useEffect(() => {
        transcript.setData('transcript', ai.transcript ?? '');
    }, [ai.transcript]);
    useEffect(() => {
        summary.setData({
            summary: ai.summary ?? '',
            published: ai.summary_published,
        });
    }, [ai.summary, ai.summary_published]);
    const aiShown = ai.available || ai.reason === 'no_credits';

    return (
        <Card data-test="lesson-ai">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <FileText className="size-5" />
                    {t('Transcript and summary')}
                </CardTitle>
                <CardDescription>
                    {t(
                        'The transcript is the text of what is said in the video. Students do not see it; AI uses it to write the summary and questions. Students see the summary only once you publish it.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-5">
                <StatusNote
                    messages={{
                        'transcript-requested':
                            'Transcription started. The transcript appears here when it is ready, usually within a few minutes.',
                        'transcript-ready': 'The transcript is ready.',
                        'transcript-not-ready':
                            'The transcript is not ready yet. Try again in a few minutes.',
                        'transcript-failed':
                            'The video service did not accept the request. Try again later.',
                        'transcript-saved': 'Transcript saved.',
                        'summary-drafted':
                            'A summary draft is ready. Check it, edit it, then publish it.',
                        'summary-failed':
                            'AI did not answer. Try again in a few minutes.',
                        'summary-saved': 'Summary saved.',
                        'ai-unavailable-no_credits':
                            "This month's AI credits are used up.",
                        'ai-unavailable-turned_off':
                            'AI features are turned off for your academy.',
                    }}
                />

                <section className="grid gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-medium">{t('Transcript')}</h3>
                        {ai.transcript_status && (
                            <Badge variant="outline">
                                {t(`transcript_status.${ai.transcript_status}`)}
                            </Badge>
                        )}
                    </div>

                    {isVideo && aiShown && ai.can_transcribe && (
                        <form
                            className="flex flex-wrap items-end gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                request.post(requestTranscript.url(params), {
                                    preserveScroll: true,
                                });
                            }}
                        >
                            <label className="grid gap-1 text-sm">
                                {t('Spoken language')}
                                <select
                                    className={selectClass}
                                    value={request.data.language}
                                    onChange={(e) =>
                                        request.setData(
                                            'language',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {ai.languages.map((l) => (
                                        <option key={l} value={l}>
                                            {t(LANGUAGE_NAMES[l] ?? l)}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={
                                    !ai.available ||
                                    request.processing ||
                                    ai.transcript_status === 'requested'
                                }
                            >
                                <Sparkles className="size-4" />
                                {ai.transcript
                                    ? t('Transcribe again')
                                    : t('Transcribe the video')}
                            </Button>
                            {ai.transcript_status === 'requested' && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() =>
                                        router.post(
                                            refreshTranscript.url(params),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <RefreshCw className="size-4" />
                                    {t('Check again')}
                                </Button>
                            )}
                            {ai.transcribe_credits !== null && (
                                <p className="w-full text-xs text-muted-foreground">
                                    {t('Uses about :credits AI credits.', {
                                        credits: String(ai.transcribe_credits),
                                    })}
                                </p>
                            )}
                        </form>
                    )}

                    <form
                        className="grid gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            transcript.put(updateTranscript.url(params), {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <textarea
                            className={textareaClass}
                            rows={6}
                            aria-label={t('Transcript')}
                            placeholder={t(
                                'Type or paste what is said in the video, or let AI transcribe it.',
                            )}
                            value={transcript.data.transcript}
                            onChange={(e) =>
                                transcript.setData('transcript', e.target.value)
                            }
                        />
                        <InputError message={transcript.errors.transcript} />
                        <Button
                            type="submit"
                            variant="outline"
                            className="w-fit"
                            disabled={transcript.processing}
                        >
                            {t('Save transcript')}
                        </Button>
                    </form>
                </section>

                <section className="grid gap-3">
                    <h3 className="font-medium">{t('Lesson summary')}</h3>
                    {aiShown && (
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={!ai.available || !ai.can_summarise}
                                onClick={() =>
                                    router.post(
                                        generateSummary.url(params),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Sparkles className="size-4" />
                                {ai.summary
                                    ? t('Write a new summary with AI')
                                    : t('Write a summary with AI')}
                            </Button>
                            {!ai.can_summarise && (
                                <span className="text-xs text-muted-foreground">
                                    {t(
                                        'Add lesson text or a transcript first.',
                                    )}
                                </span>
                            )}
                        </div>
                    )}
                    <form
                        className="grid gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            summary.put(updateSummary.url(params), {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <textarea
                            className={textareaClass}
                            rows={8}
                            aria-label={t('Lesson summary')}
                            value={summary.data.summary}
                            onChange={(e) =>
                                summary.setData('summary', e.target.value)
                            }
                        />
                        <InputError message={summary.errors.summary} />
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={summary.data.published}
                                onCheckedChange={(v) =>
                                    summary.setData('published', v === true)
                                }
                            />
                            {t('Show the summary to students')}
                        </label>
                        <Button
                            type="submit"
                            className="w-fit"
                            disabled={summary.processing}
                        >
                            {t('Save summary')}
                        </Button>
                    </form>
                </section>
            </CardContent>
        </Card>
    );
}
