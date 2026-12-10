import { Link } from '@inertiajs/react';
import { LessonIcon } from '@/components/courses/lesson-icon';
import { Badge } from '@/components/ui/badge';
import type { OutlineSection } from '@/lib/course';
import { formatDate, formatDuration } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { lesson as lessonRoute } from '@/routes/learn';

/**
 * A course's sections and lessons with each lesson's state for the
 * viewer. Open lessons link to the player; locked ones say why.
 */
export function CourseOutline({
    courseSlug,
    outline,
    currentLessonId,
    compact = false,
}: {
    courseSlug: string;
    outline: OutlineSection[];
    currentLessonId?: string;
    compact?: boolean;
}) {
    const { t, locale } = useTrans();

    const lockReason = (
        reason: string | null,
        availableAt: string | null,
    ): string => {
        switch (reason) {
            case 'drip':
                return t('Opens on :date', {
                    date: formatDate(availableAt, locale),
                });
            case 'sequence':
                return t('Finish the previous lessons first');
            case 'access_ended':
                return t('Your access has ended');
            default:
                return t('Enroll to open');
        }
    };

    return (
        <ol className="grid gap-4">
            {outline.map((section, s) => (
                <li key={section.id} className="grid gap-1">
                    <h3
                        className={cn(
                            'font-semibold',
                            compact ? 'text-sm' : 'text-base',
                        )}
                    >
                        {t('Section :number', { number: s + 1 })}:{' '}
                        {section.title}
                    </h3>
                    {section.lessons.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t('No lessons yet.')}
                        </p>
                    )}
                    <ul className="grid gap-0.5">
                        {section.lessons.map((lesson) => {
                            const open = lesson.state !== 'locked';
                            const content = (
                                <>
                                    <LessonIcon lesson={lesson} />
                                    <span className="flex-1 truncate">
                                        {lesson.title}
                                    </span>
                                    {lesson.status === 'draft' && (
                                        <Badge variant="outline">
                                            {t('Draft')}
                                        </Badge>
                                    )}
                                    {lesson.is_preview &&
                                        lesson.state !== 'completed' && (
                                            <Badge variant="secondary">
                                                {t('Free preview')}
                                            </Badge>
                                        )}
                                    {!compact && lesson.duration_seconds ? (
                                        <span
                                            dir="ltr"
                                            className="text-xs text-muted-foreground tabular-nums"
                                        >
                                            {formatDuration(
                                                lesson.duration_seconds,
                                            )}
                                        </span>
                                    ) : null}
                                </>
                            );

                            return (
                                <li key={lesson.id}>
                                    {open ? (
                                        <Link
                                            href={lessonRoute({
                                                course: courseSlug,
                                                lesson: lesson.id,
                                            })}
                                            className={cn(
                                                'flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted',
                                                currentLessonId === lesson.id &&
                                                    'bg-muted font-medium',
                                            )}
                                            aria-current={
                                                currentLessonId === lesson.id
                                                    ? 'page'
                                                    : undefined
                                            }
                                        >
                                            {content}
                                        </Link>
                                    ) : (
                                        <div
                                            className="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm text-muted-foreground"
                                            title={lockReason(
                                                lesson.reason,
                                                lesson.available_at,
                                            )}
                                        >
                                            {content}
                                            <span className="sr-only">
                                                {lockReason(
                                                    lesson.reason,
                                                    lesson.available_at,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </li>
            ))}
        </ol>
    );
}
