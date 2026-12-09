import { Form, Head, router } from '@inertiajs/react';
import { Trash2, Upload, UserRound } from 'lucide-react';
import { Field, textareaClass } from '@/components/academy/field';
import { StatusNote } from '@/components/people/status-note';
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
import { useTrans } from '@/lib/i18n';
import teacherProfile from '@/routes/manage/teacher-profile';
import teachers from '@/routes/manage/teachers';

type Props = {
    teacher: { id: string; name: string; email: string };
    isSelf: boolean;
    profile: {
        headline: string | null;
        bio: string | null;
        specialties: string | null;
        is_public: boolean;
        sort_order: number;
        photo_url: string | null;
    };
    limits: { photoKb: number };
};

/** A teacher's public profile: headline, bio, specialties and photo. */
export default function TeacherEdit({
    teacher,
    isSelf,
    profile,
    limits,
}: Props) {
    const { t } = useTrans();
    const routes = isSelf
        ? {
              update: teacherProfile.update.form(),
              photo: teacherProfile.photo.url(),
              removePhoto: teacherProfile.photo.remove.url(),
          }
        : {
              update: teachers.update.form(teacher.id),
              photo: teachers.photo.url(teacher.id),
              removePhoto: teachers.photo.remove.url(teacher.id),
          };

    return (
        <>
            <Head title={isSelf ? t('My teacher profile') : teacher.name} />
            <div className="grid max-w-3xl gap-4 p-4">
                <h1 className="text-xl font-semibold">
                    {isSelf ? t('My teacher profile') : teacher.name}
                </h1>
                <StatusNote
                    messages={{
                        'profile-saved': 'Saved.',
                        'photo-saved': 'Photo saved.',
                        'photo-removed': 'Photo removed.',
                    }}
                />

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Photo')}</CardTitle>
                        <CardDescription>
                            {t('PNG, JPG or WebP, up to :size KB.', {
                                size: limits.photoKb,
                            })}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-center gap-4">
                        {profile.photo_url ? (
                            <img
                                src={profile.photo_url}
                                alt=""
                                className="size-20 rounded-full object-cover"
                            />
                        ) : (
                            <div className="flex size-20 items-center justify-center rounded-full bg-muted">
                                <UserRound className="size-8 text-muted-foreground" />
                            </div>
                        )}
                        <Form
                            action={routes.photo}
                            method="post"
                            options={{ preserveScroll: true }}
                            className="flex flex-wrap items-center gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Input
                                        name="photo"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        aria-label={t('Photo')}
                                        required
                                        className="max-w-60"
                                    />
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        <Upload className="size-4" />
                                        {t('Upload')}
                                    </Button>
                                    {errors.photo && (
                                        <p className="w-full text-sm text-destructive">
                                            {errors.photo}
                                        </p>
                                    )}
                                </>
                            )}
                        </Form>
                        {profile.photo_url && (
                            <Button
                                variant="ghost"
                                onClick={() =>
                                    router.delete(routes.removePhoto, {
                                        preserveScroll: true,
                                    })
                                }
                            >
                                <Trash2 className="size-4" />
                                {t('Remove')}
                            </Button>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Profile')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...routes.update}
                            options={{ preserveScroll: true }}
                            className="grid gap-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="headline"
                                        label={t('Headline')}
                                        hint={t(
                                            'For example: Mathematics teacher, 10 years of experience',
                                        )}
                                        error={errors.headline}
                                    >
                                        <Input
                                            id="headline"
                                            name="headline"
                                            defaultValue={
                                                profile.headline ?? ''
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="specialties"
                                        label={t('Specialties')}
                                        error={errors.specialties}
                                    >
                                        <Input
                                            id="specialties"
                                            name="specialties"
                                            defaultValue={
                                                profile.specialties ?? ''
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="bio"
                                        label={t('About')}
                                        error={errors.bio}
                                    >
                                        <textarea
                                            id="bio"
                                            name="bio"
                                            defaultValue={profile.bio ?? ''}
                                            className={textareaClass}
                                        />
                                    </Field>
                                    {!isSelf && (
                                        <Field
                                            id="sort_order"
                                            label={t(
                                                'Order on the teachers page',
                                            )}
                                            error={errors.sort_order}
                                        >
                                            <Input
                                                id="sort_order"
                                                name="sort_order"
                                                type="number"
                                                min={0}
                                                max={1000}
                                                defaultValue={
                                                    profile.sort_order
                                                }
                                                className="max-w-32"
                                            />
                                        </Field>
                                    )}
                                    <div className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            id="is_public"
                                            name="is_public"
                                            value="1"
                                            defaultChecked={profile.is_public}
                                            className="size-4 accent-[var(--brand-primary)]"
                                        />
                                        <Label htmlFor="is_public">
                                            {t(
                                                'Show this profile on the academy site',
                                            )}
                                        </Label>
                                    </div>
                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('Save')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

TeacherEdit.layout = {
    breadcrumbs: [{ title: 'Teachers' }],
};
