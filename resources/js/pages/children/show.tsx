import { Head } from '@inertiajs/react';
import { StudentRecord } from '@/components/people/student-record';
import type { StudentRecordData } from '@/components/people/student-record';
import { index } from '@/routes/children';

type Props = StudentRecordData & { child: { id: string; name: string } };

/** A parent's view of one child's courses, attendance and certificates. */
export default function Child(props: Props) {
    return (
        <>
            <Head title={props.child.name} />
            <div className="grid gap-4 p-4">
                <h1 className="text-xl font-semibold">{props.child.name}</h1>
                <StudentRecord record={props} />
            </div>
        </>
    );
}

Child.layout = {
    breadcrumbs: [{ title: 'My children', href: index() }],
};
