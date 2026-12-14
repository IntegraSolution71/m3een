import { usePage } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useSiteTemplate } from '@/hooks/use-site-template';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Paragraphs, SectionLink } from './section-link';
import type { PageBlock, SectionData, StatKey, TeacherCardData } from './types';

type HeroProps = {
    block: PageBlock;
    as?: 'h1' | 'h2';
    data?: SectionData;
};

/**
 * The academy's hero. Its shape follows the website template: Classic is a
 * rounded box, Bold a full-width cover, Minimal text beside an image,
 * School a full-width band with a figures strip, Creator the teacher's
 * photo beside their words. A dark overlay keeps text readable on photos.
 */
export function AcademyHero(props: HeroProps) {
    const template = useSiteTemplate();

    switch (template) {
        case 'bold':
            return <BoldHero {...props} />;
        case 'minimal':
            return <SplitHero {...props} />;
        case 'school':
            return <SchoolHero {...props} />;
        case 'creator':
            return <CreatorHero {...props} />;
        default:
            return <ClassicHero {...props} />;
    }
}

function Buttons({
    block,
    secondClass = 'bg-white text-brand hover:bg-white/90',
    firstVariant = 'brand-accent',
}: {
    block: PageBlock;
    secondClass?: string;
    firstVariant?: 'brand' | 'brand-accent';
}) {
    if (!block.cta_label && !block.cta2_label) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-3 pt-1">
            {block.cta_label && block.cta_href && (
                <Button asChild size="xl" variant={firstVariant}>
                    <SectionLink href={block.cta_href}>
                        {block.cta_label}
                    </SectionLink>
                </Button>
            )}
            {block.cta2_label && block.cta2_href && (
                <Button asChild size="xl" className={secondClass}>
                    <SectionLink href={block.cta2_href}>
                        {block.cta2_label}
                    </SectionLink>
                </Button>
            )}
        </div>
    );
}

function Cover({ image }: { image: string }) {
    return (
        <>
            <img
                src={image}
                alt=""
                className="absolute inset-0 -z-20 size-full object-cover"
                fetchPriority="high"
            />
            <div className="absolute inset-0 -z-10 from-[#0a1228]/90 via-[#0a1228]/60 to-[#0a1228]/15 ltr:bg-linear-to-r rtl:bg-linear-to-l" />
        </>
    );
}

function Eyebrow({
    text,
    className,
}: {
    text?: string | null;
    className?: string;
}) {
    return text ? (
        <span
            className={cn(
                'w-fit rounded-full bg-white/15 px-3 py-1 text-sm font-semibold',
                className,
            )}
        >
            {text}
        </span>
    ) : null;
}

function ClassicHero({ block, as: Tag = 'h1' }: HeroProps) {
    const { brand } = usePage().props;
    const image = brand?.heroImageUrl;

    return (
        <section data-block="hero" className="site-container pt-4 md:pt-6">
            <div
                className={cn(
                    'relative isolate flex min-h-[360px] items-center overflow-hidden rounded-3xl bg-brand md:min-h-[440px]',
                    image ? 'text-white' : 'text-brand-foreground',
                )}
            >
                {image && <Cover image={image} />}
                {!image && (
                    <div
                        aria-hidden="true"
                        className="absolute -end-24 -top-24 -z-10 size-96 rounded-full bg-white/10 blur-2xl"
                    />
                )}
                <div className="grid max-w-2xl gap-5 px-6 py-12 md:px-14 md:py-16">
                    <Eyebrow text={block.eyebrow} />
                    {block.heading && (
                        <Tag
                            data-brand-heading=""
                            className="text-3xl leading-tight font-bold md:text-5xl"
                        >
                            {block.heading}
                        </Tag>
                    )}
                    <div className="grid gap-3 text-lg opacity-90">
                        <Paragraphs text={block.body} />
                    </div>
                    <Buttons block={block} />
                </div>
            </div>
        </section>
    );
}

