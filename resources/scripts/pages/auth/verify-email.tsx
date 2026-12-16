import { Form, Head, Link, usePage } from '@inertiajs/react';
import { AuthLayout } from '@/components/filemax';
import { Button } from '@/components/ui/button';
import { t, tx } from '@/lib/i18n';
import type { SharedProps } from '@/lib/types';
import { logout } from '@/routes';
import { send } from '@/routes/verification';
export default function VerifyEmail() {
    const user = usePage<SharedProps>().props.auth.user;
    return (
        <AuthLayout
            title={t('Check your email')}
            description={t(
                'One last step: verify your email to send files and open transfers shared with your organization.',
            )}
            footer={
                <Link href={logout()} method="post" as="button">
                    {t('Sign out')}
                </Link>
            }
        >
            <Head title={t('Verify email')} />
            <p className="text-muted-foreground">
                {tx(
                    'We sent a verification link to :email. Open the link in your email to continue.',
                    {
                        email: (
                            <strong className="break-all">{user?.email}</strong>
                        ),
                    },
                )}
            </p>
            <Form action={send()}>
                {({ processing }) => (
                    <Button
                        type="submit"
                        className="w-full"
                        size="lg"
                        disabled={processing}
                    >
                        {processing
                            ? t('Sending…')
                            : t('Resend verification email')}
                    </Button>
                )}
            </Form>
        </AuthLayout>
    );
}
