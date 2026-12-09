import { Form, Head, router } from '@inertiajs/react';
import { Award, Plus, Star, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { StatusNote } from '@/components/people/status-note';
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
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/manage/certificates';
import { destroy, store, update } from '@/routes/manage/certificates/templates';

type Template = {
    id: string;
    name: string;
    heading: string;
    body: string;
    signature_name: string | null;
    signature_title: string | null;
    accent_color: string | null;
    locale: string;
    is_default: boolean;
};

type Props = {
    templates: Template[];
    builtIn: Record<string, { heading: string; body: string }>;
    issued: {
        serial: string;
        student_name: string;
        course_title: string;
        issued_at: string;
        valid: boolean;
        url: string;
    }[];
};

function TemplateForm({
    template,
    builtIn,
    onDone,
}: {
    template?: Template;
    builtIn: Props['builtIn'];
    onDone?: () => void;
}) {
    const { t } = useTrans();
    const [locale, setLocale] = useState(template?.locale ?? 'ar');
    const defaults = builtIn[locale] ?? builtIn.ar;
    const form = template ? update.form(template.id) : store.form();
    const key = template?.id ?? 'new';

    return (
        <Form
            {...form}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            resetOnSuccess={!template}
            className="grid gap-3 sm:grid-cols-2"
        >
            {({ errors, processing }) => (
                <>
                    <Field
                        id={`name-${key}`}
                        label={t('Template name')}
                        error={errors.name}
                    >
                        <Input
                            id={`name-${key}`}
                            name="name"
                            defaultValue={template?.name ?? ''}
                            required
                        />
                    </Field>
                    <Field
                        id={`locale-${key}`}
                        label={t('Language')}
                        error={errors.locale}
                    >
                        <select
                            id={`locale-${key}`}
                            name="locale"
                            value={locale}
                            onChange={(e) => setLocale(e.target.value)}
                            className={selectClass}
                        >
                            <option value="ar">العربية</option>
                            <option value="en">English</option>
                        </select>
                    </Field>
                    <div className="sm:col-span-2">
                        <Field
                            id={`heading-${key}`}
                            label={t('Heading')}
                            error={errors.heading}
                        >
                            <Input
                                id={`heading-${key}`}
                                name="heading"
                                key={`h-${locale}`}
                                defaultValue={
                                    template?.heading ?? defaults.heading
                                }
                                required
                            />
                        </Field>
                    </div>
                    <div className="sm:col-span-2">
                        <Field
                            id={`body-${key}`}
                            label={t('Text')}
                            hint={t(
                                'You can use :student, :course, :academy and :date.',
                            )}
                            error={errors.body}
                        >
                            <textarea
                                id={`body-${key}`}
                                name="body"
                                key={`b-${locale}`}
                                defaultValue={template?.body ?? defaults.body}
                                className={textareaClass}
                                required
                            />
                        </Field>
                    </div>
                    <Field
                        id={`signature_name-${key}`}
                        label={t('Signed by')}
                        error={errors.signature_name}
                    >
                        <Input
                            id={`signature_name-${key}`}
                            name="signature_name"
                            defaultValue={template?.signature_name ?? ''}
                        />
                    </Field>
                    <Field
                        id={`signature_title-${key}`}
                        label={t('Signer title')}
                        error={errors.signature_title}
                    >
                        <Input
                            id={`signature_title-${key}`}
                            name="signature_title"
                            defaultValue={template?.signature_title ?? ''}
                        />
                    </Field>
                    <Field
                        id={`accent_color-${key}`}
                        label={t('Accent color')}
                        hint={t('Leave empty to use the academy color.')}
                        error={errors.accent_color}
                    >
                        <Input
                            id={`accent_color-${key}`}
                            name="accent_color"
                            dir="ltr"
                            placeholder="#1F6FEB"
                            defaultValue={template?.accent_color ?? ''}
                        />
                    </Field>
                    <div className="flex items-center gap-2 self-end pb-2">
                        <input
                            type="checkbox"
                            id={`is_default-${key}`}
                            name="is_default"
                            value="1"
                            defaultChecked={template?.is_default ?? false}
                            className="size-4 accent-[var(--brand-primary)]"
                        />
                        <Label htmlFor={`is_default-${key}`}>
                            {t('Use for courses without their own template')}
                        </Label>
                    </div>
                    <div className="sm:col-span-2">
                        <Button type="submit" disabled={processing}>
                            {template ? (
                                t('Save')
                            ) : (
                                <>
                                    <Plus className="size-4" />
                                    {t('Add template')}
                                </>
                            )}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

/** Certificate templates and the certificates issued so far. */
export default function Certificates({ templates, builtIn, issued }: Props) {
    const { t, locale } = useTrans();
    const [editing, setEditing] = useState<string | null>(null);

    return (
        <>
            <Head title={t('Certificates')} />
            <div className="grid max-w-5xl gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Certificates')}</h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        "Turn certificates on in a course's settings. A certificate is issued when a student completes every lesson, and anyone can check it with its serial number.",
                    )}
                </p>
                <StatusNote
                    messages={{
                        'template-saved': 'Saved.',
                        'template-deleted': 'Template deleted.',
                    }}
                />

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Templates')}</CardTitle>
                        {templates.length === 0 && (
                            <CardDescription>
                                {t(
                                    "Without a template, certificates use M3een's standard wording.",
                                )}
                            </CardDescription>
                        )}
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {templates.map((tpl) => (
                            <div
                                key={tpl.id}
                                className="grid gap-3 rounded-lg border p-3"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="flex items-center gap-2 font-medium">
                                        {tpl.name}
                                        {tpl.is_default && (
                                            <Badge>
                                                <Star className="size-3" />
                                                {t('Default')}
                                            </Badge>
                                        )}
                                    </span>
                                    <span className="flex gap-1">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setEditing(
                                                    editing === tpl.id
                                                        ? null
                                                        : tpl.id,
                                                )
                                            }
                                        >
                                            {editing === tpl.id
                                                ? t('Close')
                                                : t('Edit')}
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('Delete')}
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        t(
                                                            'Delete this template? Issued certificates keep their wording from the default template.',
                                                        ),
                                                    )
                                                ) {
                                                    router.delete(
                                                        destroy.url(tpl.id),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </span>
                                </div>
                                {editing === tpl.id ? (
                                    <TemplateForm
                                        template={tpl}
                                        builtIn={builtIn}
                                        onDone={() => setEditing(null)}
                                    />
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        {tpl.heading}
                                    </p>
                                )}
                            </div>
                        ))}
                        <div className="rounded-lg border border-dashed p-3">
                            <h3 className="mb-3 font-medium">
                                {t('New template')}
                            </h3>
                            <TemplateForm builtIn={builtIn} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Award className="size-5" />
                            {t('Issued certificates')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {issued.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No certificates yet.')}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground">
                                        <tr>
                                            <th className="p-2 text-start font-medium">
                                                {t('Student')}
                                            </th>
                                            <th className="p-2 text-start font-medium">
                                                {t('Course')}
                                            </th>
                                            <th className="p-2 text-start font-medium">
                                                {t('Serial')}
                                            </th>
                                            <th className="p-2 text-start font-medium">
                                                {t('Issued')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {issued.map((c) => (
                                            <tr
                                                key={c.serial}
                                                className="border-t"
                                            >
                                                <td className="p-2">
                                                    {c.student_name}
                                                </td>
                                                <td className="p-2">
                                                    {c.course_title}
                                                </td>
                                                <td className="p-2">
                                                    <a
                                                        href={c.url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        dir="ltr"
                                                        className="font-mono hover:underline"
                                                    >
                                                        {c.serial}
                                                    </a>
                                                    {!c.valid && (
                                                        <Badge
                                                            variant="outline"
                                                            className="ms-2"
                                                        >
                                                            {t('Revoked')}
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="p-2">
                                                    {formatDate(
                                                        c.issued_at,
                                                        locale,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Certificates.layout = {
    breadcrumbs: [{ title: 'Certificates', href: index() }],
};
