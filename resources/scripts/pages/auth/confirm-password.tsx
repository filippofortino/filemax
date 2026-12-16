import { Form, Head, Link } from '@inertiajs/react';
import { AuthLayout, ErrorMessage } from '@/components/filemax';
import { PasskeyButton } from '@/components/passkey-button';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { home } from '@/routes';
import { store } from '@/routes/password/confirm';
export default function ConfirmPassword({
    hasPasskeys,
}: {
    hasPasskeys: boolean;
}) {
    return (
        <AuthLayout
            title={t('Confirm it’s you')}
            description={t(
                'Confirm your identity to manage your password and passkeys.',
            )}
            footer={<Link href={home()}>{t('Back to Filemax')}</Link>}
        >
            <Head title={t('Confirm your identity')} />
            <Form
                action={store()}
                className="flex flex-col gap-5"
                resetOnSuccess={['password']}
            >
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-col gap-2">
                            <label
                                className="text-sm font-semibold"
                                htmlFor="password"
                            >
                                {t('Password')}
                            </label>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                autoComplete="current-password"
                                required
                                autoFocus
                                aria-invalid={!!errors.password}
                            />
                            <ErrorMessage>{errors.password}</ErrorMessage>
                        </div>
                        <Button type="submit" size="lg" disabled={processing}>
                            {processing
                                ? t('Confirming…')
                                : t('Confirm password')}
                        </Button>
                    </>
                )}
            </Form>
            {hasPasskeys && <PasskeyButton confirmation />}
        </AuthLayout>
    );
}
