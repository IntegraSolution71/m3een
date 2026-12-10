import { Form, Head, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    Copy,
    RefreshCw,
    Star,
    Trash2,
    XCircle,
} from 'lucide-react';
import { Field } from '@/components/academy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/lib/i18n';
import { check, destroy, index, primary, store } from '@/routes/manage/domains';

type DnsRecord = { type: string; name: string; value: string; purpose: string };

type Domain = {
    id: string;
    host: string;
    kind: 'subdomain' | 'custom';
    dns_status: 'pending' | 'active' | 'failed';
    cert_status: 'pending' | 'active' | 'failed';
    is_primary: boolean;
    connected: boolean;
    last_checked_at: string | null;
    last_error: string | null;
    records: DnsRecord[];
};

type Props = { domains: Domain[]; canManage: boolean; maxCustom: number };

function StatusIcon({ status }: { status: string }) {
    if (status === 'active') {
        return <CheckCircle2 className="size-4 text-green-600" />;
    }

    if (status === 'failed') {
        return <XCircle className="size-4 text-red-600" />;
    }

    return <Clock className="size-4 text-amber-600" />;
}

/** The academy's addresses and the steps to connect a custom domain. */
export default function Domains({ domains, canManage, maxCustom }: Props) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const [, copy] = useClipboard();
    const customCount = domains.filter((d) => d.kind === 'custom').length;

    return (
        <>
            <Head title={t('Domains')} />
            <div className="grid max-w-4xl gap-4 p-4">
                {flash.status === 'domain-connected' && (
                    <p
                        role="status"
                        className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                    >
                        {t('Your domain is connected and secured.')}
                    </p>
                )}

                {domains.map((domain) => (
                    <Card key={domain.id} data-test="domain">
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                            <div className="grid gap-1">
                                <CardTitle
                                    className="flex items-center gap-2"
                                    dir="ltr"
                                >
                                    {domain.host}
                                </CardTitle>
                                <CardDescription className="flex flex-wrap gap-2">
                                    {domain.is_primary && (
                                        <Badge>{t('Main address')}</Badge>
                                    )}
                                    <Badge variant="secondary">
                                        {t(
                                            domain.kind === 'custom'
                                                ? 'Your domain'
                                                : 'M3een address',
                                        )}
                                    </Badge>
                                    {domain.kind === 'custom' && (
                                        <Badge
                                            variant={
                                                domain.connected
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            {t(
                                                domain.connected
                                                    ? 'Connected'
                                                    : 'Waiting for DNS',
                                            )}
                                        </Badge>
                                    )}
                                </CardDescription>
                            </div>
                            {canManage && (
                                <div className="flex flex-wrap gap-2">
                                    {domain.kind === 'custom' && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    check.url(domain.id),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <RefreshCw className="size-4" />
                                            {t('Check now')}
                                        </Button>
                                    )}
                                    {domain.connected && !domain.is_primary && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    primary.url(domain.id),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Star className="size-4" />
                                            {t('Make main address')}
                                        </Button>
                                    )}
                                    {domain.kind === 'custom' && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.delete(
                                                    destroy.url(domain.id),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            {t('Remove')}
                                        </Button>
                                    )}
                                </div>
                            )}
                        </CardHeader>
                        {domain.kind === 'custom' && (
                            <CardContent className="grid gap-4">
                                <ul className="grid gap-1 text-sm">
                                    <li className="flex items-center gap-2">
                                        <StatusIcon
                                            status={domain.dns_status}
                                        />
                                        {t('DNS records')}:{' '}
                                        {t(
                                            `domain_status.${domain.dns_status}`,
                                        )}
                                    </li>
                                    <li className="flex items-center gap-2">
                                        <StatusIcon
                                            status={domain.cert_status}
                                        />
                                        {t('Security certificate (HTTPS)')}:{' '}
                                        {t(
                                            `domain_status.${domain.cert_status}`,
                                        )}
                                    </li>
                                </ul>
                                {domain.last_error && (
                                    <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                                        {domain.last_error}
                                    </p>
                                )}
                                {!domain.connected && (
                                    <div className="grid gap-2">
                                        <p className="text-sm text-muted-foreground">
                                            {t(
                                                'Add these records at the company where you bought the domain. We check them every few minutes.',
                                            )}
                                        </p>
                                        <div className="overflow-x-auto">
                                            <table
                                                className="w-full text-sm"
                                                dir="ltr"
                                            >
                                                <thead className="text-start text-muted-foreground">
                                                    <tr>
                                                        <th className="p-2 text-start">
                                                            {t('Type')}
                                                        </th>
                                                        <th className="p-2 text-start">
                                                            {t('Name')}
                                                        </th>
                                                        <th className="p-2 text-start">
                                                            {t('Value')}
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {domain.records.map((r) => (
                                                        <tr
                                                            key={
                                                                r.type +
                                                                r.name +
                                                                r.value
                                                            }
                                                            className="border-t"
                                                            data-test="dns-record"
                                                        >
                                                            <td className="p-2 font-mono">
                                                                {r.type}
                                                            </td>
                                                            <td className="p-2 font-mono break-all">
                                                                {r.name}
                                                            </td>
                                                            <td className="p-2 font-mono break-all">
                                                                <span className="me-2">
                                                                    {r.value}
                                                                </span>
                                                                <Button
                                                                    type="button"
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    aria-label={t(
                                                                        'Copy',
                                                                    )}
                                                                    onClick={() =>
                                                                        copy(
                                                                            r.value,
                                                                        )
                                                                    }
                                                                >
                                                                    <Copy className="size-3" />
                                                                </Button>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                "Use the CNAME for a subdomain such as learn.example.com. For a bare domain such as example.com, use the A records if shown, or your DNS host's CNAME flattening.",
                                            )}
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        )}
                    </Card>
                ))}

                {canManage && customCount < maxCustom && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {t('Connect your own domain')}
                            </CardTitle>
                            <CardDescription>
                                {t(
                                    'Your students will reach your academy at your own address, with HTTPS set up for you.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...store.form()}
                                options={{ preserveScroll: true }}
                                resetOnSuccess
                                className="flex flex-wrap items-end gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="min-w-64 flex-1">
                                            <Field
                                                id="host"
                                                label={t('Domain')}
                                                error={errors.host}
                                            >
                                                <Input
                                                    id="host"
                                                    name="host"
                                                    dir="ltr"
                                                    placeholder="learn.example.com"
                                                    required
                                                />
                                            </Field>
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Add domain')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

Domains.layout = {
    breadcrumbs: [{ title: 'Domains', href: index() }],
};
