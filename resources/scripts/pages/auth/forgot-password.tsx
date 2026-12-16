import { Form, Head, Link } from '@inertiajs/react';
import { AuthLayout, ErrorMessage } from '@/components/filemax';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { login } from '@/routes';
import { email } from '@/routes/password';
export default function ForgotPassword() {
    return (
        <AuthLayout
            title={t('Forgot your password?')}
            description={t(
                'Enter your email and we’ll send you a link to reset your password.',
            )}
            footer={<Link href={login()}>{t('Back to sign in')}</Link>}
        >
            <Head title={t('Reset password')} />
            <Form action={email()} className="flex flex-col gap-5">
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-col gap-2">
                            <label
                                className="text-sm font-semibold"
                                htmlFor="email"
                            >
                                {t('Email')}
                            </label>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                autoComplete="email"
                                placeholder={t('you@example.com')}
                                required
                                aria-invalid={!!errors.email}
                            />
                            <ErrorMessage>{errors.email}</ErrorMessage>
                        </div>
                        <Button
                            type="submit"
                            className="w-full"
                            size="lg"
                            disabled={processing}
                        >
                            {processing ? t('Sending…') : t('Send reset link')}
                        </Button>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
