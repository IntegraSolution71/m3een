import { Head, Link, router } from '@inertiajs/react';
import { Search, Users } from 'lucide-react';
import { useState } from 'react';
import {
    DeviceLimitSetting,
    VideoWatermarkSetting,
} from '@/components/people/devices';
import { GradesSetting } from '@/components/people/grades';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index, show } from '@/routes/manage/students';

type Props = {
    students: {
        id: string;
        name: string;
        email: string;
        status: string;
        grade: string | null;
        phone: string | null;
        courses_count: number;
        joined_at: string | null;
    }[];
    filters: { q?: string };
    deviceLimit: number | null;
    videoWatermark: boolean;
    canSetDeviceLimit: boolean;
    grades: string[];
};

/** The academy's students, as far as the viewer may see them. */
export default function Students({
    students,
    filters,
    deviceLimit,
    videoWatermark,
    canSetDeviceLimit,
    grades,
}: Props) {
    const { t, locale } = useTrans();
    const [q, setQ] = useState(filters.q ?? '');

    return (
        <>
            <Head title={t('Students')} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{t('Students')}</h1>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get(
                                index.url({ query: q ? { q } : {} }),
                                {},
                                { preserveState: true },
                            );
                        }}
                        className="relative w-full max-w-xs"
                    >
                        <Search className="pointer-events-none absolute start-3 top-2.5 size-4 text-muted-foreground" />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder={t('Search by name or email')}
                            aria-label={t('Search by name or email')}
                            className="ps-9"
                        />
                    </form>
                </div>

                {canSetDeviceLimit && (
                    <div className="grid gap-3 lg:grid-cols-2">
                        <DeviceLimitSetting limit={deviceLimit} />
                        <GradesSetting grades={grades} />
                        <VideoWatermarkSetting enabled={videoWatermark} />
                    </div>
                )}

                {students.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center text-muted-foreground">
                        <Users className="size-10" />
                        <p>{t('No students yet.')}</p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="p-3 text-start font-medium">
                                        {t('Student')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Grade')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Courses')}
                                    </th>
                                    <th className="p-3 text-start font-medium">
                                        {t('Joined')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {students.map((s) => (
                                    <tr key={s.id} className="border-t">
                                        <td className="p-3">
                                            <Link
                                                href={show(s.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {s.name}
                                            </Link>
                                            {s.status !== 'active' && (
                                                <Badge
                                                    variant="outline"
                                                    className="ms-2"
                                                >
                                                    {t(s.status)}
                                                </Badge>
                                            )}
                                            <div
                                                dir="ltr"
                                                className="text-start text-xs text-muted-foreground"
                                            >
                                                {s.email}
                                            </div>
                                        </td>
                                        <td className="p-3">{s.grade}</td>
                                        <td className="p-3 tabular-nums">
                                            {s.courses_count}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(s.joined_at, locale)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

Students.layout = {
    breadcrumbs: [{ title: 'Students', href: index() }],
};
