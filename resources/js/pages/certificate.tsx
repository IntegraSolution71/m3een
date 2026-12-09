import { Form, Head, usePage } from '@inertiajs/react';
import { BadgeCheck, Printer, ShieldAlert } from 'lucide-react';
import { BrandStyle } from '@/components/academy/brand-style';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { verify } from '@/routes/certificates';

type Props = {
    certificate: {
        serial: string;
        valid: boolean;
        revoked_at: string | null;
        student_name: string;
        course_title: string;
        issued_on: string;
        heading: string;
        body: string;
        signature_name: string | null;
        signature_title: string | null;
        accent_color: string | null;
        locale: string;
        dir: 'rtl' | 'ltr';
    };
};

/**
 * A certificate, ready to print or save as PDF from the browser, with its
 * verification status above it. Anyone with the serial may open it.
 */
export default function CertificatePage({ certificate: c }: Props) {
    const { t } = useTrans();
    const { brand, name } = usePage().props;
    const accent = c.accent_color ?? 'var(--brand-primary, #1f2937)';

    return (
        <>
            <Head title={`${c.heading} - ${c.student_name}`}>
                <meta name="robots" content="noindex" />
            </Head>
            <BrandStyle />
            <div className="min-h-screen bg-muted/40 p-4 print:bg-white print:p-0">
                <div className="mx-auto mb-4 flex max-w-4xl flex-wrap items-center justify-between gap-3 print:hidden">
                    {c.valid ? (
                        <p className="flex items-center gap-2 text-sm font-medium text-green-700 dark:text-green-300">
                            <BadgeCheck className="size-5" />
                            {t(
                                'This certificate is valid and was issued by :academy.',
                                { academy: name },
                            )}
                        </p>
                    ) : (
                        <p className="flex items-center gap-2 text-sm font-medium text-destructive">
                            <ShieldAlert className="size-5" />
                            {t('This certificate was revoked by the academy.')}
                        </p>
                    )}
                    <div className="flex flex-wrap items-center gap-2">
                        <Form
                            {...verify.form()}
                            className="flex items-center gap-2"
                        >
                            <Input
                                name="serial"
                                dir="ltr"
                                placeholder="XXXX-XXXX-XXXX"
                                aria-label={t('Certificate serial')}
                                className="w-44 font-mono"
                                required
                            />
                            <Button type="submit" variant="outline" size="sm">
                                {t('Verify')}
                            </Button>
                        </Form>
                        {c.valid && (
                            <Button size="sm" onClick={() => window.print()}>
                                <Printer className="size-4" />
                                {t('Print or save as PDF')}
                            </Button>
                        )}
                    </div>
                </div>

                <article
                    dir={c.dir}
                    lang={c.locale}
                    className={`relative mx-auto flex aspect-[1.414/1] max-w-4xl flex-col items-center justify-center gap-6 bg-white p-10 text-center text-slate-900 shadow-lg print:max-w-none print:shadow-none ${c.valid ? '' : 'opacity-60'}`}
                    style={{ border: `12px double ${accent}` }}
                >
                    {brand?.logoUrl ? (
                        <img
                            src={brand.logoUrl}
                            alt={name}
                            className="h-16 max-w-48 object-contain"
                        />
                    ) : (
                        <p
                            className="text-xl font-semibold"
                            style={{ color: accent }}
                        >
                            {name}
                        </p>
                    )}
                    <h1
                        className="text-4xl font-bold"
                        style={{ color: accent }}
                    >
                        {c.heading}
                    </h1>
                    <p className="text-3xl font-semibold">{c.student_name}</p>
                    <p className="max-w-2xl text-lg leading-relaxed whitespace-pre-line">
                        {c.body}
                    </p>
                    <div className="mt-6 flex w-full items-end justify-between gap-6 text-sm">
                        <div className="text-start">
                            <p className="text-slate-500">
                                {c.locale === 'ar'
                                    ? 'تاريخ الإصدار'
                                    : 'Issued on'}
                            </p>
                            <p className="font-medium">{c.issued_on}</p>
                        </div>
                        {(c.signature_name || c.signature_title) && (
                            <div className="border-t border-slate-400 px-6 pt-2">
                                <p className="font-medium">
                                    {c.signature_name}
                                </p>
                                <p className="text-slate-500">
                                    {c.signature_title}
                                </p>
                            </div>
                        )}
                        <div className="text-end">
                            <p className="text-slate-500">
                                {c.locale === 'ar'
                                    ? 'رقم الشهادة'
                                    : 'Certificate no.'}
                            </p>
                            <p dir="ltr" className="font-mono font-medium">
                                {c.serial}
                            </p>
                        </div>
                    </div>
                    {!c.valid && (
                        <p className="absolute inset-x-0 top-1/2 -rotate-12 text-6xl font-black text-red-600/40">
                            {c.locale === 'ar' ? 'ملغاة' : 'REVOKED'}
                        </p>
                    )}
                </article>
            </div>
        </>
    );
}
