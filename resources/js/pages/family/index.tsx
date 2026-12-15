import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Copy, KeyRound, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass } from '@/components/academy/field';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { show as childPage } from '@/routes/children';
import { code as makeCode, link } from '@/routes/family';
import { destroy as removeParent } from '@/routes/family/parents';

type Props = {
    parents: { id: string; name: string | null; relationship: string | null }[];
    children: { id: string; name: string }[];
    newCode: string | null;
    codeExpiresAt: string | null;
    validDays: number;
};

const relationships: Record<string, string> = {
    mother: 'Mother',
    father: 'Father',
    guardian: 'Guardian',
    other: 'Other',
};

/**
 * Family: a student gives a parent a one-time code; a parent enters it to
 * follow the child's progress and pay for their courses.
 */
export default function Family({
    parents,
    children,
    newCode,
    codeExpiresAt,
    validDays,
}: Props) {
    const { t, locale } = useTrans();
    const { flash } = usePage().props;
    const [copied, setCopied] = useState(false);

    return (
        <>
            <Head title={t('Family')} />
            <div className="grid max-w-3xl gap-4 p-4">
                <h1 className="text-xl font-semibold">{t('Family')}</h1>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <KeyRound className="size-5" />
                            {t('Link a parent to your account')}
                        </CardTitle>
                        <CardDescription>
                            {t(
                                'Make a code and give it to your parent. With it they can follow your progress and pay for your courses. The code works once, for :days days.',
                                { days: String(validDays) },
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 text-sm">
                        {newCode ? (
                            <div
                                className="flex flex-wrap items-center gap-3 rounded-md bg-muted p-3"
                                role="status"
                            >
                                <span
                                    dir="ltr"
                                    className="font-mono text-2xl tracking-widest"
                                    data-test="parent-code"
                                >
                                    {newCode}
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => {
                                        void navigator.clipboard?.writeText(
                                            newCode,
                                        );
                                        setCopied(true);
                                    }}
                                >
                                    <Copy className="size-4" />
                                    {copied ? t('Copied') : t('Copy')}
                                </Button>
                                <span className="text-xs text-muted-foreground">
                                    {t(
                                        'Write it down now: it is shown only once.',
                                    )}
                                </span>
                            </div>
                        ) : (
                            codeExpiresAt && (
                                <p className="text-muted-foreground">
                                    {t(
                                        'You have a code that works until :date. Making a new one stops the old one.',
                                        {
                                            date: formatDate(
                                                codeExpiresAt,
                                                locale,
                                            ),
                                        },
                                    )}
                                </p>
                            )
                        )}
                        <Button
                            className="justify-self-start"
                            variant={newCode ? 'outline' : 'default'}
                            onClick={() =>
                                router.post(
                                    makeCode.url(),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {t('Make a new code')}
                        </Button>

                        {flash.status === 'parent-removed' && (
                            <p
                                role="status"
                                className="text-green-700 dark:text-green-300"
                            >
                                {t('Parent removed.')}
                            </p>
                        )}
                        {parents.length > 0 && (
                            <div className="grid gap-2 border-t pt-4">
                                <span className="font-medium">
                                    {t('Linked parents')}
                                </span>
                                {parents.map((p) => (
                                    <div
                                        key={p.id}
                                        className="flex flex-wrap items-center justify-between gap-2"
                                        data-test="linked-parent"
                                    >
                                        <span>
                                            {p.name}
                                            {p.relationship &&
                                                ` · ${t(relationships[p.relationship] ?? p.relationship)}`}
                                        </span>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.delete(
                                                    removeParent.url(p.id),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            {t('Remove')}
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <UserPlus className="size-5" />
                            {t('I am a parent: link my child')}
                        </CardTitle>
                        <CardDescription>
                            {t(
                                'Ask your child to make a code on this page in their own account, then type it here.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 text-sm">
                        <Form
                            {...link.form()}
                            resetOnSuccess
                            className="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="code"
                                        label={t('Child’s code')}
                                        error={errors.code}
                                    >
                                        <Input
                                            id="code"
                                            name="code"
                                            dir="ltr"
                                            autoComplete="off"
                                            className="font-mono uppercase"
                                            maxLength={20}
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="relationship"
                                        label={t('You are their')}
                                        error={errors.relationship}
                                    >
                                        <select
                                            id="relationship"
                                            name="relationship"
                                            className={selectClass}
                                            defaultValue=""
                                        >
                                            <option value="">—</option>
                                            {Object.entries(relationships).map(
                                                ([key, label]) => (
                                                    <option
                                                        key={key}
                                                        value={key}
                                                    >
                                                        {t(label)}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </Field>
                                    <Button disabled={processing}>
                                        {t('Link child')}
                                    </Button>
                                </>
                            )}
                        </Form>
                        {children.length > 0 && (
                            <div className="grid gap-1 border-t pt-4">
                                <span className="font-medium">
                                    {t('My children')}
                                </span>
                                {children.map((c) => (
                                    <Link
                                        key={c.id}
                                        href={childPage(c.id)}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {c.name}
                                    </Link>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
