import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { logout } from '@/routes';
import { join } from '@/routes/academy';

/** Signed in with an M3een account, but not (or no longer) in this academy. */
export default function NotAMember({ suspended }: { suspended: boolean }) {
    const { t } = useTrans();
    const { academy } = usePage().props;

    return (
        <>
            <Head title={academy?.name ?? ''} />
            <div className="flex flex-col items-center gap-4 text-center">
                {suspended ? (
                    <p>
                        {t(
                            'Your access to this academy has been suspended. Please contact the academy.',
                        )}
                    </p>
                ) : (
                    <>
                        <p>
                            {t(
                                'You are signed in, but you are not a member of this academy yet.',
                            )}
                        </p>
                        <Form {...join.form()}>
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="join-academy"
                                >
                                    {t('Join as a student')}
                                </Button>
                            )}
                        </Form>
                    </>
                )}
                <Link href={logout()} as="button" className="text-sm underline">
                    {t('Log out')}
                </Link>
            </div>
        </>
    );
}

NotAMember.layout = {
    title: 'Not a member yet',
    description: '',
};
