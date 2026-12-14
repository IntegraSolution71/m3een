import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import type { SiteTemplate } from '@/components/academy/site/types';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { template as templateRoute } from '@/routes/manage/branding';

export type TemplateOption = {
    key: SiteTemplate;
    style: {
        primary_color: string;
        secondary_color: string;
        accent_color: string;
        heading_font: string;
        body_font: string;
    };
    order: string[];
};

const names: Record<SiteTemplate, [string, string]> = {
    classic: [
        'Classic',
        'Rounded cover box, white cards and a dark footer. Fits any academy.',
    ],
    bold: [
        'Bold',
        'Full-width cover, big headlines, strong colour bands and a brand-coloured footer.',
    ],
    minimal: [
        'Minimal',
        'Lots of white space, thin lines, no shadows, text beside the cover image.',
    ],
    school: [
        'School',
        'Top bar with phone and email, a figures strip under the cover and courses as a list. Made for institutions.',
    ],
    creator: [
        'Creator',
        "The teacher's photo and name up front, big course cards and student reviews early. Made for individual teachers.",
    ],
};

/**
 * Website templates under Branding: a thumbnail per design the academy may
 * use. Choosing one changes every public page and the sign-in screens;
 * content is kept. The owner may also take the template's colours and
 * fonts, and its homepage section order.
 */
