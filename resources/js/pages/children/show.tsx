import { Head } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { StudentRecord } from '@/components/people/student-record';
import type { StudentRecordData } from '@/components/people/student-record';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/children';

type Props = StudentRecordData & {
    child: { id: string; name: string };
    weeklySummary?: { summary: string; week_start: string } | null;
};

/** A parent's view of one child's courses, attendance and certificates. */
export default function Child(props: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={props.child.name} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{props.child.name}</h1>
                {props.weeklySummary && (
                    <section
                        data-test="weekly-summary"
                        className="grid gap-2 rounded-xl border bg-muted/40 p-4"
                    >
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Sparkles className="size-4" />
                            {t("This week's summary")}
                        </h2>
                        <p className="leading-relaxed whitespace-pre-line">
                            {props.weeklySummary.summary}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {t(
                                "Written by AI from the academy's records. Ask the academy if something looks wrong.",
                            )}
                        </p>
                    </section>
                )}
                <StudentRecord record={props} />
            </div>
        </>
    );
}

Child.layout = {
    breadcrumbs: [{ title: 'My children', href: index() }],
};