/** Full width, edge to edge, centred and loud. */
function BoldHero({ block, as: Tag = 'h1' }: HeroProps) {
    const { brand } = usePage().props;
    const image = brand?.heroImageUrl;

    return (
        <section
            data-block="hero"
            data-hero="bold"
            className={cn(
                'relative isolate flex min-h-[440px] items-center overflow-hidden md:min-h-[560px]',
                image
                    ? 'text-white'
                    : 'bg-linear-to-br from-brand to-brand-secondary text-brand-foreground',
            )}
        >
            {image && <Cover image={image} />}
            {!image && (
                <>
                    <div
                        aria-hidden="true"
                        className="absolute -start-32 -bottom-40 -z-10 size-[28rem] rounded-full bg-brand-accent/30 blur-3xl"
                    />
                    <div
                        aria-hidden="true"
                        className="absolute -end-20 -top-24 -z-10 size-96 rounded-full bg-white/15 blur-2xl"
                    />
                </>
            )}
            <div className="site-container grid justify-items-center gap-6 py-16 text-center md:py-24">
                <Eyebrow
                    text={block.eyebrow}
                    className="bg-brand-accent text-brand-accent-foreground"
                />
                {block.heading && (
                    <Tag
                        data-brand-heading=""
                        className="max-w-4xl text-4xl leading-[1.15] font-extrabold md:text-6xl"
                    >
                        {block.heading}
                    </Tag>
                )}
                <div className="grid max-w-2xl gap-3 text-lg opacity-90 md:text-xl">
                    <Paragraphs text={block.body} />
                </div>
                <div className="flex justify-center">
                    <Buttons block={block} />
                </div>
            </div>
        </section>
    );
}