export function TemplateGallery({
    current,
    templates,
}: {
    current: SiteTemplate;
    templates: TemplateOption[];
}) {
    const { t } = useTrans();
    const form = useForm({
        template: current,
        apply_style: false,
        arrange_home: false,
    });
    const changed = form.data.template !== current;

    return (
        <Card data-test="template-gallery">
            <CardHeader>
                <CardTitle>{t('Website template')}</CardTitle>
                <CardDescription>
                    {t(
                        'Choose the design of your website. It changes every page, including sign in; your text, courses and images stay as they are.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-5">
                <div
                    role="radiogroup"
                    aria-label={t('Website template')}
                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                >
                    {templates.map((option) => {
                        const selected = form.data.template === option.key;

                        return (
                            <button
                                key={option.key}
                                type="button"
                                role="radio"
                                aria-checked={selected}
                                data-template={option.key}
                                onClick={() =>
                                    form.setData('template', option.key)
                                }
                                className={cn(
                                    'group grid gap-3 rounded-xl border-2 p-3 text-start transition focus-visible:ring-2 focus-visible:ring-ring',
                                    selected
                                        ? 'border-primary bg-primary/5'
                                        : 'border-transparent bg-muted/50 hover:border-border',
                                )}
                            >
                                <Thumbnail option={option} />
                                <span className="flex items-center justify-between gap-2">
                                    <span className="font-semibold">
                                        {t(names[option.key][0])}
                                    </span>
                                    {option.key === current && (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-primary px-2 py-0.5 text-xs text-primary-foreground">
                                            <Check
                                                className="size-3"
                                                aria-hidden="true"
                                            />
                                            {t('In use')}
                                        </span>
                                    )}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {t(names[option.key][1])}
                                </span>
                            </button>
                        );
                    })}
                </div>
                <div className="grid gap-3 rounded-lg border p-4">
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="apply_style"
                            checked={form.data.apply_style}
                            onCheckedChange={(v) =>
                                form.setData('apply_style', v === true)
                            }
                        />
                        <Label htmlFor="apply_style" className="grid gap-1">
                            <span>
                                {t("Also use the template's colours and fonts")}
                            </span>
                            <span className="font-normal text-muted-foreground">
                                {t(
                                    'Replaces your current colours and fonts. You can change them again below.',
                                )}
                            </span>
                        </Label>
                    </div>
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="arrange_home"
                            checked={form.data.arrange_home}
                            onCheckedChange={(v) =>
                                form.setData('arrange_home', v === true)
                            }
                        />
                        <Label htmlFor="arrange_home" className="grid gap-1">
                            <span>
                                {t(
                                    "Put my homepage sections in the template's suggested order",
                                )}
                            </span>
                            <span className="font-normal text-muted-foreground">
                                {t(
                                    'Only the order changes, in every language. No section is added or removed.',
                                )}
                            </span>
                        </Label>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        type="button"
                        disabled={
                            form.processing ||
                            (!changed &&
                                !form.data.apply_style &&
                                !form.data.arrange_home)
                        }
                        onClick={() =>
                            form.put(templateRoute.url(), {
                                preserveScroll: true,
                                onSuccess: () =>
                                    form.setData((d) => ({
                                        ...d,
                                        apply_style: false,
                                        arrange_home: false,
                                    })),
                            })
                        }
                    >
                        {t('Use this template')}
                    </Button>
                    {form.recentlySuccessful && (
                        <p role="status" className="text-sm text-green-700">
                            {t('Template saved.')}
                        </p>
                    )}
                    {form.errors.template && (
                        <p className="text-sm text-destructive">
                            {form.errors.template}
                        </p>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}

/** A small drawing of the template's homepage, in its suggested colours. */
function Thumbnail({ option }: { option: TemplateOption }) {
    const {
        primary_color: p,
        secondary_color: s,
        accent_color: a,
    } = option.style;
    const bar = (w: string, c = '#e5e7eb') => (
        <span
            className="block h-1.5 rounded-full"
            style={{ width: w, background: c }}
        />
    );
    const card = (key: number, round = 'rounded-md', shadow = true) => (
        <span
            key={key}
            className={cn(
                'grid gap-1 border bg-white p-1',
                round,
                shadow && 'shadow-sm',
            )}
        >
            <span className={cn('block h-5 bg-slate-200', round)} />
            {bar('80%')}
            {bar('50%', a)}
        </span>
    );

    let body;
    switch (option.key) {
        case 'bold':
            body = (
                <>
                    <span
                        className="flex h-4 items-center px-2"
                        style={{ background: p }}
                    >
                        {bar('20%', '#fff')}
                    </span>
                    <span
                        className="grid h-16 place-items-center content-center gap-1"
                        style={{
                            background: `linear-gradient(135deg, ${p}, ${s})`,
                        }}
                    >
                        {bar('60%', '#fff')}
                        <span
                            className="block h-2.5 w-10 rounded"
                            style={{ background: a }}
                        />
                    </span>
                    <span className="grid grid-cols-3 gap-1 p-2">
                        {[0, 1, 2].map((i) => card(i, 'rounded-lg'))}
                    </span>
                    <span className="mt-auto h-3" style={{ background: p }} />
                </>
            );
            break;
        case 'minimal':
            body = (
                <>
                    <span className="flex h-4 items-center justify-between border-b px-2">
                        {bar('20%', p)}
                        {bar('30%')}
                    </span>
                    <span className="grid grid-cols-2 items-center gap-2 p-2">
                        <span className="grid gap-1">
                            {bar('90%', p)}
                            {bar('70%')}
                            <span
                                className="mt-1 block h-2.5 w-8 rounded-sm"
                                style={{ background: p }}
                            />
                        </span>
                        <span className="block h-12 rounded-sm border bg-slate-100" />
                    </span>
                    <span className="grid grid-cols-3 gap-1 px-2">
                        {[0, 1, 2].map((i) => card(i, 'rounded-sm', false))}
                    </span>
                </>
            );
            break;
        case 'school':
            body = (
                <>
                    <span className="h-2" style={{ background: p }} />
                    <span className="flex h-4 items-center justify-between border-b bg-white px-2">
                        {bar('18%', p)}
                        {bar('45%')}
                    </span>
                    <span
                        className="grid h-12 content-center gap-1 px-2"
                        style={{ background: p }}
                    >
                        {bar('55%', '#fff')}
                        {bar('35%', 'rgba(255,255,255,.6)')}
                    </span>
                    <span className="mx-2 -mt-2 grid grid-cols-4 gap-1 rounded-sm border bg-white p-1 shadow-sm">
                        {[0, 1, 2, 3].map((i) => (
                            <span key={i}>{bar('70%', s)}</span>
                        ))}
                    </span>
                    <span className="grid gap-1 p-2">
                        {[0, 1].map((i) => (
                            <span
                                key={i}
                                className="flex items-center gap-1 rounded-sm border bg-white p-1"
                            >
                                <span className="block h-3 w-5 rounded-sm bg-slate-200" />
                                {bar('50%')}
                            </span>
                        ))}
                    </span>
                </>
            );
            break;
        case 'creator':
            body = (
                <>
                    <span className="flex h-4 items-center border-b bg-white px-2">
                        {bar('20%', p)}
                    </span>
                    <span
                        className="m-2 grid grid-cols-[1fr_auto] items-center gap-2 rounded-xl p-2"
                        style={{ background: `${p}14` }}
                    >
                        <span className="grid gap-1">
                            {bar('90%', '#334155')}
                            {bar('60%')}
                            <span
                                className="mt-1 block h-2.5 w-8 rounded-full"
                                style={{ background: p }}
                            />
                        </span>
                        <span
                            className="block size-11 rounded-xl border-2 border-white bg-slate-300"
                            style={{ boxShadow: `3px 3px 0 ${p}` }}
                        />
                    </span>
                    <span className="grid grid-cols-2 gap-1.5 px-2">
                        {[0, 1].map((i) => card(i, 'rounded-xl'))}
                    </span>
                </>
            );
            break;
        default:
            body = (
                <>
                    <span className="flex h-4 items-center justify-between border-b bg-white px-2">
                        {bar('20%', p)}
                        {bar('35%')}
                    </span>
                    <span
                        className="m-2 grid h-12 content-center gap-1 rounded-lg px-2"
                        style={{ background: p }}
                    >
                        {bar('55%', '#fff')}
                        <span
                            className="block h-2.5 w-8 rounded"
                            style={{ background: a }}
                        />
                    </span>
                    <span className="grid grid-cols-4 gap-1 px-2">
                        {[0, 1, 2, 3].map((i) => card(i))}
                    </span>
                    <span className="mt-auto h-3 bg-[#0e1733]" />
                </>
            );
    }

    return (
        <span
            aria-hidden="true"
            className="flex aspect-[4/3] flex-col overflow-hidden rounded-lg border bg-slate-50"
        >
            {body}
        </span>
    );
}
