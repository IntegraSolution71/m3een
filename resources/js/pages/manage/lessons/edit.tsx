import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import {
    Download,
    ExternalLink,
    Loader2,
    RefreshCw,
    Trash2,
    Upload,
} from 'lucide-react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { LessonAi, type LessonAiProps } from '@/components/courses/lesson-ai';
import { VideoUploader } from '@/components/courses/video-uploader';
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
import { formatBytes, formatDuration } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { edit as editCourse, index as courses } from '@/routes/manage/courses';
import { destroy, file as uploadFile, update } from '@/routes/manage/lessons';
import {
    destroy as removeResource,
    store as addResource,
} from '@/routes/manage/lessons/resources';
import { refresh } from '@/routes/manage/lessons/video';
import { EmbedFrame } from '@/components/learning/embed-frame';

type Props = {
    course: { id: string; title: string; slug: string };
    sections: { id: string; title: string }[];
    lesson: {
        id: string;
        section_id: string;
        title: string;
        type: 'video' | 'text' | 'file' | 'embed';
        body: string | null;
        embed_url: string | null;
        embed_src: string | null;
        is_preview: boolean;
        drip_after_days: number | null;
        duration_seconds: number | null;
        status: 'draft' | 'published';
        video: {
            id: string;
            title: string;
            status: 'uploading' | 'processing' | 'ready' | 'failed';
            duration_seconds: number | null;
            playback_url: string | null;
        } | null;
        file: { name: string; size_bytes: number; url: string } | null;
        resources: {
            id: string;
            title: string;
            size_bytes: number;
            url: string;
        }[];
    };
    ai: LessonAiProps;
    learnUrl: string;
    limits: { fileKb: number; fileTypes: string[] };
};

