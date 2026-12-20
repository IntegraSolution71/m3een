import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ClipboardCheck,
    ExternalLink,
    Pencil,
    Plus,
    Trash2,
    Upload,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { LessonIcon } from '@/components/courses/lesson-icon';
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
import type { OutlineSection } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import {
    cover,
    destroy,
    index as courses,
    status as setStatus,
    update,
} from '@/routes/manage/courses';
import { remove as removeCover } from '@/routes/manage/courses/cover';
import {
    destroy as removeInstructor,
    store as addInstructor,
} from '@/routes/manage/courses/instructors';
import { index as assessmentsIndex } from '@/routes/manage/assessments';
import { index as students } from '@/routes/manage/courses/students';
import { reorder } from '@/routes/manage/curriculum';
import {
    edit as editLesson,
    store as storeLesson,
} from '@/routes/manage/lessons';
import {
    destroy as destroySection,
    store as storeSection,
    update as updateSection,
} from '@/routes/manage/sections';

type Named = { id: string; name: string | Record<string, string> };

type Props = {
    course: {
        id: string;
        slug: string;
        title: string;
        subtitle: string | null;
        promo_video_url: string | null;
        description: string | null;
        category_id: string | null;
        subject_id: string | null;
        branch_id: string | null;
        level: string;
        grade: string | null;
        language: string;
        status: 'draft' | 'published' | 'archived';
        visibility: string;
        price_minor: number;
        compare_price_minor: number | null;
        outcomes: string[];
        requirements: string[];
        audience: string[];
        currency: string;
        sequential: boolean;
        access_days: number | null;
        certificate_enabled: boolean;
        certificate_template_id: string | null;
        cover_url: string | null;
        public_url: string;
    };
    canPublish: boolean;
    outline: OutlineSection[];
    categories: Named[];
    subjects: Named[];
    branches: Named[];
    instructors: { id: string; role: string; name: string; email: string }[];
    prerequisites: string[];
    otherCourses: { id: string; title: string }[];
    levels: string[];
    grades: string[];
    visibilities: string[];
    limits: { coverKb: number };
    certificateTemplates: { id: string; name: string; is_default: boolean }[];
};

const currencies = [
    'EGP',
    'SAR',
    'AED',
    'KWD',
    'QAR',
    'BHD',
    'OMR',
    'JOD',
    'USD',
    'EUR',
];

/**
 * A list typed one item per line; sent as name[] so the server gets an
 * array. Blank lines are dropped on the server.
 */
function LinesField({
    name,
    label,
    initial,
    error,
}: {
    name: string;
    label: string;
    initial: string[];
    error?: string;
}) {
    const { t } = useTrans();
    const [text, setText] = useState(initial.join('\n'));
    const lines = text.split('\n').slice(0, 12);

    return (
        <Field
            id={name}
            label={label}
            error={error}
            hint={t('One item per line, up to 12.')}
        >
            <textarea
                id={name}
                value={text}
                onChange={(ev) => setText(ev.target.value)}
                rows={4}
                className={textareaClass}
            />
            {lines.map((line, i) => (
                <input key={i} type="hidden" name={`${name}[]`} value={line} />
            ))}
            {lines.length === 0 && (
                <input type="hidden" name={`${name}[]`} value="" />
            )}
        </Field>
    );
}

