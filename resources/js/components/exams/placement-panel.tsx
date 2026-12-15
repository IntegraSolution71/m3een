import { router } from '@inertiajs/react';
import { Copy, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Field, textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';
import { bands as saveBands } from '@/routes/manage/assessments';

export type PlacementBandRow = {
    min_percent: number;
    label: string;
    message: string | null;
    course_ids: string[];
};

export type PlacementProps = {
    url: string;
    bands: PlacementBandRow[];
    courses: { id: string; title: string }[];
    results: {
        id: string;
        percent: number;
        band: string | null;
        name: string | null;
        email: string | null;
        taken_at: string;
    }[];
    results_count: number;
};

/**
 * A placement test's public link, its score bands with suggested courses,
 * and who took it.
 */
export function PlacementPanel({
    courseId,
    assessmentId,
    published,
    canManage,
    placement,
}: {
    courseId: string;
    assessmentId: string;
    published: boolean;
    canManage: boolean;
    placement: PlacementProps;
}) {
    const { t, locale } = useTrans();
    const [bands, setBands] = useState<PlacementBandRow[]>(placement.bands);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [copied, setCopied] = useState(false);
    const change = (i: number, patch: Partial<PlacementBandRow>) =>
        setBands((all) =>
            all.map((b, j) => (j === i ? { ...b, ...patch } : b)),
        );

    return (
        <>
            <Card data-test="placement-link">
                <CardHeader>
                    <CardTitle>{t('Placement test link')}</CardTitle>
                    <CardDescription>
                        {published
                            ? t(
                                  'Share this link on your site, WhatsApp or Facebook. Visitors take the test without an account and see the courses you suggest for their score.',
                              )
                            : t(
                                  'Publish the test to open this link to visitors.',
                              )}
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-wrap items-center gap-2">
                    <code
                        dir="ltr"
                        className="min-w-0 flex-1 truncate rounded bg-muted px-2 py-1 text-sm"
                    >
                        {placement.url}
                    </code>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            void navigator.clipboard?.writeText(placement.url);
                            setCopied(true);
                        }}
                    >
                        <Copy className="size-4" />
                        {copied ? t('Copied') : t('Copy')}
                    </Button>
                </CardContent>
            </Card>

            <Card data-test="placement-bands">
                <CardHeader>
                    <CardTitle>{t('Score bands')}</CardTitle>
                    <CardDescription>
                        {t(
                            'Each band starts at a score and runs up to the next band. The visitor sees the band’s name, your message and the courses you pick.',
                        )}
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4">
                    {bands.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t('No bands yet: visitors only see their score.')}
                        </p>
                    )}
                    {bands.map((b, i) => (
                        <fieldset
                            key={i}
                            disabled={!canManage}
                            className="grid gap-3 rounded-lg border p-3"
                        >
                            <div className="grid gap-3 sm:grid-cols-[8rem_1fr_auto] sm:items-end">
                                <Field
                                    id={`band-${i}-min`}
                                    label={t('From score (%)')}
                                    error={errors[`bands.${i}.min_percent`]}
                                >
                                    <Input
                                        id={`band-${i}-min`}
                                        type="number"
                                        min={0}
                                        max={100}
                                        value={b.min_percent}
                                        onChange={(e) =>
                                            change(i, {
                                                min_percent: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    id={`band-${i}-label`}
                                    label={t('Band name')}
                                    error={errors[`bands.${i}.label`]}
                                >
                                    <Input
                                        id={`band-${i}-label`}
                                        value={b.label}
                                        maxLength={120}
                                        placeholder={t('e.g. Beginner')}
                                        onChange={(e) =>
                                            change(i, { label: e.target.value })
                                        }
                                    />
                                </Field>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="text-destructive"
                                    onClick={() =>
                                        setBands((all) =>
                                            all.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                    {t('Remove')}
                                </Button>
                            </div>
                            <Field
                                id={`band-${i}-message`}
                                label={t('Message (optional)')}
                                error={errors[`bands.${i}.message`]}
                            >
                                <textarea
                                    id={`band-${i}-message`}
                                    className={textareaClass}
                                    maxLength={2000}
                                    value={b.message ?? ''}
                                    onChange={(e) =>
                                        change(i, { message: e.target.value })
                                    }
                                />
                            </Field>
                            <div className="grid gap-2">
                                <span className="text-sm font-medium">
                                    {t('Suggested courses')}
                                </span>
                                {placement.courses.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('Publish a course to suggest it.')}
                                    </p>
                                ) : (
                                    <div className="grid max-h-48 gap-1 overflow-y-auto rounded-md border p-2">
                                        {placement.courses.map((c) => (
                                            <label
                                                key={c.id}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="size-4"
                                                    checked={b.course_ids.includes(
                                                        c.id,
                                                    )}
                                                    onChange={(e) =>
                                                        change(i, {
                                                            course_ids: e.target
                                                                .checked
                                                                ? [
                                                                      ...b.course_ids,
                                                                      c.id,
                                                                  ]
                                                                : b.course_ids.filter(
                                                                      (x) =>
                                                                          x !==
                                                                          c.id,
                                                                  ),
                                                        })
                                                    }
                                                />
                                                {c.title}
                                            </label>
                                        ))}
                                    </div>
                                )}
                                <InputError
                                    message={errors[`bands.${i}.course_ids`]}
                                />
                            </div>
                        </fieldset>
                    ))}
                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={bands.length >= 10}
                                onClick={() =>
                                    setBands((all) => [
                                        ...all,
                                        {
                                            min_percent:
                                                all.length === 0
                                                    ? 0
                                                    : Math.min(
                                                          100,
                                                          Math.max(
                                                              ...all.map(
                                                                  (x) =>
                                                                      x.min_percent,
                                                              ),
                                                          ) + 25,
                                                      ),
                                            label: '',
                                            message: null,
                                            course_ids: [],
                                        },
                                    ])
                                }
                            >
                                <Plus className="size-4" />
                                {t('Add band')}
                            </Button>
                            <Button
                                type="button"
                                disabled={saving}
                                data-test="save-bands"
                                onClick={() =>
                                    router.put(
                                        saveBands.url({
                                            course: courseId,
                                            assessment: assessmentId,
                                        }),
                                        { bands },
                                        {
                                            preserveScroll: true,
                                            onStart: () => setSaving(true),
                                            onFinish: () => setSaving(false),
                                            onError: (e) => setErrors(e),
                                            onSuccess: () => setErrors({}),
                                        },
                                    )
                                }
                            >
                                {t('Save bands')}
                            </Button>
                        </div>
                    )}
                    <InputError message={errors.bands} />
                </CardContent>
            </Card>

            <Card data-test="placement-results">
                <CardHeader>
                    <CardTitle>
                        {t('Results (:count)', {
                            count: String(placement.results_count),
                        })}
                    </CardTitle>
                    <CardDescription>
                        {t(
                            'The latest 50. Visitors appear by name once they sign up.',
                        )}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {placement.results.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('Nobody has taken the test yet.')}
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-start">
                                    <tr>
                                        <th className="p-2 text-start">
                                            {t('Who')}
                                        </th>
                                        <th className="p-2 text-start">
                                            {t('Score')}
                                        </th>
                                        <th className="p-2 text-start">
                                            {t('Band')}
                                        </th>
                                        <th className="p-2 text-start">
                                            {t('Date')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {placement.results.map((r) => (
                                        <tr key={r.id} className="border-t">
                                            <td className="p-2">
                                                {r.name ?? t('Visitor')}
                                                {r.email && (
                                                    <span
                                                        dir="ltr"
                                                        className="block text-xs text-muted-foreground"
                                                    >
                                                        {r.email}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="p-2" dir="ltr">
                                                {r.percent}%
                                            </td>
                                            <td className="p-2">
                                                {r.band ?? '—'}
                                            </td>
                                            <td className="p-2">
                                                {formatDateTime(
                                                    r.taken_at,
                                                    locale,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>
        </>
    );
}
