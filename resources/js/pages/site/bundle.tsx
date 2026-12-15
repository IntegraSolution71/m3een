import { Head, Link, router, usePage } from '@inertiajs/react';
import { Package } from 'lucide-react';
import { CourseCard } from '@/components/courses/course-card';
import type { CourseCardData } from '@/components/courses/course-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { formatPrice } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { login, register } from '@/routes';
import { index as learn } from '@/routes/learn';
import { BuyButtons } from '@/components/payments/order-status';
import { buy, enroll } from '@/routes/site/bundles';

type Props = {
    bundle: {
        id: string;
        slug: string;
        title: string;
        description: string | null;
        price_minor: number;
        currency: string;
        access_days: number | null;
        is_free: boolean;
        separate_minor: number | null;
    };
    courses: CourseCardData[];
    enrolled: boolean;
    paymentOptions: string[];
    buyFor: { id: string; name: string }[];
};

/** A bundle's page on the academy site. */
export default function SiteBundle({
    bundle,
    courses,
    enrolled,
    paymentOptions,
    buyFor,
}: Props) {
    const { t, locale } = useTrans();
    const { auth, errors } = usePage<{ errors: Record<string, string> }>()
        .props;

    return (
        <>
            <Head title={bundle.title} />
            <section className="border-b bg-muted/40">
                <div className="mx-auto grid max-w-6xl gap-4 px-4 py-10">
                    <div className="flex items-center gap-2 text-sm text-[var(--brand-primary)]">
                        <Package className="size-5" />
                        {t('Bundle of :count courses', {
                            count: courses.length,
                        })}
                    </div>
                    <h1 className="text-3xl font-bold">{bundle.title}</h1>
                    {bundle.description && (
                        <p className="max-w-3xl leading-relaxed whitespace-pre-line text-muted-foreground">
                            {bundle.description}
                        </p>
                    )}
                    <div className="flex flex-wrap items-center gap-4">
                        <span className="text-2xl font-semibold">
                            {bundle.is_free
                                ? t('Free')
                                : formatPrice(
                                      bundle.price_minor,
                                      bundle.currency,
                                      locale,
                                  )}
                        </span>
                        {bundle.separate_minor !== null &&
                            bundle.separate_minor > bundle.price_minor && (
                                <span className="text-muted-foreground line-through">
                                    {formatPrice(
                                        bundle.separate_minor,
                                        bundle.currency,
                                        locale,
                                    )}
                                </span>
                            )}
                        {bundle.access_days && (
                            <span className="text-sm text-muted-foreground">
                                {t('Access for :days days', {
                                    days: bundle.access_days,
                                })}
                            </span>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        {enrolled ? (
                            <Button asChild>
                                <Link href={learn()}>
                                    {t('Go to my courses')}
                                </Link>
                            </Button>
                        ) : bundle.is_free ? (
                            auth.user ? (
                                <Button
                                    onClick={() =>
                                        router.post(enroll.url(bundle.slug))
                                    }
                                >
                                    {t('Enroll for free')}
                                </Button>
                            ) : (
                                <>
                                    <Button asChild>
                                        <Link href={register()}>
                                            {t('Sign up to enroll')}
                                        </Link>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={login()}>
                                            {t('Log in')}
                                        </Link>
                                    </Button>
                                </>
                            )
                        ) : auth.user ? (
                            <BuyButtons
                                url={buy.url(bundle.slug)}
                                options={paymentOptions}
                                error={errors.payment}
                                couponError={errors.coupon}
                                buyFor={buyFor}
                            />
                        ) : (
                            <>
                                <Button asChild>
                                    <Link href={register()}>
                                        {t('Sign up to buy')}
                                    </Link>
                                </Button>
                                <Button asChild variant="outline">
                                    <Link href={login()}>{t('Log in')}</Link>
                                </Button>
                            </>
                        )}
                    </div>
                    <InputError message={errors.bundle} />
                </div>
            </section>
            <section className="mx-auto grid max-w-6xl gap-6 px-4 py-10">
                <h2 className="text-xl font-semibold">
                    {t('Courses in this bundle')}
                </h2>
                <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {courses.map((course) => (
                        <CourseCard key={course.id} course={course} />
                    ))}
                </div>
            </section>
        </>
    );
}