/** Editing a course: details, price, publishing, curriculum, teachers. */
export default function EditCourse(props: Props) {
    const { course, canPublish, outline } = props;
    const { t, locale } = useTrans();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [order, setOrder] = useState(outline);
    const orderChanged =
        JSON.stringify(order.map((s) => [s.id, s.lessons.map((l) => l.id)])) !==
        JSON.stringify(outline.map((s) => [s.id, s.lessons.map((l) => l.id)]));

    const name = (n: Named['name']) =>
        typeof n === 'string' ? n : (n[locale] ?? Object.values(n)[0] ?? '');

    const moveSection = (index: number, delta: number) => {
        const next = [...order];
        const [item] = next.splice(index, 1);
        next.splice(index + delta, 0, item);
        setOrder(next);
    };

    const moveLesson = (s: number, l: number, delta: number) => {
        const next = order.map((section) => ({
            ...section,
            lessons: [...section.lessons],
        }));
        const lessons = next[s].lessons;
        const target = l + delta;

        if (target >= 0 && target < lessons.length) {
            const [item] = lessons.splice(l, 1);
            lessons.splice(target, 0, item);
        } else {
            // Past the edge of a section: move into the neighbour section.
            const other = next[s + delta];

            if (!other) {
                return;
            }

            const [item] = lessons.splice(l, 1);

            if (delta < 0) {
                other.lessons.push(item);
            } else {
                other.lessons.unshift(item);
            }
        }

        setOrder(next);
    };

    return (
        <>
            <Head title={course.title} />
            <div className="grid gap-4 p-4 xl:grid-cols-[1fr_22rem]">
                <div className="grid content-start gap-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-2xl font-bold">{course.title}</h1>
                        <Badge
                            variant={
                                course.status === 'published'
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            {t(`course_status.${course.status}`)}
                        </Badge>
                        <div className="ms-auto flex flex-wrap gap-2">
                            <Button asChild variant="outline" size="sm">
                                <a
                                    href={course.public_url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <ExternalLink className="size-4" />
                                    {t('View course page')}
                                </a>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <Link href={students(course.id)}>
                                    <Users className="size-4" />
                                    {t('Students')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <Link href={assessmentsIndex(course.id)}>
                                    <ClipboardCheck className="size-4" />
                                    {t('Exams')}
                                </Link>
                            </Button>
                        </div>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Curriculum')}</CardTitle>
                            <CardDescription>
                                {t(
                                    'Sections and lessons, in the order students see them.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            <InputError message={errors.section} />
                            {order.map((section, s) => (
                                <section
                                    key={section.id}
                                    className="grid gap-2 rounded-lg border p-3"
                                >
                                    <div className="flex items-center gap-2">
                                        <Form
                                            {...updateSection.form({
                                                course: course.id,
                                                section: section.id,
                                            })}
                                            options={{ preserveScroll: true }}
                                            className="flex flex-1 items-center gap-2"
                                        >
                                            <Input
                                                name="title"
                                                defaultValue={section.title}
                                                maxLength={200}
                                                aria-label={t('Section title')}
                                                className="font-medium"
                                            />
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="ghost"
                                            >
                                                {t('Save')}
                                            </Button>
                                        </Form>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            disabled={s === 0}
                                            aria-label={t('Move up')}
                                            onClick={() => moveSection(s, -1)}
                                        >
                                            <ArrowUp className="size-4" />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            disabled={s === order.length - 1}
                                            aria-label={t('Move down')}
                                            onClick={() => moveSection(s, 1)}
                                        >
                                            <ArrowDown className="size-4" />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('Delete section')}
                                            onClick={() =>
                                                router.delete(
                                                    destroySection.url({
                                                        course: course.id,
                                                        section: section.id,
                                                    }),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                    <ul className="grid gap-1">
                                        {section.lessons.map((lesson, l) => (
                                            <li
                                                key={lesson.id}
                                                className="flex items-center gap-2 rounded-md px-2 py-1 hover:bg-muted"
                                            >
                                                <LessonIcon lesson={lesson} />
                                                <Link
                                                    href={editLesson({
                                                        course: course.id,
                                                        lesson: lesson.id,
                                                    })}
                                                    className="flex-1 truncate text-sm hover:underline"
                                                >
                                                    {lesson.title}
                                                </Link>
                                                {lesson.status === 'draft' && (
                                                    <Badge variant="outline">
                                                        {t('Draft')}
                                                    </Badge>
                                                )}
                                                {lesson.is_preview && (
                                                    <Badge variant="secondary">
                                                        {t('Free preview')}
                                                    </Badge>
                                                )}
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t('Move up')}
                                                    disabled={
                                                        s === 0 && l === 0
                                                    }
                                                    onClick={() =>
                                                        moveLesson(s, l, -1)
                                                    }
                                                >
                                                    <ArrowUp className="size-4" />
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t('Move down')}
                                                    disabled={
                                                        s ===
                                                            order.length - 1 &&
                                                        l ===
                                                            section.lessons
                                                                .length -
                                                                1
                                                    }
                                                    onClick={() =>
                                                        moveLesson(s, l, 1)
                                                    }
                                                >
                                                    <ArrowDown className="size-4" />
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="icon"
                                                    variant="ghost"
                                                >
                                                    <Link
                                                        href={editLesson({
                                                            course: course.id,
                                                            lesson: lesson.id,
                                                        })}
                                                        aria-label={t('Edit')}
                                                    >
                                                        <Pencil className="size-4" />
                                                    </Link>
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                    <Form
                                        {...storeLesson.form({
                                            course: course.id,
                                            section: section.id,
                                        })}
                                        className="flex flex-wrap items-center gap-2"
                                    >
                                        <Input
                                            name="title"
                                            required
                                            maxLength={200}
                                            placeholder={t('New lesson title')}
                                            aria-label={t('New lesson title')}
                                            className="min-w-48 flex-1"
                                        />
                                        <select
                                            name="type"
                                            className={`${selectClass} w-36`}
                                            aria-label={t('Lesson type')}
                                            defaultValue="video"
                                        >
                                            <option value="video">
                                                {t('lesson_type.video')}
                                            </option>
                                            <option value="text">
                                                {t('lesson_type.text')}
                                            </option>
                                            <option value="file">
                                                {t('lesson_type.file')}
                                            </option>
                                            <option value="embed">
                                                {t('lesson_type.embed')}
                                            </option>
                                        </select>
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Plus className="size-4" />
                                            {t('Add lesson')}
                                        </Button>
                                    </Form>
                                </section>
                            ))}
                            {orderChanged && (
                                <div className="flex gap-2">
                                    <Button
                                        onClick={() =>
                                            router.put(
                                                reorder.url(course.id),
                                                {
                                                    sections: order.map(
                                                        (section) => ({
                                                            id: section.id,
                                                            lessons:
                                                                section.lessons.map(
                                                                    (l) => l.id,
                                                                ),
                                                        }),
                                                    ),
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Save order')}
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        onClick={() => setOrder(outline)}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                </div>
                            )}
                            <Form
                                {...storeSection.form(course.id)}
                                options={{ preserveScroll: true }}
                                resetOnSuccess
                                className="flex items-center gap-2"
                            >
                                <Input
                                    name="title"
                                    required
                                    maxLength={200}
                                    placeholder={t('New section title')}
                                    aria-label={t('New section title')}
                                />
                                <Button type="submit" variant="outline">
                                    <Plus className="size-4" />
                                    {t('Add section')}
                                </Button>
                            </Form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Course details')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...update.form(course.id)}
                                options={{ preserveScroll: true }}
                                className="grid gap-4"
                            >
                                {({ errors: e, processing }) => (
                                    <>
                                        <Field
                                            id="title"
                                            label={t('Title')}
                                            error={e.title}
                                        >
                                            <Input
                                                id="title"
                                                name="title"
                                                defaultValue={course.title}
                                                required
                                                maxLength={200}
                                            />
                                        </Field>
                                        <Field
                                            id="subtitle"
                                            label={t('Short description')}
                                            error={e.subtitle}
                                        >
                                            <Input
                                                id="subtitle"
                                                name="subtitle"
                                                defaultValue={
                                                    course.subtitle ?? ''
                                                }
                                                maxLength={300}
                                            />
                                        </Field>
                                        <Field
                                            id="promo_video_url"
                                            label={t('Promo video (optional)')}
                                            hint={t(
                                                'A YouTube or Vimeo address. It plays on the course page in place of the cover.',
                                            )}
                                            error={e.promo_video_url}
                                        >
                                            <Input
                                                id="promo_video_url"
                                                name="promo_video_url"
                                                dir="ltr"
                                                type="url"
                                                maxLength={300}
                                                placeholder="https://www.youtube.com/watch?v=…"
                                                defaultValue={
                                                    course.promo_video_url ?? ''
                                                }
                                            />
                                        </Field>
                                        <Field
                                            id="description"
                                            label={t('About this course')}
                                            error={e.description}
                                        >
                                            <textarea
                                                id="description"
                                                name="description"
                                                defaultValue={
                                                    course.description ?? ''
                                                }
                                                className={`${textareaClass} min-h-40`}
                                                maxLength={20000}
                                            />
                                        </Field>
                                        <Field
                                            id="slug"
                                            label={t('Course address')}
                                            error={e.slug}
                                            hint={t(
                                                'Appears in the link: /courses/:slug',
                                                { slug: course.slug },
                                            )}
                                        >
                                            <Input
                                                id="slug"
                                                name="slug"
                                                defaultValue={course.slug}
                                                required
                                                maxLength={120}
                                            />
                                        </Field>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <Field
                                                id="category_id"
                                                label={t('Category')}
                                                error={e.category_id}
                                            >
                                                <select
                                                    id="category_id"
                                                    name="category_id"
                                                    defaultValue={
                                                        course.category_id ?? ''
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="">
                                                        {t('None')}
                                                    </option>
                                                    {props.categories.map(
                                                        (c) => (
                                                            <option
                                                                key={c.id}
                                                                value={c.id}
                                                            >
                                                                {name(c.name)}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </Field>
                                            <Field
                                                id="subject_id"
                                                label={t('Subject')}
                                                error={e.subject_id}
                                            >
                                                <select
                                                    id="subject_id"
                                                    name="subject_id"
                                                    defaultValue={
                                                        course.subject_id ?? ''
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="">
                                                        {t('None')}
                                                    </option>
                                                    {props.subjects.map((c) => (
                                                        <option
                                                            key={c.id}
                                                            value={c.id}
                                                        >
                                                            {name(c.name)}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Field
                                                id="level"
                                                label={t('Level')}
                                                error={e.level}
                                            >
                                                <select
                                                    id="level"
                                                    name="level"
                                                    defaultValue={course.level}
                                                    className={selectClass}
                                                >
                                                    {props.levels.map((l) => (
                                                        <option
                                                            key={l}
                                                            value={l}
                                                        >
                                                            {t(`level.${l}`)}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            {props.grades.length > 0 && (
                                                <Field
                                                    id="grade"
                                                    label={t('Grade')}
                                                    error={e.grade}
                                                >
                                                    <select
                                                        id="grade"
                                                        name="grade"
                                                        defaultValue={
                                                            course.grade ?? ''
                                                        }
                                                        className={selectClass}
                                                    >
                                                        <option value="">
                                                            {t('All grades')}
                                                        </option>
                                                        {props.grades.map(
                                                            (g) => (
                                                                <option
                                                                    key={g}
                                                                    value={g}
                                                                >
                                                                    {g}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </Field>
                                            )}
                                            <Field
                                                id="language"
                                                label={t('Teaching language')}
                                                error={e.language}
                                            >
                                                <select
                                                    id="language"
                                                    name="language"
                                                    defaultValue={
                                                        course.language
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="ar">
                                                        العربية
                                                    </option>
                                                    <option value="en">
                                                        English
                                                    </option>
                                                </select>
                                            </Field>
                                            {props.branches.length > 0 && (
                                                <Field
                                                    id="branch_id"
                                                    label={t('Branch')}
                                                    error={e.branch_id}
                                                >
                                                    <select
                                                        id="branch_id"
                                                        name="branch_id"
                                                        defaultValue={
                                                            course.branch_id ??
                                                            ''
                                                        }
                                                        className={selectClass}
                                                    >
                                                        <option value="">
                                                            {t('All branches')}
                                                        </option>
                                                        {props.branches.map(
                                                            (b) => (
                                                                <option
                                                                    key={b.id}
                                                                    value={b.id}
                                                                >
                                                                    {name(
                                                                        b.name,
                                                                    )}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </Field>
                                            )}
                                            <Field
                                                id="access_days"
                                                label={t(
                                                    'Access period in days',
                                                )}
                                                error={e.access_days}
                                                hint={t(
                                                    'Leave empty for lifetime access.',
                                                )}
                                            >
                                                <Input
                                                    id="access_days"
                                                    name="access_days"
                                                    type="number"
                                                    min={1}
                                                    max={3650}
                                                    defaultValue={
                                                        course.access_days ?? ''
                                                    }
                                                />
                                            </Field>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                id="sequential"
                                                name="sequential"
                                                value="1"
                                                defaultChecked={
                                                    course.sequential
                                                }
                                                className="size-4 accent-[var(--brand-primary)]"
                                            />
                                            <Label htmlFor="sequential">
                                                {t(
                                                    'Students must finish lessons in order',
                                                )}
                                            </Label>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                id="certificate_enabled"
                                                name="certificate_enabled"
                                                value="1"
                                                defaultChecked={
                                                    course.certificate_enabled
                                                }
                                                className="size-4 accent-[var(--brand-primary)]"
                                            />
                                            <Label htmlFor="certificate_enabled">
                                                {t(
                                                    'Issue a certificate when a student completes the course',
                                                )}
                                            </Label>
                                        </div>
                                        <Field
                                            id="certificate_template_id"
                                            label={t('Certificate template')}
                                            error={e.certificate_template_id}
                                        >
                                            <select
                                                id="certificate_template_id"
                                                name="certificate_template_id"
                                                defaultValue={
                                                    course.certificate_template_id ??
                                                    ''
                                                }
                                                className={selectClass}
                                            >
                                                <option value="">
                                                    {t('Academy default')}
                                                </option>
                                                {props.certificateTemplates.map(
                                                    (tpl) => (
                                                        <option
                                                            key={tpl.id}
                                                            value={tpl.id}
                                                        >
                                                            {tpl.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </Field>
                                        <LinesField
                                            name="outcomes"
                                            label={t(
                                                'What students will learn',
                                            )}
                                            initial={course.outcomes}
                                            error={
                                                e.outcomes ?? e['outcomes.0']
                                            }
                                        />
                                        <LinesField
                                            name="requirements"
                                            label={t('Requirements')}
                                            initial={course.requirements}
                                            error={
                                                e.requirements ??
                                                e['requirements.0']
                                            }
                                        />
                                        <LinesField
                                            name="audience"
                                            label={t('Who this course is for')}
                                            initial={course.audience}
                                            error={
                                                e.audience ?? e['audience.0']
                                            }
                                        />
                                        <Field
                                            id="prerequisites"
                                            label={t(
                                                'Required courses before this one',
                                            )}
                                            error={
                                                e.prerequisites ??
                                                e['prerequisites.0']
                                            }
                                        >
                                            <select
                                                id="prerequisites"
                                                name="prerequisites[]"
                                                multiple
                                                defaultValue={
                                                    props.prerequisites
                                                }
                                                className={`${selectClass} h-28 py-1`}
                                            >
                                                {props.otherCourses.map((c) => (
                                                    <option
                                                        key={c.id}
                                                        value={c.id}
                                                    >
                                                        {c.title}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        {canPublish && (
                                            <fieldset className="grid gap-4 rounded-lg border p-3 sm:grid-cols-2 lg:grid-cols-4">
                                                <legend className="px-1 text-sm font-medium">
                                                    {t('Price and visibility')}
                                                </legend>
                                                <Field
                                                    id="price"
                                                    label={t('Price')}
                                                    error={e.price}
                                                    hint={t('0 means free.')}
                                                >
                                                    <Input
                                                        id="price"
                                                        name="price"
                                                        type="number"
                                                        min={0}
                                                        step="0.01"
                                                        defaultValue={
                                                            course.price_minor /
                                                            100
                                                        }
                                                        dir="ltr"
                                                    />
                                                </Field>
                                                <Field
                                                    id="compare_price"
                                                    label={t(
                                                        'Price before discount',
                                                    )}
                                                    error={e.compare_price}
                                                    hint={t(
                                                        'Optional. Shown struck through.',
                                                    )}
                                                >
                                                    <Input
                                                        id="compare_price"
                                                        name="compare_price"
                                                        type="number"
                                                        min={0}
                                                        step="0.01"
                                                        defaultValue={
                                                            course.compare_price_minor
                                                                ? course.compare_price_minor /
                                                                  100
                                                                : ''
                                                        }
                                                        dir="ltr"
                                                    />
                                                </Field>
                                                <Field
                                                    id="currency"
                                                    label={t('Currency')}
                                                    error={e.currency}
                                                >
                                                    <select
                                                        id="currency"
                                                        name="currency"
                                                        defaultValue={
                                                            course.currency
                                                        }
                                                        className={selectClass}
                                                        dir="ltr"
                                                    >
                                                        {currencies.map((c) => (
                                                            <option
                                                                key={c}
                                                                value={c}
                                                            >
                                                                {c}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </Field>
                                                <Field
                                                    id="visibility"
                                                    label={t('Who can see it')}
                                                    error={e.visibility}
                                                >
                                                    <select
                                                        id="visibility"
                                                        name="visibility"
                                                        defaultValue={
                                                            course.visibility
                                                        }
                                                        className={selectClass}
                                                    >
                                                        {props.visibilities.map(
                                                            (v) => (
                                                                <option
                                                                    key={v}
                                                                    value={v}
                                                                >
                                                                    {t(
                                                                        `visibility.${v}`,
                                                                    )}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </Field>
                                            </fieldset>
                                        )}
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="w-fit"
                                        >
                                            {t('Save')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid content-start gap-4">
                    {canPublish && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Publishing')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                <InputError
                                    message={errors.status ?? errors.course}
                                />
                                {course.status !== 'published' && (
                                    <Button
                                        onClick={() =>
                                            router.put(
                                                setStatus.url(course.id),
                                                { status: 'published' },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Publish course')}
                                    </Button>
                                )}
                                {course.status === 'published' && (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            router.put(
                                                setStatus.url(course.id),
                                                { status: 'draft' },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Unpublish')}
                                    </Button>
                                )}
                                {course.status !== 'archived' && (
                                    <Button
                                        variant="ghost"
                                        onClick={() =>
                                            router.put(
                                                setStatus.url(course.id),
                                                { status: 'archived' },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Archive')}
                                    </Button>
                                )}
                                <Button
                                    variant="ghost"
                                    className="text-destructive"
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                t(
                                                    'Delete this course? This cannot be undone.',
                                                ),
                                            )
                                        ) {
                                            router.delete(
                                                destroy.url(course.id),
                                            );
                                        }
                                    }}
                                >
                                    <Trash2 className="size-4" />
                                    {t('Delete course')}
                                </Button>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Cover image')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            {course.cover_url && (
                                <img
                                    src={course.cover_url}
                                    alt=""
                                    className="aspect-video w-full rounded-md object-cover"
                                />
                            )}
                            <Form
                                {...cover.form(course.id)}
                                options={{ preserveScroll: true }}
                                className="grid gap-2"
                            >
                                {({ errors: e, processing }) => (
                                    <>
                                        <Input
                                            type="file"
                                            name="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            required
                                            aria-label={t('Cover image')}
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'PNG, JPG or WebP, up to :size KB.',
                                                { size: props.limits.coverKb },
                                            )}
                                        </p>
                                        <InputError message={e.file} />
                                        <div className="flex gap-2">
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                <Upload className="size-4" />
                                                {t('Upload')}
                                            </Button>
                                            {course.cover_url && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        router.delete(
                                                            removeCover.url(
                                                                course.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {t('Remove')}
                                                </Button>
                                            )}
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Teachers')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <ul className="grid gap-2">
                                {props.instructors.map((i) => (
                                    <li
                                        key={i.id}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <div className="flex-1">
                                            <div className="font-medium">
                                                {i.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {t(`instructor_role.${i.role}`)}
                                            </div>
                                        </div>
                                        {canPublish && (
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={t('Remove')}
                                                onClick={() =>
                                                    router.delete(
                                                        removeInstructor.url({
                                                            course: course.id,
                                                            instructor: i.id,
                                                        }),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            {canPublish && (
                                <Form
                                    {...addInstructor.form(course.id)}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="grid gap-2"
                                >
                                    {({ errors: e }) => (
                                        <>
                                            <Input
                                                name="email"
                                                type="email"
                                                dir="ltr"
                                                required
                                                placeholder={t('Teacher email')}
                                                aria-label={t('Teacher email')}
                                            />
                                            <select
                                                name="role"
                                                defaultValue="lead"
                                                className={selectClass}
                                                aria-label={t('Role')}
                                            >
                                                <option value="lead">
                                                    {t('instructor_role.lead')}
                                                </option>
                                                <option value="assistant">
                                                    {t(
                                                        'instructor_role.assistant',
                                                    )}
                                                </option>
                                            </select>
                                            <InputError message={e.email} />
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Plus className="size-4" />
                                                {t('Add teacher')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

EditCourse.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
