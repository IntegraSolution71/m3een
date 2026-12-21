import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    ClipboardCheck,
    Download,
    Loader2,
} from 'lucide-react';
import { CourseOutline } from '@/components/courses/course-outline';
import type { LessonQuestionData } from '@/components/courses/lesson-questions';
import { LessonQuestions } from '@/components/courses/lesson-questions';
import {
    StudyAssistant,
    type StudyAssistantProps,
} from '@/components/learning/study-assistant';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { OutlineLesson, OutlineSection } from '@/lib/course';
import { formatBytes } from '@/lib/course';
import { EmbedFrame } from '@/components/learning/embed-frame';
import { VideoPlayer } from '@/components/learning/video-player';
import { useTrans } from '@/lib/i18n';
import { index as examsIndex, show as examShow } from '@/routes/exams';
import { complete, lesson as lessonRoute } from '@/routes/learn';
import { show } from '@/routes/site/courses';

type Props = {
    course: { id: string; title: string; slug: string; sequential: boolean };
    outline: OutlineSection[];
    lesson: {
        id: string;
        title: string;
        type: 'video' | 'text' | 'file' | 'live' | 'quiz' | 'embed';
        embed?: string | null;
        body: string | null;
        summary?: string | null;
        duration_seconds: number | null;
        is_preview: boolean;
        status: string;
        state: string;
        video: {
            status: string;
            embed_url: string | null;
            watermark?: string | null;
        } | null;
        file: { name: string; size_bytes: number; url: string } | null;
        resources: {
            id: string;
            title: string;
            size_bytes: number;
            url: string;
        }[];
    };
    previous: OutlineLesson | null;
    next: OutlineLesson | null;
    enrollment: {
        progress_percent: number;
        status: string;
        has_access: boolean;
    } | null;
    isStaff: boolean;
    assessment: {
        id: string;
        title: string;
        type: string;
        status: string;
    } | null;
    /** Null for visitors on a preview lesson. */
    questions: LessonQuestionData[] | null;
    /** Null when the academy has no AI or the person has no access. */
    assistant?: StudyAssistantProps | null;
};

