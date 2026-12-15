import { router, usePage } from '@inertiajs/react';
import { GraduationCap } from 'lucide-react';
import { useState } from 'react';
import { textareaClass } from '@/components/academy/field';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { update } from '@/routes/manage/students/grades';

/**
 * The school grades the academy teaches, one per line. With grades,
 * sign-up asks for the student's grade and the catalogue opens on it.
 */
export function GradesSetting({ grades }: { grades: string[] }) {
    const { t } = useTrans();
    const { flash, errors } = usePage().props as {
        flash: { status?: string | null };
        errors?: Record<string, string>;
    };
    const [text, setText] = useState(grades.join('\n'));
    const [busy, setBusy] = useState(false);

    return (
        <form
            className="grid gap-2 rounded-xl border p-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                router.put(
                    update.url(),
                    { grades: text.split('\n') },
                    {
                        preserveScroll: true,
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    },
                );
            }}
        >
            <label className="grid gap-1" htmlFor="grades">
                <span className="flex items-center gap-2 font-medium">
                    <GraduationCap className="size-4" />
                    {t('School grades')}
                </span>
                <span className="text-xs text-muted-foreground">
                    {t(
                        'One grade per line, in order. When you list grades, sign-up asks students for theirs, each course can be set to a grade, and the course list opens on the student’s grade. Leave empty to turn this off.',
                    )}
                </span>
                <textarea
                    id="grades"
                    rows={4}
                    className={textareaClass}
                    value={text}
                    onChange={(e) => setText(e.target.value)}
                    placeholder={t(
                        'First secondary\nSecond secondary\nThird secondary',
                    )}
                />
            </label>
            {errors?.grades && (
                <span className="text-red-700 dark:text-red-300">
                    {errors.grades}
                </span>
            )}
            <div className="flex items-center gap-2">
                <Button size="sm" disabled={busy}>
                    {t('Save')}
                </Button>
                {flash.status === 'grades-saved' && (
                    <span
                        role="status"
                        className="text-green-700 dark:text-green-300"
                    >
                        {t('Saved.')}
                    </span>
                )}
            </div>
        </form>
    );
}
