import { Form, Head, router } from '@inertiajs/react';
import { Link2, Trash2 } from 'lucide-react';
import { Field, selectClass, textareaClass } from '@/components/academy/field';
import { StudentDevices } from '@/components/people/devices';
import type { Device } from '@/components/people/devices';
import { StatusNote } from '@/components/people/status-note';
import { StudentRecord } from '@/components/people/student-record';
import type { StudentRecordData } from '@/components/people/student-record';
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
import { formatDate } from '@/lib/course';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/manage/students';
import {
    destroy as unlink,
    store as link,
} from '@/routes/manage/students/parents';
import { update as updateProfile } from '@/routes/manage/students/profile';

type Props = StudentRecordData & {
    student: {
        id: string;
        name: string;
        email: string;
        status: string;
        joined_at: string | null;
    };
    profile: {
        phone: string | null;
        birth_date: string | null;
        grade: string | null;
        school: string | null;
        notes: string | null;
    };
    canManage: boolean;
    canLinkParents: boolean;
    deviceLimit: number | null;
    devices: Device[];
    parents: {
        id: string;
        name: string | null;
        email: string | null;
        relationship: string | null;
        verified: boolean;
    }[];
};

/** A student's file: profile, parents and learning record. */
export default function StudentShow(props: Props) {
    const { t, locale } = useTrans();
    const { student, profile, canManage, canLinkParents, parents } = props;

    return (
        <>
            <Head title={student.name} />
            <div className="grid gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold">{student.name}</h1>
                    <p
                        dir="ltr"
                        className="text-start text-sm text-muted-foreground"
                    >
                        {student.email}
                    </p>
                    {student.joined_at && (
                        <p className="text-xs text-muted-foreground">
                            {t('Joined')}{' '}
                            {formatDate(student.joined_at, locale)}
                        </p>
                    )}
                </div>

                <StatusNote
                    messages={{
                        'profile-saved': 'Saved.',
                        'parent-linked': 'The parent is linked.',
                        'parent-unlinked': 'The parent link was removed.',
                    }}
                />

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Profile')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...updateProfile.form(student.id)}
                                options={{ preserveScroll: true }}
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <Field
                                            id="phone"
                                            label={t('Phone')}
                                            error={errors.phone}
                                        >
                                            <Input
                                                id="phone"
                                                name="phone"
                                                dir="ltr"
                                                defaultValue={
                                                    profile.phone ?? ''
                                                }
                                                disabled={!canManage}
                                            />
                                        </Field>
                                        <Field
                                            id="birth_date"
                                            label={t('Date of birth')}
                                            error={errors.birth_date}
                                        >
                                            <Input
                                                id="birth_date"
                                                name="birth_date"
                                                type="date"
                                                defaultValue={
                                                    profile.birth_date ?? ''
                                                }
                                                disabled={!canManage}
                                            />
                                        </Field>
                                        <Field
                                            id="grade"
                                            label={t('Grade')}
                                            error={errors.grade}
                                        >
                                            <Input
                                                id="grade"
                                                name="grade"
                                                defaultValue={
                                                    profile.grade ?? ''
                                                }
                                                disabled={!canManage}
                                            />
                                        </Field>
                                        <Field
                                            id="school"
                                            label={t('School')}
                                            error={errors.school}
                                        >
                                            <Input
                                                id="school"
                                                name="school"
                                                defaultValue={
                                                    profile.school ?? ''
                                                }
                                                disabled={!canManage}
                                            />
                                        </Field>
                                        {canManage && (
                                            <div className="sm:col-span-2">
                                                <Field
                                                    id="notes"
                                                    label={t('Staff notes')}
                                                    hint={t(
                                                        'Only staff see these notes.',
                                                    )}
                                                    error={errors.notes}
                                                >
                                                    <textarea
                                                        id="notes"
                                                        name="notes"
                                                        defaultValue={
                                                            profile.notes ?? ''
                                                        }
                                                        className={
                                                            textareaClass
                                                        }
                                                    />
                                                </Field>
                                            </div>
                                        )}
                                        {canManage && (
                                            <div>
                                                <Button
                                                    type="submit"
                                                    disabled={processing}
                                                >
                                                    {t('Save')}
                                                </Button>
                                            </div>
                                        )}
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Parents')}</CardTitle>
                            <CardDescription>
                                {t(
                                    "Linked parents can follow this student's courses, attendance and certificates.",
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {parents.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('No parents linked.')}
                                </p>
                            ) : (
                                <ul className="grid gap-2">
                                    {parents.map((p) => (
                                        <li
                                            key={p.id}
                                            className="flex items-center justify-between gap-2 text-sm"
                                        >
                                            <span>
                                                <span className="font-medium">
                                                    {p.name}
                                                </span>
                                                {p.relationship && (
                                                    <Badge
                                                        variant="secondary"
                                                        className="ms-2"
                                                    >
                                                        {t(
                                                            `relationship.${p.relationship}`,
                                                        )}
                                                    </Badge>
                                                )}
                                                <span
                                                    dir="ltr"
                                                    className="block text-start text-xs text-muted-foreground"
                                                >
                                                    {p.email}
                                                </span>
                                            </span>
                                            {canLinkParents && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t('Remove')}
                                                    onClick={() =>
                                                        router.delete(
                                                            unlink.url({
                                                                student:
                                                                    student.id,
                                                                link: p.id,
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
                            )}
                            {canLinkParents && (
                                <Form
                                    {...link.form(student.id)}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="grid items-end gap-3 sm:grid-cols-[1fr_9rem_auto]"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <Field
                                                id="parent_email"
                                                label={t("Parent's email")}
                                                error={errors.email}
                                            >
                                                <Input
                                                    id="parent_email"
                                                    name="email"
                                                    type="email"
                                                    dir="ltr"
                                                    required
                                                />
                                            </Field>
                                            <Field
                                                id="relationship"
                                                label={t('Relationship')}
                                                error={errors.relationship}
                                            >
                                                <select
                                                    id="relationship"
                                                    name="relationship"
                                                    className={selectClass}
                                                    defaultValue=""
                                                >
                                                    <option value="">—</option>
                                                    {[
                                                        'mother',
                                                        'father',
                                                        'guardian',
                                                        'other',
                                                    ].map((r) => (
                                                        <option
                                                            key={r}
                                                            value={r}
                                                        >
                                                            {t(
                                                                `relationship.${r}`,
                                                            )}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                <Link2 className="size-4" />
                                                {t('Link')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Devices')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <StudentDevices
                            studentId={student.id}
                            devices={props.devices}
                            limit={props.deviceLimit}
                            canManage={canManage}
                        />
                    </CardContent>
                </Card>

                <StudentRecord record={props} />
            </div>
        </>
    );
}

StudentShow.layout = {
    breadcrumbs: [{ title: 'Students', href: index() }],
};
