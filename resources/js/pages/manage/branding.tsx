import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ImageUp, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import type { SiteTemplate } from '@/components/academy/site/types';
import type { TemplateOption } from '@/components/academy/template-gallery';
import { TemplateGallery } from '@/components/academy/template-gallery';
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
    secondary_color: string;
    footer_about: string | null;
    show_in_showcase: boolean;
    heading_font: string;
    body_font: string;
    contact_email: string | null;
    contact_phone: string | null;
    contact_whatsapp: string | null;
    contact_address: string | null;
    show_m3een_footer: boolean;
    social_links: Record<string, string>;
    site_template: SiteTemplate;
};

type Props = {
    settings: Settings;
    preview: Brand;
    fonts: { key: string; label: string; family: string }[];
    socialNetworks: string[];
    limits: { logoKb: number; faviconKb: number; heroKb: number };
    canHideFooter: boolean;
    templates: TemplateOption[];
};

/** The academy's brand: identity, colours, fonts, contact details. */
export default function Branding({
    settings,
    preview,
    fonts,
    socialNetworks,
    limits,
    canHideFooter,
    templates,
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
        footer_about: settings.footer_about ?? '',
        social_links: { ...settings.social_links },
    });

    // Taking a template's colours and fonts changes them on the server;
    // show the new values here too.
    const { setData } = form;
    useEffect(() => {
        setData((d) => ({
            ...d,
            primary_color: settings.primary_color,
            secondary_color: settings.secondary_color,
            accent_color: settings.accent_color,
            heading_font: settings.heading_font,
            body_font: settings.body_font,
        }));
    }, [
        setData,
        settings.primary_color,
        settings.secondary_color,
        settings.accent_color,
        settings.heading_font,
        settings.body_font,
    ]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(update.url(), { preserveScroll: true });
    };

    const sendFile = (
        kind: 'logo' | 'favicon' | 'hero',
        file: File | undefined,
    ) => {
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
            <div className="grid gap-6 p-4 lg:grid-cols-[1fr_24rem]">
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

                    <TemplateGallery
                        current={settings.site_template}
                        templates={templates}
                    />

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
                                <CardTitle>
                                    {t('Homepage cover image')}
                                </CardTitle>
                                <CardDescription>
                                    {t(
                                        'A wide photo behind your homepage headline, at least 800 px wide. PNG, JPG or WebP up to :kb KB. Without one, the main colour is used.',
                                        { kb: limits.heroKb },
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <div className="flex aspect-[16/5] items-center justify-center overflow-hidden rounded-xl border bg-muted">
                                    {preview.heroImageUrl ? (
                                        <img
                                            src={preview.heroImageUrl}
                                            alt=""
                                            className="size-full object-cover"
                                        />
                                    ) : (
                                        <span className="text-xs text-muted-foreground">
                                            {t('None yet')}
                                        </span>
                                    )}
                                </div>
                                <div className="flex gap-2">
                                    <Button asChild variant="outline" size="sm">
                                        <label
                                            htmlFor="upload-hero"
                                            className="cursor-pointer"
                                        >
                                            <ImageUp className="size-4" />
                                            {t('Upload')}
                                        </label>
                                    </Button>
                                    <input
                                        id="upload-hero"
                                        type="file"
                                        className="sr-only"
                                        accept="image/png,image/jpeg,image/webp"
                                        onChange={(e) =>
                                            sendFile(
                                                'hero',
                                                e.target.files?.[0],
                                            )
                                        }
                                    />
                                    {preview.heroImageUrl && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                router.delete(
                                                    remove.url('hero'),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            {t('Remove')}
                                        </Button>
                                    )}
                                </div>
                                <InputError message={pageErrors.file} />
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
                                        ['secondary_color', 'Link colour'],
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
                                <div className="md:col-span-2">
                                    <Field
                                        id="footer_about"
                                        label={t('Short text in the footer')}
                                        error={form.errors.footer_about}
                                        hint={t(
                                            'Up to 500 characters. Your tagline is used when empty.',
                                        )}
                                    >
                                        <textarea
                                            id="footer_about"
                                            className={textareaClass}
                                            maxLength={500}
                                            value={form.data.footer_about ?? ''}
                                            onChange={(e) =>
                                                form.setData(
                                                    'footer_about',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                                <label className="flex items-center gap-2 text-sm md:col-span-2">
                                    <Checkbox
                                        checked={form.data.show_in_showcase}
                                        onCheckedChange={(v) =>
                                            form.setData(
                                                'show_in_showcase',
                                                v === true,
                                            )
                                        }
                                    />
                                    {t(
                                        'Show my academy in the showcase on m3een.io',
                                    )}
                                </label>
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

                <aside className="grid gap-3 lg:sticky lg:top-4 lg:self-start">
                    <Card className="gap-0 overflow-hidden py-0">
                        <CardHeader className="py-4">
                            <CardTitle>{t('Preview')}</CardTitle>
                        </CardHeader>
                        <div
                            data-test="brand-preview"
                            className="bg-background"
                            style={
                                {
                                    '--brand-primary': form.data.primary_color,
                                    '--brand-primary-foreground': readableOn(
                                        form.data.primary_color,
                                    ),
                                    '--brand-accent': form.data.accent_color,
                                    '--brand-accent-foreground': readableOn(
                                        form.data.accent_color,
                                    ),
                                    '--brand-secondary':
                                        form.data.secondary_color,
                                    fontFamily: fontFamily(form.data.body_font),
                                } as React.CSSProperties
                            }
                        >
                            <div className="flex items-center justify-between gap-2 border-y bg-card px-4 py-3">
                                <span
                                    className="truncate font-bold text-brand"
                                    style={{
                                        fontFamily: fontFamily(
                                            form.data.heading_font,
                                        ),
                                    }}
                                >
                                    {preview.logoUrl ? (
                                        <img
                                            src={preview.logoUrl}
                                            alt=""
                                            className="h-7 w-auto"
                                        />
                                    ) : (
                                        form.data.name
                                    )}
                                </span>
                                <span className="rounded-lg bg-brand px-3 py-1 text-xs font-semibold text-brand-foreground">
                                    {t('Sign up')}
                                </span>
                            </div>
                            <div className="p-3">
                                <div className="relative isolate overflow-hidden rounded-2xl bg-brand p-5 text-brand-foreground">
                                    {preview.heroImageUrl && (
                                        <>
                                            <img
                                                src={preview.heroImageUrl}
                                                alt=""
                                                className="absolute inset-0 -z-20 size-full object-cover"
                                            />
                                            <div className="absolute inset-0 -z-10 bg-[#0a1228]/70" />
                                        </>
                                    )}
                                    <p
                                        className={`text-xl font-bold ${preview.heroImageUrl ? 'text-white' : ''}`}
                                        style={{
                                            fontFamily: fontFamily(
                                                form.data.heading_font,
                                            ),
                                        }}
                                    >
                                        {form.data.name}
                                    </p>
                                    {form.data.tagline && (
                                        <p
                                            className={`mt-1 text-sm opacity-90 ${preview.heroImageUrl ? 'text-white' : ''}`}
                                        >
                                            {form.data.tagline}
                                        </p>
                                    )}
                                    <span className="mt-4 inline-flex rounded-lg bg-brand-accent px-3 py-1.5 text-sm font-semibold text-brand-accent-foreground">
                                        {t('Browse courses')}
                                    </span>
                                </div>
                                <p className="mt-3 text-sm font-semibold text-brand-secondary">
                                    {t('All courses')} →
                                </p>
                            </div>
                        </div>
                    </Card>
                    {lowContrast(form.data.primary_color) && (
                        <p className="rounded-xl bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                            {t(
                                'Your main colour is very light. Headings in this colour may be hard to read on a white page; a darker shade works better.',
                            )}
                        </p>
                    )}
                </aside>
            </div>
        </>
    );
}

/** True when a colour is too light to use for text on a white page (below 3:1). */
function lowContrast(hex: string): boolean {
    if (!/^#[0-9A-Fa-f]{6}$/.test(hex)) {
        return false;
    }

    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;

        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    const l = 0.2126 * r + 0.7152 * g + 0.0722 * b;

    return 1.05 / (l + 0.05) < 3;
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
