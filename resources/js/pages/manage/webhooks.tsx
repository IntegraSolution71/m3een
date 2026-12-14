import { Form, Head, router } from '@inertiajs/react';
import { Copy, Pause, Play, RefreshCw, Send, Trash2 } from 'lucide-react';
import { Field } from '@/components/academy/field';
import { Cell, Flash, Section, Table, When } from '@/components/admin/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/lib/i18n';
import {
    active,
    destroy,
    index,
    redeliver,
    rotate,
    store,
    test,
} from '@/routes/manage/webhooks';

type Props = {
    enabled: boolean;
    events: string[];
    endpoints: {
        id: string;
        url: string;
        description: string | null;
        events: string[];
        is_active: boolean;
        failures_in_row: number;
        disabled_at: string | null;
    }[];
    deliveries: {
        id: string;
        endpoint_id: string;
        event: string;
        status: 'pending' | 'delivered' | 'failed';
        attempts: number;
        response_code: number | null;
        last_error: string | null;
        next_attempt_at: string | null;
        created_at: string;
    }[];
    newSecret: string | null;
};

const flash = {
    'webhook-created': 'The endpoint was added.',
    'webhook-updated': 'Saved.',
    'webhook-rotated': 'A new signing secret was made. Update your endpoint.',
    'webhook-test-queued': 'Sent. It appears below in a moment.',
    'webhook-deleted': 'The endpoint was removed.',
};

