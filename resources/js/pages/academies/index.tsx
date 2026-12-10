import { Form, Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Building2, ExternalLink, GraduationCap } from 'lucide-react';
import InputError from '@/components/input-error';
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
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { open, slugAvailable, store } from '@/routes/academies';

type AcademyRow = {
    membership_id: string;
    membership_status: string;
    id: string;
    name: string;
    slug: string;
    type: 'individual' | 'institution';
    status: string;
    host: string;
};

type Props = {
    academies: AcademyRow[];
    rootDomain: string;
};

/** app.m3een.io: every academy the person belongs to, and creating a new one. */
export default function Academies({ academies, rootDomain }: Props) {
    const { t } = useTrans();
    const { flash } = usePage().props;
    const [slug, setSlug] = useState('');
    const [availability, setAvailability] = useState<
        'idle' | 'checking' | 'available' | 'taken' | 'invalid'
    >('idle');

    // Live "is this address free?" check while the person types.
    useEffect(() => {
        if (slug.length < 3) {
            setAvailability('idle');

            return;
        }

        setAvailability('checking');
        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(slugAvailable.url({ query: { slug } }), {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((r) => r.json())
                .then((r: { valid: boolean; available: boolean }) =>
                    setAvailability(
                        !r.valid
                            ? 'invalid'
                            : r.available
                              ? 'available'
                              : 'taken',
                    ),
                )
                .catch(() => undefined);
        }, 350);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [slug]);

    return (
        <>
            <Head title={t('My academies')} />
            <div className="flex flex-col gap-6 p-4">
                {flash.status === 'academy-created' && (
                    <p className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">
                        {t('Your academy is ready. Open it to continue.')}
                    </p>
                )}

                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {academies.length === 0 && (
                        <p className="text-muted-foreground">
                            {t(
                                "You are not in any academy yet. Create one below, or sign up on an academy's site to join it as a student.",
                            )}
                        </p>
                    )}
                    {academies.map((academy) => (
                        <Card key={academy.id} data-test="academy-card">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    {academy.type === 'institution' ? (
                                        <Building2 className="size-5" />
                                    ) : (
                                        <GraduationCap className="size-5" />
                                    )}
                                    {academy.name}
                                </CardTitle>
                                <CardDescription
                                    dir="ltr"
                                    className="text-start"
                                >
                                    {academy.host}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex items-center justify-between gap-2">
                                <Badge variant="secondary">
                                    {t(`status.${academy.status}`)}
                                </Badge>
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        router.post(open.url(academy.id))
                                    }
                                    disabled={
                                        academy.membership_status !== 'active'
                                    }
                                >
                                    <ExternalLink className="size-4" />
                                    {t('Open')}
                                </Button>
                            </CardContent>
                        </Card>
                    ))}
                </section>

                <Card className="max-w-xl">
                    <CardHeader>
                        <CardTitle>{t('Create an academy')}</CardTitle>
                        <CardDescription>
                            {t(
                                'Your academy gets its own address. You can connect your own domain later.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form {...store.form()} className="grid gap-4">
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">
                                            {t('Academy name')}
                                        </Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            maxLength={120}
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="slug">
                                            {t('Address')}
                                        </Label>
                                        <div
                                            dir="ltr"
                                            className="flex items-center gap-2"
                                        >
                                            <Input
                                                id="slug"
                                                name="slug"
                                                required
                                                pattern="[a-z0-9][a-z0-9-]*[a-z0-9]"
                                                minLength={3}
                                                maxLength={63}
                                                placeholder="my-academy"
                                                value={slug}
                                                onChange={(e) =>
                                                    setSlug(
                                                        e.target.value
                                                            .toLowerCase()
                                                            .trim(),
                                                    )
                                                }
                                            />
                                            <span className="text-sm text-muted-foreground">
                                                .{rootDomain}
                                            </span>
                                        </div>
                                        {availability !== 'idle' &&
                                            availability !== 'checking' && (
                                                <p
                                                    data-test="slug-availability"
                                                    className={
                                                        availability ===
                                                        'available'
                                                            ? 'text-sm text-green-700'
                                                            : 'text-sm text-red-600'
                                                    }
                                                >
                                                    {t(`slug.${availability}`)}
                                                </p>
                                            )}
                                        <InputError message={errors.slug} />
                                    </div>
                                    <fieldset className="grid gap-2">
                                        <legend className="mb-2 text-sm font-medium">
                                            {t('Academy type')}
                                        </legend>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="radio"
                                                name="type"
                                                value="individual"
                                                defaultChecked
                                            />
                                            {t('Individual teacher')}
                                        </label>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="radio"
                                                name="type"
                                                value="institution"
                                            />
                                            {t(
                                                'Institution (branches, departments, staff)',
                                            )}
                                        </label>
                                        <InputError message={errors.type} />
                                    </fieldset>
                                    <div className="grid gap-2">
                                        <Label htmlFor="default_locale">
                                            {t('Default language')}
                                        </Label>
                                        <select
                                            id="default_locale"
                                            name="default_locale"
                                            defaultValue="ar"
                                            className="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                                        >
                                            <option value="ar">العربية</option>
                                            <option value="en">English</option>
                                        </select>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test="create-academy"
                                    >
                                        {processing && <Spinner />}
                                        {t('Create academy')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Academies.layout = {
    breadcrumbs: [{ title: 'My academies', href: dashboard() }],
};
