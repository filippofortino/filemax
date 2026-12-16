import { FingerprintPatternIcon } from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { usePage } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { ErrorMessage } from '@/components/filemax';
import { Button } from '@/components/ui/button';
import { t, tx } from '@/lib/i18n';
import { home } from '@/routes';
import { security } from '@/routes/account/settings';
import { confirm, confirmOptions, login, loginOptions } from '@/routes/passkey';
export function sessionExpired(error: string | null): boolean {
    return (
        error === 'CSRF token mismatch.' ||
        error === 'Unauthenticated.' ||
        !!error?.includes('status 419')
    );
}

export function PasskeyFeedback({ error }: { error: string | null }) {
    const { url } = usePage();
    return (
        <ErrorMessage>
            {sessionExpired(error)
                ? tx('Your session expired. :reload and try again.', {
                      reload: (
                          <a className="underline" href={url}>
                              {t('Reload this page')}
                          </a>
                      ),
                  })
                : error}
        </ErrorMessage>
    );
}

export function PasskeyButton({
    confirmation = false,
}: {
    confirmation?: boolean;
}) {
    const { verify, isLoading, isSupported, error } = usePasskeyVerify({
        routes: {
            options: confirmation ? confirmOptions.url() : loginOptions.url(),
            submit: confirmation ? confirm.url() : login.url(),
        },
        onSuccess: ({ redirect }) =>
            window.location.assign(
                redirect ?? (confirmation ? security.url() : home.url()),
            ),
    });

    return (
        <div className="flex flex-col gap-2">
            <Button
                type="button"
                variant="outline"
                size="lg"
                className="w-full"
                disabled={isLoading || !isSupported}
                onClick={() => void verify()}
            >
                <HugeiconsIcon
                    icon={FingerprintPatternIcon}
                    size={20}
                    aria-hidden="true"
                />
                {isLoading
                    ? t('Waiting for your passkey…')
                    : confirmation
                      ? t('Confirm with passkey')
                      : t('Sign in with passkey')}
            </Button>
            {!isSupported && (
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Passkeys aren’t supported in this browser. You can use your password.',
                    )}
                </p>
            )}
            <PasskeyFeedback error={error} />
        </div>
    );
}
