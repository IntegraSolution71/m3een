import { Form, Head, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { destroy, index, store, update } from '@/routes/manage/categories';
import { index as courses } from '@/routes/manage/courses';

type Item = {
    id: string;
    name: string;
    slug: string;
    sort_order: number;
    courses_count: number;
};

type Props = { categories: Item[]; subjects: Item[] };

/** Catalogue categories and subjects. */
export default function Categories({ categories, subjects }: Props) {
    const { t } = useTrans();

    const list = (
        kind: 'categories' | 'subjects',
        title: string,
        hint: string,
        items: Item[],
    ) => (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                <CardDescription>{hint}</CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3">
                <ul className="grid gap-2">
                    {items.map((item) => (
                        <li key={item.id}>
                            <Form
                                {...update.form({ kind, id: item.id })}
                                options={{ preserveScroll: true }}
                                className="flex items-center gap-2"
                            >
                                <Input
                                    name="name"
                                    defaultValue={item.name}
                                    maxLength={120}
                                    aria-label={t('Name')}
                                    className="flex-1"
                                />
                                <Input
                                    name="sort_order"
                                    type="number"
                                    min={0}
                                    defaultValue={item.sort_order}
                                    aria-label={t('Order')}
                                    className="w-20"
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                >
                                    {t('Save')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Delete')}
                                    title={t(':count courses', {
                                        count: item.courses_count,
                                    })}
                                    onClick={() =>
                                        router.delete(
                                            destroy.url({ kind, id: item.id }),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </Form>
                        </li>
                    ))}
                </ul>
                <Form
                    {...store.form(kind)}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="flex items-start gap-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid flex-1 gap-1">
                                <Input
                                    name="name"
                                    required
                                    maxLength={120}
                                    placeholder={t('New name')}
                                    aria-label={t('New name')}
                                />
                                <InputError message={errors.name} />
                            </div>
                            <Button type="submit" disabled={processing}>
                                <Plus className="size-4" />
                                {t('Add')}
                            </Button>
                        </>
                    )}
                </Form>
            </CardContent>
        </Card>
    );

    return (
        <>
            <Head title={t('Categories and subjects')} />
            <div className="grid gap-4 p-4 lg:grid-cols-2">
                {list(
                    'categories',
                    t('Categories'),
                    t(
                        'Group your catalogue, for example: Languages, Programming.',
                    ),
                    categories,
                )}
                {list(
                    'subjects',
                    t('Subjects'),
                    t('School subjects, for example: Mathematics, Physics.'),
                    subjects,
                )}
            </div>
        </>
    );
}

Categories.layout = {
    breadcrumbs: [
        { title: 'Courses', href: courses() },
        { title: 'Categories and subjects', href: index() },
    ],
};