/** Text on the page background, the image beside it. */
function SplitHero({ block, as: Tag = 'h1' }: HeroProps) {
    const { brand } = usePage().props;
    const image = brand?.heroImageUrl;

    return (
        <section
            data-block="hero"
            data-hero="split"
            className="site-container grid items-center gap-10 py-12 md:grid-cols-2 md:py-20"
        >
            <div className="grid gap-5">
                {block.eyebrow && (
                    <span className="text-sm font-semibold tracking-wide text-brand-secondary uppercase">
                        {block.eyebrow}
                    </span>
                )}
                {block.heading && (
                    <Tag
                        data-brand-heading=""
                        className="text-3xl leading-tight font-semibold text-foreground md:text-5xl"
                    >
                        {block.heading}
                    </Tag>
                )}
                <div className="grid gap-3 text-lg text-muted-foreground">
                    <Paragraphs text={block.body} />
                </div>
                <Buttons
                    block={block}
                    firstVariant="brand"
                    secondClass="border bg-transparent text-foreground hover:bg-muted"
                />
            </div>
            <div className="relative aspect-[4/3] overflow-hidden rounded-2xl border bg-muted">
                {image ? (
                    <img
                        src={image}
                        alt=""
                        className="size-full object-cover"
                        fetchPriority="high"
                    />
                ) : (
                    <div
                        aria-hidden="true"
                        className="grid size-full place-items-center bg-brand/5"
                    >
                        <div className="grid w-3/5 gap-3">
                            <div className="h-3 w-2/3 rounded-full bg-brand/30" />
                            <div className="h-3 rounded-full bg-brand/15" />
                            <div className="h-3 w-5/6 rounded-full bg-brand/15" />
                            <div className="mt-4 h-24 rounded-xl border border-brand/20 bg-card" />
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}

const statLabels: Record<StatKey, string> = {
    courses: 'Courses',
    lessons: 'Lessons',
    students: 'Students',
    teachers: 'Teachers',
};

/** A full-width band, then the academy's figures on a strip below it. */
function SchoolHero({ block, as: Tag = 'h1', data }: HeroProps) {
    const { brand } = usePage().props;
    const { t, locale } = useTrans();
    const image = brand?.heroImageUrl;
    const stats = (data && 'stats' in data ? data.stats : {}) ?? {};
    const entries = Object.entries(stats) as [StatKey, number][];
    const number = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-US');

    return (
        <section data-block="hero" data-hero="school">
            <div
                className={cn(
                    'relative isolate overflow-hidden bg-brand',
                    image ? 'text-white' : 'text-brand-foreground',
                )}
            >
                {image && <Cover image={image} />}
                <div
                    className={cn(
                        'site-container grid gap-5 pt-14 md:pt-20',
                        entries.length > 0
                            ? 'pb-20 md:pb-24'
                            : 'pb-14 md:pb-20',
                    )}
                >
                    <Eyebrow text={block.eyebrow} />
                    {block.heading && (
                        <Tag
                            data-brand-heading=""
                            className="max-w-3xl text-3xl leading-tight font-bold md:text-5xl"
                        >
                            {block.heading}
                        </Tag>
                    )}
                    <div className="grid max-w-2xl gap-3 text-lg opacity-90">
                        <Paragraphs text={block.body} />
                    </div>
                    <Buttons block={block} />
                </div>
            </div>
            {entries.length > 0 && (
                <div className="site-container relative -mt-10">
                    <dl
                        data-test="hero-stats"
                        className="grid grid-cols-2 divide-border rounded-xl border bg-card shadow-lg md:grid-cols-4 md:divide-x rtl:md:divide-x-reverse"
                    >
                        {entries.map(([key, value]) => (
                            <div
                                key={key}
                                className="grid gap-0.5 px-4 py-5 text-center"
                            >
                                <dt className="order-2 text-sm text-muted-foreground">
                                    {t(statLabels[key])}
                                </dt>
                                <dd className="order-1 text-2xl font-bold text-brand md:text-3xl">
                                    {number.format(value)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
            )}
        </section>
    );
}

/** The teacher's photo and name beside their welcome. */
function CreatorHero({ block, as: Tag = 'h1', data }: HeroProps) {
    const { brand } = usePage().props;
    const lead: TeacherCardData | null =
        data && 'lead' in data ? data.lead : null;
    const photo = lead?.photo_url ?? brand?.heroImageUrl ?? null;

    return (
        <section
            data-block="hero"
            data-hero="creator"
            className="site-container pt-4 md:pt-6"
        >
            <div className="relative isolate grid items-center gap-10 overflow-hidden rounded-3xl bg-brand/5 px-6 py-12 md:grid-cols-[1.2fr_1fr] md:px-14 md:py-16">
                <div
                    aria-hidden="true"
                    className="absolute -start-24 -bottom-24 -z-10 size-80 rounded-full bg-brand-accent/15 blur-3xl"
                />
                <div className="grid gap-5">
                    {block.eyebrow && (
                        <span className="w-fit rounded-full bg-brand/10 px-3 py-1 text-sm font-semibold text-brand">
                            {block.eyebrow}
                        </span>
                    )}
                    {block.heading && (
                        <Tag
                            data-brand-heading=""
                            className="text-3xl leading-tight font-bold text-foreground md:text-5xl"
                        >
                            {block.heading}
                        </Tag>
                    )}
                    <div className="grid gap-3 text-lg text-muted-foreground">
                        <Paragraphs text={block.body} />
                    </div>
                    <Buttons
                        block={block}
                        firstVariant="brand"
                        secondClass="border border-brand/30 bg-card text-brand hover:bg-brand/5"
                    />
                </div>
                <figure className="grid justify-items-center gap-4">
                    <div className="relative">
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 translate-x-3 translate-y-3 rounded-[2rem] bg-brand"
                        />
                        <div className="relative size-64 overflow-hidden rounded-[2rem] border-4 border-card bg-muted md:size-80">
                            {photo ? (
                                <img
                                    src={photo}
                                    alt={lead?.name ?? ''}
                                    className="size-full object-cover"
                                    fetchPriority="high"
                                />
                            ) : (
                                <div className="grid size-full place-items-center bg-linear-to-br from-brand/15 to-brand-accent/15 text-brand">
                                    <UserRound
                                        className="size-24"
                                        aria-hidden="true"
                                    />
                                </div>
                            )}
                        </div>
                    </div>
                    {lead && (
                        <figcaption className="grid gap-0.5 text-center">
                            <span
                                data-brand-heading=""
                                className="text-lg font-bold"
                            >
                                {lead.name}
                            </span>
                            {lead.headline && (
                                <span className="text-sm text-muted-foreground">
                                    {lead.headline}
                                </span>
                            )}
                        </figcaption>
                    )}
                </figure>
            </div>
        </section>
    );
}
