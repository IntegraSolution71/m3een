import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/academy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';

/** From and to dates that reload the page for that period. */
export function PeriodPicker({
    url,
    period,
    children,
}: {
    url: string;
    period: { from: string; to: string };
    children?: (range: { from: string; to: string }) => React.ReactNode;
}) {
    const { t } = useTrans();
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);

    return (
        <div className="flex flex-wrap items-end gap-3">
            <Field id="from" label={t('From')}>
                <Input
                    id="from"
                    type="date"
                    value={from}
                    onChange={(e) => setFrom(e.target.value)}
                    dir="ltr"
                />
            </Field>
            <Field id="to" label={t('To')}>
                <Input
                    id="to"
                    type="date"
                    value={to}
                    onChange={(e) => setTo(e.target.value)}
                    dir="ltr"
                />
            </Field>
            <Button
                variant="outline"
                onClick={() =>
                    router.get(url, { from, to }, { preserveState: true })
                }
            >
                {t('Show')}
            </Button>
            {children?.({ from, to })}
        </div>
    );
}
