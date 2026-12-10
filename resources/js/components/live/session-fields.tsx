import { Field, textareaClass } from '@/components/academy/field';
import { Input } from '@/components/ui/input';
import { toLocalInput } from '@/lib/datetime';
import { useTrans } from '@/lib/i18n';

type Values = {
    title?: string;
    description?: string | null;
    starts_at?: string | null;
    duration_minutes?: number;
    join_url?: string | null;
    passcode?: string | null;
};

/** Title, time, length and (for link meetings) the link; used inside a <Form>. */
export function LiveSessionFields({
    values = {},
    errors,
    provider,
}: {
    values?: Values;
    errors: Record<string, string>;
    provider: 'zoom' | 'link';
}) {
    const { t } = useTrans();

    return (
        <>
            <Field id="title" label={t('Title')} error={errors.title}>
                <Input
                    id="title"
                    name="title"
                    defaultValue={values.title ?? ''}
                    maxLength={200}
                    required
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    id="starts_at"
                    label={t('Starts at')}
                    error={errors.starts_at}
                >
                    <Input
                        id="starts_at"
                        name="starts_at"
                        type="datetime-local"
                        defaultValue={toLocalInput(values.starts_at ?? null)}
                        required
                    />
                </Field>
                <Field
                    id="duration_minutes"
                    label={t('Length (minutes)')}
                    error={errors.duration_minutes}
                >
                    <Input
                        id="duration_minutes"
                        name="duration_minutes"
                        type="number"
                        min={5}
                        max={600}
                        defaultValue={values.duration_minutes ?? 60}
                        required
                    />
                </Field>
            </div>
            {provider === 'link' && (
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field
                        id="join_url"
                        label={t('Meeting link')}
                        error={errors.join_url}
                        hint={t(
                            'Google Meet, Microsoft Teams or any https link.',
                        )}
                    >
                        <Input
                            id="join_url"
                            name="join_url"
                            type="url"
                            dir="ltr"
                            defaultValue={values.join_url ?? ''}
                            placeholder="https://"
                        />
                    </Field>
                    <Field
                        id="passcode"
                        label={t('Passcode (optional)')}
                        error={errors.passcode}
                    >
                        <Input
                            id="passcode"
                            name="passcode"
                            dir="ltr"
                            defaultValue={values.passcode ?? ''}
                            maxLength={50}
                        />
                    </Field>
                </div>
            )}
            <Field
                id="description"
                label={t('Description (optional)')}
                error={errors.description}
            >
                <textarea
                    id="description"
                    name="description"
                    className={textareaClass}
                    defaultValue={values.description ?? ''}
                    maxLength={5000}
                />
            </Field>
        </>
    );
}
