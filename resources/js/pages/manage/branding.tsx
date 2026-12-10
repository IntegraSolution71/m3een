import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ImageUp, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/lib/i18n';
import { edit, remove, update, upload } from '@/routes/manage/branding';
import type { Brand } from '@/types/global';

type Settings = {
    name: string;
    tagline: string | null;
    description: string | null;
    primary_color: string;
    accent_color: string;
    heading_font: string;
    body_font: string;
    contact_email: string | null;
    contact_phone: string | null;
    contact_whatsapp: string | null;
    contact_address: string | null;
    show_m3een_footer: boolean;
    social_links: Record<string, string>;
};

type Props = {
    settings: Settings;
    preview: Brand;
    fonts: { key: string; label: string; family: string }[];
    socialNetworks: string[];
    limits: { logoKb: number; faviconKb: number };
    canHideFooter: boolean;
};

/** The academy's brand: identity, colours, fonts, contact details. */
export default function Branding({
    settings,
    preview,
    fonts,
    socialNetworks,
    limits,
    canHideFooter,
}: Props) {
    const { t } = useTrans();
    const { flash, errors: pageErrors } = usePage().props as unknown as {
        flash: { status?: string | null };
        errors: Record<string, string>;
    };
    const welcome =
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).has('welcome');

    const form = useForm<Settings>({
        ...settings,
        tagline: settings.tagline ?? '',
        description: settings.description ?? '',
        contact_email: settings.contact_email ?? '',
        contact_phone: settings.contact_phone ?? '',
        contact_whatsapp: settings.contact_whatsapp ?? '',
        contact_address: settings.contact_address ?? '',
        social_links: { ...settings.social_links },
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(update.url(), { preserveScroll: true });
    };

    const sendFile = (kind: 'logo' | 'favicon', file: File | undefined) => {
        if (file) {
            router.post(
                upload.url(kind),
                { file },
                { forceFormData: true, preserveScroll: true },
            );
        }
    };

    const fontFamily = (key: string) =>
        fonts.find((f) => f.key === key)?.family;

    return (
        <>
            <Head title={t('Branding')} />
            <div className="grid gap-6 p-4 lg:grid-cols-[1fr_22rem]">
                <div className="grid gap-6">
                    {welcome && (
                        <p className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">
                            {t(
                                'Your academy is ready. Add your logo and colours, then check your pages.',
                            )}
                        </p>
                    )}
                    {flash.status === 'branding-saved' && (
                        <p
                            role="status"
                            className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                        >
                            {t('Saved.')}
                        </p>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Logo and icon')}</CardTitle>
                            <CardDescription>
                                {t(
                                    'PNG, JPG or WebP for the logo (up to :kb KB). PNG or ICO for the browser icon.',
                                    { kb: limits.logoKb },
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-6 md:grid-cols-2">
                            {(['logo', 'favicon'] as const).map((kind) => {
                                const url =
                                    kind === 'logo'
                                        ? preview.logoUrl
                                        : preview.faviconUrl;

                                return (
                                    <div key={kind} className="grid gap-3">
                                        <Label htmlFor={`upload-${kind}`}>
                                            {t(
                                                kind === 'logo'
                                                    ? 'Logo'
                                                    : 'Browser icon',
                                            )}
                                        </Label>
                                        <div className="flex h-20 items-center justify-center rounded-md border bg-white p-2">
                                            {url ? (
                                                <img
                                                    src={url}
                                                    alt=""
                                                    className="max-h-16 object-contain"
                                                />
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    {t('None yet')}
                                                </span>
                                            )}
                                        </div>
                                        <div className="flex gap-2">
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <label
                                                    htmlFor={`upload-${kind}`}
                                                    className="cursor-pointer"
                                                >
                                                    <ImageUp className="size-4" />
                                                    {t('Upload')}
                                                </label>
                                            </Button>
                                            <input
                                                id={`upload-${kind}`}
                                                type="file"
                                                className="sr-only"
                                                accept={
                                                    kind === 'logo'
                                                        ? 'image/png,image/jpeg,image/webp'
                                                        : 'image/png,image/x-icon,.ico'
                                                }
                                                onChange={(e) =>
                                                    sendFile(
                                                        kind,
                                                        e.target.files?.[0],
                                                    )
                                                }
                                            />
                                            {url && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.delete(
                                                            remove.url(kind),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                    {t('Remove')}
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                            <InputError
                                message={pageErrors.file}
                                className="md:col-span-2"
                            />
                        </CardContent>
                    </Card>

                    <form onSubmit={submit} className="grid gap-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Identity')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <Field
                                    id="name"
                                    label={t('Academy name')}
                                    error={form.errors.name}
                                >
                                    <Input
                                        id="name"
                                        value={form.data.name}
                                        maxLength={120}
                                        required
                                        onChange={(e) =>
                                            form.setData('name', e.target.value)
                                        }
                                    />
                                </Field>
                                <Field
                                    id="tagline"
                                    label={t('Tagline')}
                                    error={form.errors.tagline}
                                >
                                    <Input
                                        id="tagline"
                                        value={form.data.tagline ?? ''}
                                        maxLength={160}
                                        onChange={(e) =>
                                            form.setData(
                                                'tagline',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    id="description"
                                    label={t('Short description')}
                                    error={form.errors.description}
                                >
                                    <textarea
                                        id="description"
                                        className={textareaClass}
                                        value={form.data.description ?? ''}
                                        maxLength={2000}
                                        onChange={(e) =>
                                            form.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Colours and fonts')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                {(
                                    [
                                        ['primary_color', 'Main colour'],
                                        ['accent_color', 'Button colour'],
                                    ] as const
                                ).map(([key, label]) => (
                                    <Field
                                        key={key}
                                        id={key}
                                        label={t(label)}
                                        error={form.errors[key]}
                                    >
                                        <div className="flex gap-2" dir="ltr">
                                            <input
                                                type="color"
                                                aria-label={t(label)}
                                                value={form.data[key]}
                                                onChange={(e) =>
                                                    form.setData(
                                                        key,
                                                        e.target.value.toUpperCase(),
                                                    )
                                                }
                                                className="h-9 w-12 cursor-pointer rounded border"
                                            />
                                            <Input
                                                id={key}
                                                value={form.data[key]}
                                                pattern="#[0-9A-Fa-f]{6}"
                                                onChange={(e) =>
                                                    form.setData(
                                                        key,
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                    </Field>
                                ))}
                                {(
                                    [
                                        ['heading_font', 'Heading font'],
                                        ['body_font', 'Text font'],
                                    ] as const
                                ).map(([key, label]) => (
                                    <Field
                                        key={key}
                                        id={key}
                                        label={t(label)}
                                        error={form.errors[key]}
                                    >
                                        <select
                                            id={key}
                                            className={selectClass}
                                            value={form.data[key]}
                                            style={{
                                                fontFamily: fontFamily(
                                                    form.data[key],
                                                ),
                                            }}
                                            onChange={(e) =>
                                                form.setData(
                                                    key,
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {fonts.map((f) => (
                                                <option
                                                    key={f.key}
                                                    value={f.key}
                                                >
                                                    {f.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Contact details')}</CardTitle>
                                <CardDescription>
                                    {t(
                                        'Shown in the footer and on your contact page.',
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                {(
                                    [
                                        ['contact_email', 'Email', 'email'],
                                        ['contact_phone', 'Phone', 'tel'],
                                        ['contact_whatsapp', 'WhatsApp', 'tel'],
                                        ['contact_address', 'Address', 'text'],
                                    ] as const
                                ).map(([key, label, type]) => (
                                    <Field
                                        key={key}
                                        id={key}
                                        label={t(label)}
                                        error={form.errors[key]}
                                    >
                                        <Input
                                            id={key}
                                            type={type}
                                            dir={
                                                type === 'text'
                                                    ? undefined
                                                    : 'ltr'
                                            }
                                            value={form.data[key] ?? ''}
                                            onChange={(e) =>
                                                form.setData(
                                                    key,
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                ))}
                                {socialNetworks.map((network) => (
                                    <Field
                                        key={network}
                                        id={`social-${network}`}
                                        label={t(`social.${network}`)}
                                        error={
                                            (
                                                form.errors as Record<
                                                    string,
                                                    string
                                                >
                                            )[`social_links.${network}`]
                                        }
                                    >
                                        <Input
                                            id={`social-${network}`}
                                            type="url"
                                            dir="ltr"
                                            placeholder="https://"
                                            value={
                                                form.data.social_links[
                                                    network
                                                ] ?? ''
                                            }
                                            onChange={(e) =>
                                                form.setData('social_links', {
                                                    ...form.data.social_links,
                                                    [network]: e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                ))}
                                <label className="flex items-center gap-2 text-sm md:col-span-2">
                                    <Checkbox
                                        disabled={!canHideFooter}
                                        checked={
                                            form.data.show_m3een_footer ||
                                            !canHideFooter
                                        }
                                        onCheckedChange={(v) =>
                                            form.setData(
                                                'show_m3een_footer',
                                                v === true,
                                            )
                                        }
                                    />
                                    {t('Show "Powered by M3een" in the footer')}
                                </label>
                                {!canHideFooter && (
                                    <p className="text-xs text-muted-foreground md:col-span-2">
                                        {t(
                                            'Hiding it is included from the Professional plan.',
                                        )}
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        <div>
                            <Button type="submit" disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        </div>
                    </form>
                </div>

                <aside className="lg:sticky lg:top-4 lg:self-start">
                    <Card className="overflow-hidden">
                        <CardHeader>
                            <CardTitle>{t('Preview')}</CardTitle>
                        </CardHeader>
                        <div
                            data-test="brand-preview"
                            style={{
                                background: form.data.primary_color,
                                fontFamily: fontFamily(form.data.body_font),
                            }}
                            className="grid gap-3 p-6"
                        >
                            <span
                                style={{
                                    fontFamily: fontFamily(
                                        form.data.heading_font,
                                    ),
                                    color: readableOn(form.data.primary_color),
                                }}
                                className="text-2xl font-bold"
                            >
                                {form.data.name}
                            </span>
                            <span
                                style={{
                                    color: readableOn(form.data.primary_color),
                                }}
                                className="text-sm opacity-90"
                            >
                                {form.data.tagline}
                            </span>
                            <span
                                style={{
                                    background: form.data.accent_color,
                                    color: readableOn(form.data.accent_color),
                                }}
                                className="w-fit rounded-md px-4 py-2 text-sm font-medium"
                            >
                                {t('Browse courses')}
                            </span>
                        </div>
                    </Card>
                </aside>
            </div>
        </>
    );
}

/** Same rule as Theme::readableTextOn on the server (WCAG contrast). */
function readableOn(hex: string): string {
    if (!/^#[0-9A-Fa-f]{6}$/.test(hex)) {
        return '#000000';
    }

    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;

        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    const l = 0.2126 * r + 0.7152 * g + 0.0722 * b;

    return 1.05 / (l + 0.05) >= (l + 0.05) / 0.05 ? '#FFFFFF' : '#000000';
}

Branding.layout = {
    breadcrumbs: [{ title: 'Branding', href: edit() }],
};
