import { Head, router, useForm } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { StatusNote } from '@/components/people/status-note';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { test as testAi, update } from '@/routes/manage/ai';

type Status = {
    available: boolean;
    reason:
        | 'not_configured'
        | 'not_in_plan'
        | 'turned_off'
        | 'no_credits'
        | null;
    configured: boolean;
    in_plan: boolean;
    enabled: boolean;
    credits_limit: number | null;
    credits_used: number;
    credits_left: number | null;
    student_daily_cap: number;
};

type Props = {
    status: Status;
    usage: { feature: string; calls: number; credits: number }[];
    parentSummaries: boolean;
};

const reasons: Record<NonNullable<Status['reason']>, string> = {
    not_configured: 'AI is not set up on M3een yet.',
    not_in_plan: 'Your plan does not include AI features.',
    turned_off: 'AI features are turned off for your academy.',
    no_credits: "This month's AI credits are used up.",
};

/** The academy's AI switch, the students' daily cap and this month's credits. */
export default function AiSettings({ status, usage, parentSummaries }: Props) {
    const { t } = useTrans();
    const form = useForm({
        enabled: status.enabled,
        student_daily_cap: status.student_daily_cap,
        parent_summaries: parentSummaries,
    });

    return (
        <>
            <Head title={t('AI features')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="flex items-center gap-2 text-xl font-semibold">
                        <Sparkles className="size-5" />
                        {t('AI features')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            "AI features use Anthropic's Claude through M3een. Course material is sent to the model only to answer the request; names, e-mail addresses and phone numbers are never sent, and M3een keeps only the number of credits used, not the text.",
                        )}
                    </p>
                </div>

                <StatusNote
                    messages={{
                        'ai-settings-saved': 'Saved.',
                        'ai-test-ok': 'AI answered. It works for your academy.',
                        'ai-test-failed':
                            'AI did not answer. Try again in a few minutes.',
                        'ai-unavailable-not_configured': reasons.not_configured,
                        'ai-unavailable-not_in_plan': reasons.not_in_plan,
                        'ai-unavailable-turned_off': reasons.turned_off,
                        'ai-unavailable-no_credits': reasons.no_credits,
                    }}
                />

                <Card>
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            {t('Credits this month')}
                            <Badge
                                variant={
                                    status.available ? 'default' : 'secondary'
                                }
                            >
                                {status.available ? t('On') : t('Off')}
                            </Badge>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3 text-sm">
                        {status.reason && (
                            <p className="text-muted-foreground">
                                {t(reasons[status.reason])}
                            </p>
                        )}
                        <p data-test="ai-credits">
                            {status.credits_limit === null
                                ? t(':used credits used (no limit)', {
                                      used: status.credits_used,
                                  })
                                : t(':used of :limit credits used', {
                                      used: status.credits_used,
                                      limit: status.credits_limit,
                                  })}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {t(
                                'One credit is US$0.01 of AI model cost. Credits renew on the first day of each month; an AI add-on in Plan and billing adds more.',
                            )}
                        </p>
                        {usage.length > 0 && (
                            <table className="w-full">
                                <thead className="text-muted-foreground">
                                    <tr>
                                        <th className="py-1 text-start font-medium">
                                            {t('Feature')}
                                        </th>
                                        <th className="py-1 text-start font-medium">
                                            {t('Requests')}
                                        </th>
                                        <th className="py-1 text-start font-medium">
                                            {t('Credits')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {usage.map((u) => (
                                        <tr
                                            key={u.feature}
                                            className="border-t"
                                        >
                                            <td className="py-1">
                                                {t(`ai_feature.${u.feature}`)}
                                            </td>
                                            <td className="py-1">{u.calls}</td>
                                            <td className="py-1" dir="ltr">
                                                {u.credits}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Settings')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            className="grid gap-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.submit(update(), { preserveScroll: true });
                            }}
                        >
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.enabled}
                                    onCheckedChange={(v) =>
                                        form.setData('enabled', v === true)
                                    }
                                />
                                {t('Turn on AI features for this academy')}
                            </label>
                            <label className="grid gap-1 text-sm">
                                {t(
                                    'Questions a student may ask the study assistant per day',
                                )}
                                <Input
                                    type="number"
                                    min={0}
                                    max={200}
                                    dir="ltr"
                                    className="w-24"
                                    value={form.data.student_daily_cap}
                                    onChange={(e) =>
                                        form.setData(
                                            'student_daily_cap',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </label>
                            <label className="flex items-start gap-2 text-sm">
                                <Checkbox
                                    className="mt-0.5"
                                    checked={form.data.parent_summaries}
                                    onCheckedChange={(v) =>
                                        form.setData(
                                            'parent_summaries',
                                            v === true,
                                        )
                                    }
                                />
                                <span>
                                    {t(
                                        "Send parents a weekly AI summary of their child's learning (every Thursday evening; uses credits for each student with a linked parent)",
                                    )}
                                </span>
                            </label>
                            {form.errors.student_daily_cap && (
                                <p className="text-sm text-destructive">
                                    {form.errors.student_daily_cap}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                <Button disabled={form.processing}>
                                    {t('Save')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={!status.available}
                                    onClick={() =>
                                        router.post(
                                            testAi.url(),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {t('Test AI')}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