/** The academy's own endpoints that receive signed events. */
export default function Webhooks({
    enabled,
    events,
    endpoints,
    deliveries,
    newSecret,
}: Props) {
    const { t } = useTrans();
    const [copied, copy] = useClipboard();
    const opts = { preserveScroll: true };
    const urlOf = (id: string) =>
        endpoints.find((e) => e.id === id)?.url ?? '—';

    return (
        <>
            <Head title={t('Webhooks')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Webhooks')}</h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'M3een sends a signed POST to your HTTPS address when something happens in your academy, so your CRM, spreadsheet or accounting system can follow. Check the X-M3een-Signature header: sha256 HMAC of "timestamp.body" with your signing secret.',
                    )}
                </p>
                <Flash messages={flash} />
                {!enabled && (
                    <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                        {t(
                            'API access is not in your plan. Existing endpoints receive nothing until you upgrade.',
                        )}
                    </p>
                )}
                {newSecret && (
                    <div className="grid gap-2 rounded-md border border-amber-300 p-3 text-sm">
                        <span className="font-medium">
                            {t('Your signing secret. It is shown only now:')}
                        </span>
                        <button
                            type="button"
                            dir="ltr"
                            onClick={() => copy(newSecret)}
                            className="inline-flex items-center gap-1 rounded bg-muted px-2 py-1 font-mono text-xs break-all"
                        >
                            <Copy className="size-3 shrink-0" />
                            {copied === newSecret ? t('Copied') : newSecret}
                        </button>
                    </div>
                )}

                <Section title={t('Endpoints')}>
                    <Table
                        headers={['Address', 'Events', 'Status', '']}
                        empty={endpoints.length === 0}
                    >
                        {endpoints.map((e) => (
                            <tr key={e.id} className="border-t">
                                <Cell ltr>
                                    <span className="font-mono text-xs break-all">
                                        {e.url}
                                    </span>
                                    {e.description && (
                                        <div className="text-xs text-muted-foreground">
                                            {e.description}
                                        </div>
                                    )}
                                </Cell>
                                <Cell ltr>
                                    <span className="text-xs">
                                        {e.events.join(', ')}
                                    </span>
                                </Cell>
                                <Cell>
                                    {e.is_active ? (
                                        <Badge>{t('Active')}</Badge>
                                    ) : (
                                        <Badge variant="outline">
                                            {e.disabled_at
                                                ? t(
                                                      'Switched off after failures',
                                                  )
                                                : t('Paused')}
                                        </Badge>
                                    )}
                                </Cell>
                                <Cell end>
                                    <div className="flex justify-end gap-1">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('Send a test')}
                                            onClick={() =>
                                                router.post(
                                                    test.url(e.id),
                                                    {},
                                                    opts,
                                                )
                                            }
                                        >
                                            <Send className="size-4" />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('New signing secret')}
                                            onClick={() =>
                                                router.post(
                                                    rotate.url(e.id),
                                                    {},
                                                    opts,
                                                )
                                            }
                                        >
                                            <RefreshCw className="size-4" />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={
                                                e.is_active
                                                    ? t('Pause')
                                                    : t('Resume')
                                            }
                                            onClick={() =>
                                                router.put(
                                                    active.url(e.id),
                                                    { is_active: !e.is_active },
                                                    opts,
                                                )
                                            }
                                        >
                                            {e.is_active ? (
                                                <Pause className="size-4" />
                                            ) : (
                                                <Play className="size-4" />
                                            )}
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('Delete')}
                                            onClick={() =>
                                                router.delete(
                                                    destroy.url(e.id),
                                                    opts,
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </Cell>
                            </tr>
                        ))}
                    </Table>

                    {enabled && (
                        <Form
                            {...store.form()}
                            options={opts}
                            resetOnSuccess
                            className="mt-4 grid gap-3 border-t pt-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="url"
                                        label={t('HTTPS address')}
                                        error={errors.url}
                                    >
                                        <Input
                                            id="url"
                                            name="url"
                                            type="url"
                                            dir="ltr"
                                            placeholder="https://example.com/m3een"
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="description"
                                        label={t('Note (optional)')}
                                        error={errors.description}
                                    >
                                        <Input
                                            id="description"
                                            name="description"
                                            maxLength={200}
                                        />
                                    </Field>
                                    <fieldset className="grid gap-2">
                                        <legend className="mb-1 text-sm font-medium">
                                            {t('Events')}
                                        </legend>
                                        <div className="flex flex-wrap gap-4">
                                            {events.map((ev) => (
                                                <div
                                                    key={ev}
                                                    className="flex items-center gap-2"
                                                >
                                                    <Checkbox
                                                        id={`ev-${ev}`}
                                                        name="events[]"
                                                        value={ev}
                                                        defaultChecked
                                                    />
                                                    <Label
                                                        htmlFor={`ev-${ev}`}
                                                        className="font-normal"
                                                    >
                                                        <span
                                                            dir="ltr"
                                                            className="font-mono text-xs"
                                                        >
                                                            {ev}
                                                        </span>{' '}
                                                        {t(`webhook.${ev}`)}
                                                    </Label>
                                                </div>
                                            ))}
                                        </div>
                                        {errors.events && (
                                            <p className="text-sm text-red-600">
                                                {errors.events}
                                            </p>
                                        )}
                                    </fieldset>
                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Add endpoint')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </Section>

                <Section title={t('Recent deliveries')}>
                    <Table
                        headers={[
                            'When',
                            'Event',
                            'Address',
                            'Status',
                            'Tries',
                            'Answer',
                            '',
                        ]}
                        empty={deliveries.length === 0}
                    >
                        {deliveries.map((d) => (
                            <tr key={d.id} className="border-t">
                                <Cell>
                                    <When at={d.created_at} />
                                </Cell>
                                <Cell ltr>
                                    <span className="font-mono text-xs">
                                        {d.event}
                                    </span>
                                </Cell>
                                <Cell ltr>
                                    <span className="font-mono text-xs break-all">
                                        {urlOf(d.endpoint_id)}
                                    </span>
                                </Cell>
                                <Cell>
                                    <Badge
                                        variant={
                                            d.status === 'failed'
                                                ? 'destructive'
                                                : d.status === 'pending'
                                                  ? 'secondary'
                                                  : 'default'
                                        }
                                    >
                                        {t(`delivery.${d.status}`)}
                                    </Badge>
                                </Cell>
                                <Cell>{d.attempts}</Cell>
                                <Cell ltr>
                                    {d.last_error ?? d.response_code ?? '—'}
                                </Cell>
                                <Cell end>
                                    {d.status !== 'pending' && enabled && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.post(
                                                    redeliver.url(d.id),
                                                    {},
                                                    opts,
                                                )
                                            }
                                        >
                                            {t('Send again')}
                                        </Button>
                                    )}
                                </Cell>
                            </tr>
                        ))}
                    </Table>
                </Section>
            </div>
        </>
    );
}

Webhooks.layout = {
    breadcrumbs: [{ title: 'Webhooks', href: index() }],
};
