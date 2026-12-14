import { Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { accept } from '@/routes/invitations';

type Props = {
    token: string;
    academy: string;
    role: string;
    state: string;
    emailMatches: boolean;
    invitedEmail: string;
};

/** A staff invitation, as the invited person sees it. */
export default function Invitation({
    token,
    academy,
    role,
    state,
    emailMatches,
    invitedEmail,
}: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Invitation')} />
            <div className="mx-auto grid max-w-lg gap-4 p-6">
                <h1 className="text-xl font-semibold">
                    {t('You are invited to join :name', { name: academy })}
                </h1>
                <p>
                    {t('Role')}: {role}
                </p>
                {state !== 'pending' ? (
                    <p className="text-red-600">
                        {t('This invitation is no longer valid.')}
                    </p>
                ) : !emailMatches ? (
                    <p className="text-red-600">
                        {t(
                            'This invitation was sent to another e-mail address.',
                        )}{' '}
                        <span dir="ltr">({invitedEmail})</span>
                    </p>
                ) : (
                    <Button
                        className="justify-self-start"
                        onClick={() => router.post(accept.url(token))}
                    >
                        {t('Accept the invitation')}
                    </Button>
                )}
            </div>
        </>
    );
}

Invitation.layout = {
    breadcrumbs: [],
};
