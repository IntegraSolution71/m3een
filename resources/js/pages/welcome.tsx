import { Head, Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    BookOpen,
    Building2,
    Check,
    ClipboardCheck,
    CreditCard,
    Globe,
    LayoutTemplate,
    Megaphone,
    Menu,
    Palette,
    ShieldCheck,
    Sparkles,
    Users,
    Video,
} from 'lucide-react';
import { useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { dashboard, login, register } from '@/routes';

type Plan = {
    code: string;
    name: string;
    description: string | null;
    custom: boolean;
    prices: { interval: string; currency: string; amount_minor: number }[];
    limits: Record<string, number | null>;
};

type ShowcaseAcademy = {
    name: string;
    type: string;
    tagline: string | null;
    color: string;
    courses: number;
    url: string;
};

const LIMITS: { key: string; label: string; unit?: 'gb' }[] = [
    { key: 'max_active_students', label: 'Active students' },
    { key: 'max_published_courses', label: 'Published courses' },
    { key: 'max_teachers', label: 'Teachers' },
    { key: 'storage_gb', label: 'Storage', unit: 'gb' },
    { key: 'live_sessions_per_month', label: 'Live sessions per month' },
    { key: 'custom_domains', label: 'Custom domains' },
];

const FEATURES: [typeof Globe, string, string][] = [
    [
        LayoutTemplate,
        'A complete academy website',
        'Homepage, course catalogue, course pages, teachers, about and contact, ready on day one and edited section by section.',
    ],
    [
        Palette,
        'Your brand, not ours',
        'Your logo, colours, fonts and domain. Students see your academy, from the homepage to the certificate.',
    ],
    [
        BookOpen,
        'Courses and protected video',
        'Sections, lessons, files, streaming video, prerequisites, bundles and progress tracking.',
    ],
    [
        ClipboardCheck,
        'Exams and assignments',
        'Question banks, automatic and manual grading, results and certificates.',
    ],
    [
        Video,
        'Live classes',
        'Schedule Zoom sessions from your own account, with reminders and attendance.',
    ],
    [
        CreditCard,
        'Payments to your own account',
        'Connect Paymob, Fawry, Stripe or PayPal. Student payments go straight to you, with no commission.',
    ],
    [
        Building2,
        'Built for institutions too',
        'Branches, departments, teachers, assistants, parents and custom roles.',
    ],
    [
        Megaphone,
        'Marketing and messaging',
        'Coupons, announcements, email, SMS and WhatsApp reminders, and analytics.',
    ],
];

const FAQS: [string, string][] = [
    [
        'Do I need a developer or designer?',
        'No. Every academy starts with a full website and you change it from your dashboard: sections, colours, images and text.',
    ],
    [
        'Who receives the students’ payments?',
        'You do. You connect your own payment gateway account and students pay you directly. M3een charges only its subscription.',
    ],
    [
        'Can I use my own domain?',
        'Yes. Every academy gets name.m3een.io, and you can connect your own domain with automatic SSL.',
    ],
    [
        'Is it available in Arabic and English?',
        'Yes. Your academy works in both languages, with full right-to-left support for Arabic.',
    ],
    [
        'Is my academy’s data kept separate?',
        'Yes. Each academy’s data is isolated at the database level, and M3een support can only see it when you allow it, for a limited time.',
    ],
    [
        'What happens if my subscription ends?',
        'Your data is never deleted automatically. Your academy becomes read-only until you renew.',
    ],
];

/**
 * The M3een website on app.m3een.io. It always uses M3een's own identity
 * (navy, blue and teal), never an academy's brand, so it is easy to tell
 * apart from the academy websites it creates.
 */
export default function Welcome({
    plans,
    showPrices,
    hasTrial,
    signupsOpen,
    showcase,
}: {
    plans: Plan[];
    showPrices: boolean;
    hasTrial: boolean;
    signupsOpen: boolean;
    showcase: ShowcaseAcademy[];
}) {
    const { t } = useTrans();
    const { auth } = usePage().props;
    const [menuOpen, setMenuOpen] = useState(false);
    const start = auth.user ? dashboard() : register();
    const startLabel = auth.user ? t('My academies') : t('Create your academy');
    const nav = [
        ['#features', t('Features')],
        ['#how', t('How it works')],
        ['#pricing', t('Pricing')],
        ['#faq', t('Questions')],
    ] as const;

    return (
        <>
            <Head title={t('M3een: your own online academy')}>
                <meta
                    name="description"
                    content={t(
                        'M3een gives teachers and institutions a branded academy: courses, students, exams, live classes, and payments straight to your own account.',
                    )}
                />
                <meta property="og:title" content="مَعين — M3een" />
                <meta property="og:type" content="website" />
            </Head>
            <div className="min-h-screen bg-background text-foreground">
                <a
                    href="#main"
                    className="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-card focus:px-4 focus:py-2"
                >
                    {t('Skip to content')}
                </a>
                <header className="sticky top-0 z-40 border-b bg-background/90 backdrop-blur">
                    <div className="site-container flex h-16 items-center justify-between gap-4">
                        <Link
                            href="/"
                            className="flex items-center gap-2 rounded-lg bg-white px-1.5 py-0.5"
                        >
                            <AppLogoIcon className="h-9 w-auto" />
                        </Link>
                        <nav
                            aria-label={t('Main')}
                            className="hidden items-center gap-6 text-sm font-medium lg:flex"
                        >
                            {nav.map(([href, label]) => (
                                <a
                                    key={href}
                                    href={href}
                                    className="text-muted-foreground hover:text-foreground"
                                >
                                    {label}
                                </a>
                            ))}
                        </nav>
                        <div className="flex items-center gap-2">
                            <LanguageSwitcher />
                            {!auth.user && (
                                <Button
                                    asChild
                                    variant="ghost"
                                    className="hidden sm:inline-flex"
                                >
                                    <Link href={login()}>{t('Log in')}</Link>
                                </Button>
                            )}
                            <Button
                                asChild
                                className="hidden bg-blue text-white hover:bg-blue/90 sm:inline-flex"
                            >
                                <Link href={start}>{startLabel}</Link>
                            </Button>
                            <Sheet open={menuOpen} onOpenChange={setMenuOpen}>
                                <SheetTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="lg:hidden"
                                        aria-label={t('Menu')}
                                    >
                                        <Menu className="size-5" />
                                    </Button>
                                </SheetTrigger>
                                <SheetContent side="right">
                                    <SheetHeader>
                                        <SheetTitle>{t('Menu')}</SheetTitle>
                                    </SheetHeader>
                                    <nav className="grid gap-1 px-4">
                                        {nav.map(([href, label]) => (
                                            <a
                                                key={href}
                                                href={href}
                                                onClick={() =>
                                                    setMenuOpen(false)
                                                }
                                                className="rounded-lg px-3 py-2 font-medium hover:bg-muted"
                                            >
                                                {label}
                                            </a>
                                        ))}
                                        {!auth.user && (
                                            <Link
                                                href={login()}
                                                className="rounded-lg px-3 py-2 font-medium hover:bg-muted"
                                            >
                                                {t('Log in')}
                                            </Link>
                                        )}
                                        <Button
                                            asChild
                                            className="mt-2 bg-blue text-white hover:bg-blue/90"
                                        >
                                            <Link href={start}>
                                                {startLabel}
                                            </Link>
                                        </Button>
                                    </nav>
                                </SheetContent>
                            </Sheet>
                        </div>
                    </div>
                </header>

                <main id="main">
                    {/* Hero */}
                    <section className="relative overflow-hidden bg-navy text-white">
                        <div
                            className="pointer-events-none absolute inset-0 opacity-40"
                            style={{
                                background:
                                    'radial-gradient(60rem 30rem at 85% -10%, #2563EB 0%, transparent 60%), radial-gradient(40rem 24rem at 0% 110%, #0F766E 0%, transparent 60%)',
                            }}
                            aria-hidden="true"
                        />
                        <div className="site-container relative grid items-center gap-12 py-16 md:py-24 lg:grid-cols-2">
                            <div className="grid gap-6">
                                <span className="inline-flex w-fit items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-sm">
                                    <Sparkles
                                        className="size-4 text-teal-soft"
                                        aria-hidden="true"
                                    />
                                    {t('For teachers, centres and schools')}
                                </span>
                                <h1 className="text-4xl leading-tight font-bold tracking-tight md:text-5xl">
                                    {t(
                                        'Your own online academy, under your own name',
                                    )}
                                </h1>
                                <p className="max-w-xl text-lg text-white/80">
                                    {t(
                                        'M3een gives teachers and institutions a branded academy: courses, students, exams, live classes, and payments straight to your own account.',
                                    )}
                                </p>
                                <div className="flex flex-wrap gap-3">
                                    {(signupsOpen || auth.user) && (
                                        <Button
                                            asChild
                                            size="xl"
                                            className="bg-blue text-white hover:bg-blue/90"
                                        >
                                            <Link href={start}>
                                                {startLabel}
                                            </Link>
                                        </Button>
                                    )}
                                    <Button
                                        asChild
                                        size="xl"
                                        variant="outline"
                                        className="border-white/30 bg-transparent text-white hover:bg-white/10 hover:text-white"
                                    >
                                        <a href="#features">
                                            {t('See what you get')}
                                        </a>
                                    </Button>
                                </div>
                                {hasTrial && signupsOpen && !auth.user && (
                                    <p className="text-sm text-white/70">
                                        {t(
                                            'Start with a free trial. No card needed.',
                                        )}
                                    </p>
                                )}
                            </div>
                            <HeroPreview />
                        </div>
                    </section>

                    {/* Benefits */}
                    <section
                        aria-label={t('Why M3een')}
                        className="border-b bg-card"
                    >
                        <ul className="site-container grid gap-6 py-10 sm:grid-cols-2 lg:grid-cols-4">
                            {(
                                [
                                    [
                                        Globe,
                                        'Ready in minutes',
                                        'A full academy website the moment you sign up.',
                                    ],
                                    [
                                        CreditCard,
                                        'No commission',
                                        'Students pay your own gateway account.',
                                    ],
                                    [
                                        ShieldCheck,
                                        'Private by design',
                                        'Each academy’s data is kept apart.',
                                    ],
                                    [
                                        BarChart3,
                                        'Grows with you',
                                        'From one teacher to a school with branches.',
                                    ],
                                ] as const
                            ).map(([Icon, title, body]) => (
                                <li key={title} className="flex gap-3">
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-teal/10 text-teal">
                                        <Icon
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <span className="grid gap-0.5">
                                        <span className="font-semibold">
                                            {t(title)}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {t(body)}
                                        </span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>

                    {/* How it works */}
                    <section id="how" className="site-section scroll-mt-20">
                        <div className="site-container grid gap-10">
                            <Heading
                                title={t('How it works')}
                                body={t(
                                    'Three steps from sign-up to your first student.',
                                )}
                            />
                            <ol className="grid gap-6 md:grid-cols-3">
                                {(
                                    [
                                        [
                                            'Create your academy',
                                            'Choose a name and an address such as name.m3een.io. Your website is ready straight away.',
                                        ],
                                        [
                                            'Make it yours',
                                            'Add your logo and colours, arrange your homepage and publish your courses.',
                                        ],
                                        [
                                            'Welcome students',
                                            'Connect your payment gateway and share your link. Students sign up, pay you and start learning.',
                                        ],
                                    ] as const
                                ).map(([title, body], i) => (
                                    <li
                                        key={title}
                                        className="grid gap-3 rounded-2xl border bg-card p-6 shadow-xs"
                                    >
                                        <span className="flex size-10 items-center justify-center rounded-full bg-navy text-lg font-bold text-white">
                                            {(i + 1).toLocaleString()}
                                        </span>
                                        <h3 className="text-lg font-semibold">
                                            {t(title)}
                                        </h3>
                                        <p className="text-muted-foreground">
                                            {t(body)}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    {/* Features */}
                    <section
                        id="features"
                        className="site-section scroll-mt-20 bg-card"
                    >
                        <div className="site-container grid gap-10">
                            <Heading
                                title={t('Everything an academy needs')}
                                body={t(
                                    'One platform for your website, teaching, students and payments.',
                                )}
                            />
                            <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                {FEATURES.map(([Icon, title, body]) => (
                                    <li
                                        key={title}
                                        className="grid content-start gap-3 rounded-2xl border bg-background p-5"
                                    >
                                        <span className="flex size-10 items-center justify-center rounded-xl bg-blue/10 text-blue">
                                            <Icon
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <h3 className="font-semibold">
                                            {t(title)}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {t(body)}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </section>

                    {/* Showcase */}
                    {showcase.length > 0 && (
                        <section className="site-section" data-test="showcase">
                            <div className="site-container grid gap-10">
                                <Heading
                                    title={t('Academies on M3een')}
                                    body={t(
                                        'Each one with its own name, brand and website.',
                                    )}
                                />
                                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    {showcase.map((a) => (
                                        <li key={a.url}>
                                            <a
                                                href={a.url}
                                                className="grid h-full gap-3 overflow-hidden rounded-2xl border bg-card shadow-xs transition-shadow hover:shadow-md"
                                            >
                                                <span
                                                    className="block h-2"
                                                    style={{
                                                        background: a.color,
                                                    }}
                                                    aria-hidden="true"
                                                />
                                                <span className="grid gap-1 px-5 pb-5">
                                                    <span className="font-semibold">
                                                        {a.name}
                                                    </span>
                                                    {a.tagline && (
                                                        <span className="text-sm text-muted-foreground">
                                                            {a.tagline}
                                                        </span>
                                                    )}
                                                    <span className="text-xs text-muted-foreground">
                                                        {t(':count courses', {
                                                            count: String(
                                                                a.courses,
                                                            ),
                                                        })}
                                                    </span>
                                                </span>
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </section>
                    )}

                    {/* Pricing */}
                    {plans.length > 0 && (
                        <section
                            id="pricing"
                            className="site-section scroll-mt-20 bg-card"
                            data-test="pricing"
                        >
                            <div className="site-container grid gap-10">
                                <Heading
                                    title={t('Plans for every size')}
                                    body={
                                        showPrices
                                            ? t(
                                                  'Pay monthly or yearly. Change plans at any time.',
                                              )
                                            : t(
                                                  'Prices will be announced at launch. Create your academy now and try it free.',
                                              )
                                    }
                                />
                                <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                    {plans.map((plan) => (
                                        <PlanCard
                                            key={plan.code}
                                            plan={plan}
                                            showPrices={showPrices}
                                            start={start}
                                        />
                                    ))}
                                </ul>
                            </div>
                        </section>
                    )}

                    {/* FAQ */}
                    <section id="faq" className="site-section scroll-mt-20">
                        <div className="site-container grid max-w-3xl gap-8">
                            <Heading title={t('Common questions')} />
                            <div className="grid gap-3">
                                {FAQS.map(([q, a]) => (
                                    <details
                                        key={q}
                                        className="group rounded-2xl border bg-card p-5 open:shadow-xs"
                                    >
                                        <summary className="cursor-pointer list-none font-semibold marker:hidden">
                                            <span className="flex items-center justify-between gap-4">
                                                {t(q)}
                                                <span
                                                    className="text-xl text-muted-foreground transition-transform group-open:rotate-45"
                                                    aria-hidden="true"
                                                >
                                                    +
                                                </span>
                                            </span>
                                        </summary>
                                        <p className="mt-3 text-muted-foreground">
                                            {t(a)}
                                        </p>
                                    </details>
                                ))}
                            </div>
                        </div>
                    </section>

                    {/* Final call */}
                    <section className="site-section pt-0">
                        <div className="site-container">
                            <div className="grid gap-6 rounded-3xl bg-navy p-8 text-white md:grid-cols-[1fr_auto] md:items-center md:p-12">
                                <div className="grid gap-2">
                                    <h2 className="text-2xl font-bold md:text-3xl">
                                        {t('Open your academy’s doors today')}
                                    </h2>
                                    <p className="text-white/80">
                                        {t(
                                            'Your website, your courses and your students, under your own name.',
                                        )}
                                    </p>
                                </div>
                                {(signupsOpen || auth.user) && (
                                    <Button
                                        asChild
                                        size="xl"
                                        className="bg-white text-navy hover:bg-white/90"
                                    >
                                        <Link href={start}>{startLabel}</Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    </section>
                </main>

                <footer className="border-t bg-card">
                    <div className="site-container flex flex-col items-center justify-between gap-4 py-8 text-sm text-muted-foreground md:flex-row">
                        <span className="flex items-center gap-2">
                            <span className="rounded-md bg-white px-1">
                                <AppLogoIcon className="h-7 w-auto" />
                            </span>
                            © {new Date().getFullYear()} m3een.io
                        </span>
                        <nav
                            aria-label={t('Footer')}
                            className="flex flex-wrap gap-4"
                        >
                            {nav.map(([href, label]) => (
                                <a
                                    key={href}
                                    href={href}
                                    className="hover:text-foreground"
                                >
                                    {label}
                                </a>
                            ))}
                            <Link
                                href={login()}
                                className="hover:text-foreground"
                            >
                                {t('Log in')}
                            </Link>
                        </nav>
                    </div>
                </footer>
            </div>
        </>
    );
}

function Heading({ title, body }: { title: string; body?: string }) {
    return (
        <div className="mx-auto grid max-w-2xl gap-3 text-center">
            <h2 className="text-3xl font-bold tracking-tight text-navy md:text-4xl dark:text-white">
                {title}
            </h2>
            {body && <p className="text-lg text-muted-foreground">{body}</p>}
        </div>
    );
}

function PlanCard({
    plan,
    showPrices,
    start,
}: {
    plan: Plan;
    showPrices: boolean;
    start: ReturnType<typeof register>;
}) {
    const { t, locale } = useTrans();
    const monthly = plan.prices.find((p) => p.interval === 'month');
    const yearly = plan.prices.find((p) => p.interval === 'year');
    const featured = plan.code === 'professional';
    const limit = (value: number | null | undefined, unit?: 'gb') => {
        if (value === null) {
            return t('Unlimited');
        }

        if (value === undefined) {
            return null;
        }

        return unit === 'gb'
            ? value >= 1024
                ? `${(value / 1024).toLocaleString(locale)} TB`
                : `${value.toLocaleString(locale)} GB`
            : value.toLocaleString(locale);
    };

    return (
        <li
            className={`relative flex flex-col gap-5 rounded-2xl border bg-background p-6 ${featured ? 'border-blue shadow-md ring-1 ring-blue' : ''}`}
            data-test="plan"
        >
            {featured && (
                <span className="absolute start-6 -top-3 rounded-full bg-blue px-3 py-0.5 text-xs font-semibold text-white">
                    {t('Most popular')}
                </span>
            )}
            <div className="grid gap-1">
                <h3 className="text-lg font-semibold">{plan.name}</h3>
                {plan.description && (
                    <p className="text-sm text-muted-foreground">
                        {plan.description}
                    </p>
                )}
            </div>
            <div className="min-h-14">
                {plan.custom ? (
                    <p className="text-2xl font-bold">{t('Custom pricing')}</p>
                ) : showPrices && monthly ? (
                    <>
                        <p className="text-3xl font-bold">
                            {formatPrice(
                                monthly.amount_minor,
                                monthly.currency,
                                locale,
                            )}
                            <span className="text-sm font-normal text-muted-foreground">
                                {' '}
                                / {t('month')}
                            </span>
                        </p>
                        {yearly && (
                            <p className="text-sm text-muted-foreground">
                                {t('or :price a year', {
                                    price: formatPrice(
                                        yearly.amount_minor,
                                        yearly.currency,
                                        locale,
                                    ),
                                })}
                            </p>
                        )}
                    </>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('Price announced at launch')}
                    </p>
                )}
            </div>
            <ul className="grid gap-2 text-sm">
                {LIMITS.map(({ key, label, unit }) => {
                    const value = limit(plan.limits[key], unit);

                    return value === null || value === '0' ? null : (
                        <li key={key} className="flex items-start gap-2">
                            <Check
                                className="mt-0.5 size-4 shrink-0 text-teal"
                                aria-hidden="true"
                            />
                            <span>
                                <span className="font-medium">{value}</span>{' '}
                                {t(label)}
                            </span>
                        </li>
                    );
                })}
            </ul>
            <Button
                asChild
                className={`mt-auto ${featured ? 'bg-blue text-white hover:bg-blue/90' : ''}`}
                variant={featured ? 'default' : 'outline'}
            >
                <Link href={start}>
                    {plan.custom ? t('Contact us') : t('Get started')}
                </Link>
            </Button>
        </li>
    );
}

function HeroPreview() {
    const { t } = useTrans();

    return (
        <div className="relative mx-auto w-full max-w-lg" aria-hidden="true">
            <div className="overflow-hidden rounded-2xl bg-white text-slate-900 shadow-2xl ring-1 ring-white/20">
                <div className="flex items-center gap-1.5 border-b bg-slate-50 px-4 py-2.5">
                    <span className="size-2.5 rounded-full bg-slate-300" />
                    <span className="size-2.5 rounded-full bg-slate-300" />
                    <span className="size-2.5 rounded-full bg-slate-300" />
                    <span className="ms-3 rounded-md bg-white px-2 py-0.5 text-xs text-slate-500 ring-1 ring-slate-200">
                        your-academy.m3een.io
                    </span>
                </div>
                <div className="grid gap-4 bg-gradient-to-br from-teal to-navy p-6 text-white">
                    <span className="h-2 w-20 rounded-full bg-white/50" />
                    <span className="h-4 w-3/4 rounded-full bg-white" />
                    <span className="h-3 w-1/2 rounded-full bg-white/60" />
                    <span className="h-8 w-28 rounded-lg bg-amber-400" />
                </div>
                <div className="grid grid-cols-3 gap-3 p-4">
                    {[0, 1, 2].map((i) => (
                        <div
                            key={i}
                            className="grid gap-2 rounded-xl border p-2"
                        >
                            <span className="aspect-video rounded-lg bg-slate-100" />
                            <span className="h-2 w-full rounded-full bg-slate-200" />
                            <span className="h-2 w-2/3 rounded-full bg-slate-200" />
                        </div>
                    ))}
                </div>
            </div>
            <div className="absolute -start-5 -bottom-5 hidden items-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-medium text-slate-900 shadow-lg sm:flex">
                <Users className="size-4 text-teal" />
                {t('Welcome students')}
            </div>
        </div>
    );
}
