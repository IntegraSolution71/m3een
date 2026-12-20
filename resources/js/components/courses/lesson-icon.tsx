import {
    AppWindow,
    CheckCircle2,
    FileText,
    Lock,
    PlayCircle,
    Radio,
    ListChecks,
    Paperclip,
} from 'lucide-react';
import type { OutlineLesson } from '@/lib/course';

/** The icon for a lesson in an outline: done, locked, or its type. */
export function LessonIcon({ lesson }: { lesson: OutlineLesson }) {
    const className = 'size-4 shrink-0';

    if (lesson.state === 'completed') {
        return (
            <CheckCircle2
                className={`${className} text-[var(--brand-primary)]`}
            />
        );
    }

    if (lesson.state === 'locked') {
        return <Lock className={`${className} text-muted-foreground`} />;
    }

    switch (lesson.type) {
        case 'video':
            return <PlayCircle className={className} />;
        case 'file':
            return <Paperclip className={className} />;
        case 'live':
            return <Radio className={className} />;
        case 'quiz':
            return <ListChecks className={className} />;
        case 'embed':
            return <AppWindow className={className} />;
        default:
            return <FileText className={className} />;
    }
}
