import { Form, Head } from '@inertiajs/react';
import { Field } from '@/components/academy/field';
import { Flash, Section } from '@/components/admin/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { edit, update } from '@/routes/admin/settings';

type Settings = {
    signups_open: boolean;
    signup_types: string[];
    support_email: string;
    banner: { ar?: string; en?: string } | null;
    support_access_max_hours: number;
    public_pricing: boolean;
};

/** Platform configuration (platform.configure). */
export default function PlatformSettingsPage({
    settings,
}: {
    settings: Settings;
}) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Platform settings')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <Flash messages={{ 'settings-saved': 'Settings saved.' }} />
                <h1 className="text-xl font-semibold">
                    {t('Platform settings')}
                </h1>
                <Form
                    {...update.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <Section title={t('New academies')}>
                                <div className="grid gap-3">
                                    <input
                                        type="hidden"
                                        name="signups_open"
                                        value="0"
                                    />
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            name="signups_open"
                                            value="1"
                                            defaultChecked={
                                                settings.signups_open
                                            }
                                        />
                                        {t(
                                            'People can create academies on app.m3een.io',
                                        )}
                                    </label>
                                    <input
                                        type="hidden"
                                        name="public_pricing"
                                        value="0"
                                    />
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            name="public_pricing"
                                            value="1"
                                            defaultChecked={
                                                settings.public_pricing
                                            }
                                        />
                                        {t(
                                            'Show plan prices on the M3een website',
                                        )}
                                    </label>
                                    {['individual', 'institution'].map(
                                        (type) => (
                                            <label
                                                key={type}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name="signup_types[]"
                                                    value={type}
                                                    defaultChecked={settings.signup_types.includes(
                                                        type,
                                                    )}
                                                />
                                                {t(
                                                    type === 'individual'
                                                        ? 'Individual teachers can sign up'
                                                        : 'Institutions can sign up',
                                                )}
                                            </label>
                                        ),
                                    )}
                                    {errors.signup_types && (
                                        <p className="text-sm text-red-600">
                                            {errors.signup_types}
                                        </p>
                                    )}
                                </div>
                            </Section>
                            <Section title={t('Support')}>
                                <div className="grid gap-3">
                                    <Field
                                        id="support_email"
                                        label={t(
                                            'Support e-mail shown to academies',
                                        )}
                                        error={errors.support_email}
                                    >
                                        <Input
                                            id="support_email"
                                            name="support_email"
                                            type="email"
                                            dir="ltr"
                                            defaultValue={
                                                settings.support_email
                                            }
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="support_access_max_hours"
                                        label={t(
                                            'Longest support access an academy can give (hours)',
                                        )}
                                        error={errors.support_access_max_hours}
                                    >
                                        <Input
                                            id="support_access_max_hours"
                                            name="support_access_max_hours"
                                            type="number"
                                            min={1}
                                            max={168}
                                            defaultValue={
                                                settings.support_access_max_hours
                                            }
                                            className="w-28"
                                        />
                                    </Field>
                                </div>
                            </Section>
                            <Section
                                title={t('Notice on every page')}
                                description={t('Leave empty for no notice.')}
                            >
                                <div className="grid gap-3">
                                    <Field
                                        id="banner_ar"
                                        label={t('Arabic')}
                                        error={errors['banner.ar']}
                                    >
                                        <Input
                                            id="banner_ar"
                                            name="banner[ar]"
                                            dir="rtl"
                                            defaultValue={
                                                settings.banner?.ar ?? ''
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="banner_en"
                                        label={t('English')}
                                        error={errors['banner.en']}
                                    >
                                        <Input
                                            id="banner_en"
                                            name="banner[en]"
                                            dir="ltr"
                                            defaultValue={
                                                settings.banner?.en ?? ''
                                            }
                                        />
                                    </Field>
                                </div>
                            </Section>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="justify-self-start"
                            >
                                {t('Save')}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

PlatformSettingsPage.layout = {
    breadcrumbs: [{ title: 'Platform settings', href: edit() }],
};