/** Editing one lesson: content, settings and resources. */
export default function EditLesson({
    course,
    sections,
    lesson,
    ai,
    learnUrl,
    limits,
}: Props) {
    const { t } = useTrans();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const accept = limits.fileTypes.map((x) => `.${x}`).join(',');

    return (
        <>
            <Head title={lesson.title} />
            <div className="grid gap-4 p-4 xl:grid-cols-[1fr_22rem]">
                <div className="grid content-start gap-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href={editCourse(course.id)}
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            {course.title}
                        </Link>
                        <span className="text-muted-foreground">/</span>
                        <h1 className="text-xl font-semibold">
                            {lesson.title}
                        </h1>
                        <Badge variant="outline">
                            {t(`lesson_type.${lesson.type}`)}
                        </Badge>
                        <Button
                            asChild
                            size="sm"
                            variant="outline"
                            className="ms-auto"
                        >
                            <a href={learnUrl} target="_blank" rel="noreferrer">
                                <ExternalLink className="size-4" />
                                {t('Preview as student')}
                            </a>
                        </Button>
                    </div>

                    {lesson.type === 'embed' && lesson.embed_src && (
                        <EmbedFrame
                            src={lesson.embed_src}
                            title={lesson.title}
                        />
                    )}

                    {lesson.type === 'video' && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Video')}</CardTitle>
                                <CardDescription>
                                    {t(
                                        'Videos stream from protected links that expire, so they cannot be shared outside your academy.',
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                {lesson.video?.playback_url && (
                                    <div className="relative aspect-video overflow-hidden rounded-lg bg-black">
                                        <iframe
                                            src={lesson.video.playback_url}
                                            title={lesson.title}
                                            className="absolute inset-0 size-full border-0"
                                            allow="encrypted-media; picture-in-picture; fullscreen"
                                            allowFullScreen
                                        />
                                    </div>
                                )}
                                {lesson.video &&
                                    lesson.video.status !== 'ready' && (
                                        <div className="flex flex-wrap items-center gap-2 text-sm">
                                            {lesson.video.status ===
                                            'failed' ? (
                                                <span className="text-destructive">
                                                    {t(
                                                        'Video processing failed. Upload the video again.',
                                                    )}
                                                </span>
                                            ) : (
                                                <>
                                                    <Loader2 className="size-4 animate-spin" />
                                                    {t(
                                                        `video_status.${lesson.video.status}`,
                                                    )}
                                                </>
                                            )}
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    void fetch(
                                                        refresh.url({
                                                            course: course.id,
                                                            lesson: lesson.id,
                                                        }),
                                                        {
                                                            method: 'POST',
                                                            headers: {
                                                                Accept: 'application/json',
                                                                'X-XSRF-TOKEN':
                                                                    decodeURIComponent(
                                                                        document.cookie.match(
                                                                            /(?:^|; )XSRF-TOKEN=([^;]+)/,
                                                                        )?.[1] ??
                                                                            '',
                                                                    ),
                                                            },
                                                            credentials:
                                                                'same-origin',
                                                        },
                                                    ).then(() =>
                                                        router.reload({
                                                            only: ['lesson'],
                                                        }),
                                                    )
                                                }
                                            >
                                                <RefreshCw className="size-4" />
                                                {t('Check again')}
                                            </Button>
                                        </div>
                                    )}
                                {lesson.video?.duration_seconds ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('Length')}:{' '}
                                        <span dir="ltr">
                                            {formatDuration(
                                                lesson.video.duration_seconds,
                                            )}
                                        </span>
                                    </p>
                                ) : null}
                                <VideoUploader
                                    courseId={course.id}
                                    lessonId={lesson.id}
                                />
                            </CardContent>
                        </Card>
                    )}

                    {lesson.type === 'file' && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Lesson file')}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                {lesson.file && (
                                    <a
                                        href={lesson.file.url}
                                        className="inline-flex w-fit items-center gap-2 text-sm underline"
                                    >
                                        <Download className="size-4" />
                                        {lesson.file.name}
                                        <span
                                            dir="ltr"
                                            className="text-xs text-muted-foreground"
                                        >
                                            {formatBytes(
                                                lesson.file.size_bytes,
                                            )}
                                        </span>
                                    </a>
                                )}
                                <Form
                                    {...uploadFile.form({
                                        course: course.id,
                                        lesson: lesson.id,
                                    })}
                                    options={{ preserveScroll: true }}
                                    className="flex flex-wrap items-start gap-2"
                                >
                                    {({ errors: e, processing }) => (
                                        <>
                                            <div className="grid gap-1">
                                                <Input
                                                    type="file"
                                                    name="file"
                                                    accept={accept}
                                                    required
                                                    aria-label={t(
                                                        'Lesson file',
                                                    )}
                                                />
                                                <InputError message={e.file} />
                                            </div>
                                            <Button
                                                type="submit"
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                <Upload className="size-4" />
                                                {lesson.file
                                                    ? t('Replace file')
                                                    : t('Upload')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                                <p className="text-xs text-muted-foreground">
                                    {t('Up to :size MB.', {
                                        size: Math.round(limits.fileKb / 1024),
                                    })}
                                </p>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Lesson')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...update.form({
                                    course: course.id,
                                    lesson: lesson.id,
                                })}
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
                                                defaultValue={lesson.title}
                                                required
                                                maxLength={200}
                                            />
                                        </Field>
                                        {lesson.type === 'embed' && (
                                            <Field
                                                id="embed_url"
                                                label={t('Share link')}
                                                error={e.embed_url}
                                                hint={t(
                                                    'Paste the share or embed link from YouTube, Vimeo, Google Docs, Slides, Sheets, Forms or Drive, Microsoft Forms, Canva or Genially. Make sure the item is shared so anyone with the link can view it.',
                                                )}
                                            >
                                                <Input
                                                    id="embed_url"
                                                    name="embed_url"
                                                    type="url"
                                                    dir="ltr"
                                                    maxLength={500}
                                                    defaultValue={
                                                        lesson.embed_url ?? ''
                                                    }
                                                    placeholder="https://docs.google.com/presentation/d/…"
                                                />
                                            </Field>
                                        )}
                                        <Field
                                            id="body"
                                            label={
                                                lesson.type === 'text'
                                                    ? t('Lesson text')
                                                    : t(
                                                          'Notes for students (optional)',
                                                      )
                                            }
                                            error={e.body}
                                        >
                                            <textarea
                                                id="body"
                                                name="body"
                                                defaultValue={lesson.body ?? ''}
                                                className={`${textareaClass} ${lesson.type === 'text' ? 'min-h-72' : 'min-h-24'}`}
                                                maxLength={50000}
                                            />
                                        </Field>
                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <Field
                                                id="section_id"
                                                label={t('Section')}
                                                error={e.section_id}
                                            >
                                                <select
                                                    id="section_id"
                                                    name="section_id"
                                                    defaultValue={
                                                        lesson.section_id
                                                    }
                                                    className={selectClass}
                                                >
                                                    {sections.map((s) => (
                                                        <option
                                                            key={s.id}
                                                            value={s.id}
                                                        >
                                                            {s.title}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Field
                                                id="drip_after_days"
                                                label={t('Opens after (days)')}
                                                error={e.drip_after_days}
                                                hint={t(
                                                    'Days after the student enrolls. Empty: right away.',
                                                )}
                                            >
                                                <Input
                                                    id="drip_after_days"
                                                    name="drip_after_days"
                                                    type="number"
                                                    min={1}
                                                    max={3650}
                                                    defaultValue={
                                                        lesson.drip_after_days ??
                                                        ''
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                id="duration_minutes"
                                                label={t('Length in minutes')}
                                                error={e.duration_minutes}
                                            >
                                                <Input
                                                    id="duration_minutes"
                                                    name="duration_minutes"
                                                    type="number"
                                                    min={1}
                                                    max={1440}
                                                    defaultValue={
                                                        lesson.duration_seconds
                                                            ? Math.round(
                                                                  lesson.duration_seconds /
                                                                      60,
                                                              )
                                                            : ''
                                                    }
                                                />
                                            </Field>
                                        </div>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                name="is_preview"
                                                value="1"
                                                defaultChecked={
                                                    lesson.is_preview
                                                }
                                                className="size-4 accent-[var(--brand-primary)]"
                                            />
                                            {t(
                                                'Free preview: visitors can open this lesson without enrolling',
                                            )}
                                        </label>
                                        <Field
                                            id="status"
                                            label={t('Status')}
                                            error={e.status}
                                        >
                                            <select
                                                id="status"
                                                name="status"
                                                defaultValue={lesson.status}
                                                className={`${selectClass} w-48`}
                                            >
                                                <option value="draft">
                                                    {t('Draft')}
                                                </option>
                                                <option value="published">
                                                    {t('Published')}
                                                </option>
                                            </select>
                                        </Field>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {t('Save')}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                className="text-destructive"
                                                onClick={() => {
                                                    if (
                                                        window.confirm(
                                                            t(
                                                                'Delete this lesson? Student progress on it is removed too.',
                                                            ),
                                                        )
                                                    ) {
                                                        router.delete(
                                                            destroy.url({
                                                                course: course.id,
                                                                lesson: lesson.id,
                                                            }),
                                                        );
                                                    }
                                                }}
                                            >
                                                <Trash2 className="size-4" />
                                                {t('Delete lesson')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>

                    {lesson.type !== 'file' && (
                        <LessonAi
                            ai={ai}
                            courseId={course.id}
                            lessonId={lesson.id}
                            isVideo={lesson.type === 'video'}
                        />
                    )}
                </div>

                <Card className="content-start">
                    <CardHeader>
                        <CardTitle>{t('Resources')}</CardTitle>
                        <CardDescription>
                            {t('Files students can download with this lesson.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3">
                        <InputError message={errors.file} />
                        <ul className="grid gap-2">
                            {lesson.resources.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <a
                                        href={r.url}
                                        className="flex-1 truncate underline"
                                    >
                                        {r.title}
                                    </a>
                                    <span
                                        dir="ltr"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {formatBytes(r.size_bytes)}
                                    </span>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        aria-label={t('Remove')}
                                        onClick={() =>
                                            router.delete(
                                                removeResource.url({
                                                    course: course.id,
                                                    lesson: lesson.id,
                                                    resource: r.id,
                                                }),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                        <Form
                            {...addResource.form({
                                course: course.id,
                                lesson: lesson.id,
                            })}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="grid gap-2"
                        >
                            {({ errors: e, processing }) => (
                                <>
                                    <Input
                                        name="title"
                                        maxLength={200}
                                        placeholder={t('Title (optional)')}
                                        aria-label={t('Title (optional)')}
                                    />
                                    <Input
                                        type="file"
                                        name="file"
                                        accept={accept}
                                        required
                                        aria-label={t('File')}
                                    />
                                    <InputError message={e.file ?? e.title} />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        <Upload className="size-4" />
                                        {t('Add resource')}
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

EditLesson.layout = {
    breadcrumbs: [{ title: 'Courses', href: courses() }],
};
