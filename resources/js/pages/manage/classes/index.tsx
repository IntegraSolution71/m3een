import { Form, Head, Link } from '@inertiajs/react';
import { Plus, School } from 'lucide-react';
import { useState } from 'react';
import { ClassFields } from '@/components/people/class-form';
import type { ClassOptions } from '@/components/people/class-form';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index, show, store } from '@/routes/manage/classes';

type Props = ClassOptions & {
    classes: {
        id: string;
        name: string;
        course: string | null;
        teacher: string | null;
        branch: string | Record<string, string> | null;
        location: string | null;
        members_count: number;
        next_session: string | null;
    }[];
    canCreate: boolean;
};

/** Classes the person runs or oversees. */
export default function Classes(props: Props) {
    const { t, locale } = useTrans();
    const [adding, setAdding] = useState(false);

    return (
        <>
            <Head title={t('Classes')} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{t('Classes')}</h1>
                    {props.canCreate && (
                        <Button
                            onClick={() => setAdding((a) => !a)}
                            variant={adding ? 'outline' : 'default'}
                        >
                            <Plus className="size-4" />
                            {t('New class')}
                        </Button>
                    )}
                </div>
                {adding && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('New class')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...store.form()}
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <ClassFields
                                            options={props}
                                            errors={errors}
                                        />
                                        <div className="sm:col-span-2">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Create class')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}

                {props.classes.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <School className="size-10" />
                        <p>
                            {t(
                                'No classes yet. A class groups students who meet with a teacher, in a room or online.',
                            )}
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {props.classes.map((c) => (
                            <Link
                                key={c.id}
                                href={show(c.id)}
                                className="grid gap-1 rounded-xl border bg-card p-4 hover:border-[var(--brand-primary)]"
                            >
                                <span className="font-semibold">{c.name}</span>
                                {c.course && (
                                    <span className="text-sm text-muted-foreground">
                                        {c.course}
                                    </span>
                                )}
                                <span className="text-sm">
                                    {t(':count students', {
                                        count: c.members_count,
                                    })}
                                    {c.teacher && ` · ${c.teacher}`}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {c.next_session
                                        ? t('Next session: :date', {
                                              date: formatDate(
                                                  c.next_session,
                                                  locale,
                                              ),
                                          })
                                        : t('No upcoming sessions')}
                                </span>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

Classes.layout = {
    breadcrumbs: [{ title: 'Classes', href: index() }],
};