/** The lesson player with the course outline beside it. */
export default function LessonPlayer({
    course,
    outline,
    lesson,
    previous,
    next,
    enrollment,
    isStaff,
    assessment,
    questions,
    assistant,
}: Props) {
    const { t, isRtl } = useTrans();
    const { flash } = usePage().props;
    const Back = isRtl ? ArrowRight : ArrowLeft;
    const Forward = isRtl ? ArrowLeft : ArrowRight;
    const done = lesson.state === 'completed';

    return (
        <>
            <Head title={`${lesson.title} - ${course.title}`} />
            <div className="grid gap-6 p-4 lg:grid-cols-[1fr_20rem]">
                <article className="grid content-start gap-4">
                    {flash.status === 'course-completed' && (
                        <p
                            role="status"
                            className="rounded-md bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200"
                        >
                            {t('Well done! You completed the course.')}
                        </p>
                    )}
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-2xl font-bold">{lesson.title}</h1>
                        {lesson.status === 'draft' && (
                            <Badge variant="outline">{t('Draft')}</Badge>
                        )}
                        {isStaff && (
                            <Badge variant="secondary">
                                {t('Staff preview')}
                            </Badge>
                        )}
                    </div>

                    {lesson.type === 'quiz' && (
                        <div className="grid gap-2 rounded-xl border p-4">
                            {assessment ? (
                                <>
                                    <p className="flex items-center gap-2 font-medium">
                                        <ClipboardCheck className="size-5" />
                                        {assessment.title}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {t(
                                            'Pass this exam to complete the lesson.',
                                        )}
                                    </p>
                                    <div>
                                        <Button asChild>
                                            <Link
                                                href={examShow({
                                                    course: course.slug,
                                                    assessment: assessment.id,
                                                })}
                                            >
                                                {t('Open the exam')}
                                            </Link>
                                        </Button>
                                    </div>
                                </>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'The exam for this lesson is not ready yet.',
                                    )}
                                </p>
                            )}
                        </div>
                    )}
                    {lesson.type === 'embed' && lesson.embed && (
                        <EmbedFrame src={lesson.embed} title={lesson.title} />
                    )}
                    {lesson.type === 'video' &&
                        (lesson.video?.embed_url ? (
                            <VideoPlayer
                                src={lesson.video.embed_url}
                                title={lesson.title}
                                watermark={lesson.video.watermark}
                            />
                        ) : (
                            <div className="flex aspect-video flex-col items-center justify-center gap-2 rounded-xl bg-muted text-muted-foreground">
                                <Loader2 className="size-6 animate-spin" />
                                {t(
                                    'The video is being prepared. Please check again in a few minutes.',
                                )}
                            </div>
                        ))}

                    {lesson.body && (
                        <div className="leading-relaxed whitespace-pre-line">
                            {lesson.body}
                        </div>
                    )}

                    {lesson.summary && (
                        <section className="rounded-xl border bg-muted/40 p-4">
                            <h2 className="mb-2 text-sm font-semibold">
                                {t('Lesson summary')}
                            </h2>
                            <div className="text-sm leading-relaxed whitespace-pre-line">
                                {lesson.summary}
                            </div>
                        </section>
                    )}

                    {lesson.file && (
                        <a
                            href={lesson.file.url}
                            className="flex w-fit items-center gap-2 rounded-lg border px-4 py-3 hover:bg-muted"
                        >
                            <Download className="size-5" />
                            <span>{lesson.file.name}</span>
                            <span
                                dir="ltr"
                                className="text-xs text-muted-foreground"
                            >
                                {formatBytes(lesson.file.size_bytes)}
                            </span>
                        </a>
                    )}

                    {lesson.resources.length > 0 && (
                        <section className="grid gap-2">
                            <h2 className="font-semibold">{t('Resources')}</h2>
                            <ul className="grid gap-1">
                                {lesson.resources.map((r) => (
                                    <li key={r.id}>
                                        <a
                                            href={r.url}
                                            className="inline-flex items-center gap-2 text-sm underline"
                                        >
                                            <Download className="size-4" />
                                            {r.title}
                                            <span
                                                dir="ltr"
                                                className="text-xs text-muted-foreground"
                                            >
                                                {formatBytes(r.size_bytes)}
                                            </span>
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4">
                        {previous && previous.state !== 'locked' ? (
                            <Button asChild variant="outline">
                                <Link
                                    href={lessonRoute({
                                        course: course.slug,
                                        lesson: previous.id,
                                    })}
                                >
                                    <Back className="size-4" />
                                    {t('Previous')}
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        <div className="flex gap-2">
                            {enrollment?.has_access && !assessment && (
                                <Button
                                    variant={done ? 'secondary' : 'default'}
                                    disabled={done}
                                    onClick={() =>
                                        router.post(
                                            complete.url({
                                                course: course.slug,
                                                lesson: lesson.id,
                                            }),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <CheckCircle2 className="size-4" />
                                    {done
                                        ? t('Completed')
                                        : t('Mark as complete')}
                                </Button>
                            )}
                            {next && next.state !== 'locked' && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={lessonRoute({
                                            course: course.slug,
                                            lesson: next.id,
                                        })}
                                    >
                                        {t('Next')}
                                        <Forward className="size-4" />
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                    {assistant && (
                        <StudyAssistant
                            assistant={assistant}
                            courseSlug={course.slug}
                            lessonId={lesson.id}
                        />
                    )}
                    {questions && (
                        <LessonQuestions
                            courseSlug={course.slug}
                            lessonId={lesson.id}
                            questions={questions}
                            isStaff={isStaff}
                        />
                    )}
                </article>

                <aside className="grid content-start gap-3 rounded-xl border p-4">
                    <Link
                        href={show(course.slug)}
                        className="font-semibold hover:underline"
                    >
                        {course.title}
                    </Link>
                    <Link
                        href={examsIndex(course.slug)}
                        className="flex items-center gap-2 text-sm text-muted-foreground hover:underline"
                    >
                        <ClipboardCheck className="size-4" />
                        {t('Course exams')}
                    </Link>
                    {enrollment && (
                        <div className="grid gap-1">
                            <div className="flex justify-between text-xs text-muted-foreground">
                                <span>{t('Progress')}</span>
                                <span>{enrollment.progress_percent}%</span>
                            </div>
                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full bg-[var(--brand-primary)]"
                                    style={{
                                        width: `${enrollment.progress_percent}%`,
                                    }}
                                />
                            </div>
                        </div>
                    )}
                    <CourseOutline
                        courseSlug={course.slug}
                        outline={outline}
                        currentLessonId={lesson.id}
                        compact
                    />
                </aside>
            </div>
        </>
    );
}
