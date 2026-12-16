import { LockKeyIcon } from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import switchAccount from '@/actions/App/Http/Controllers/SwitchAccountController';
import { Avatar } from '@/components/avatar';
import {
    Brand,
    ErrorMessage,
    OrganizationMark,
    RadioPill,
} from '@/components/filemax';
import { Button, buttonVariants } from '@/components/ui/button';
import { date } from '@/lib/format';
import { t, tx } from '@/lib/i18n';
import type { SharedProps } from '@/lib/types';
import { cn } from '@/lib/utils';
import { tokens } from '@/routes/account/settings';
import { store } from '@/routes/cli/authorize';
const choiceCard =
    'flex cursor-pointer rounded-lg border border-input p-4 has-checked:border-primary has-checked:bg-primary/5 has-checked:ring-1 has-checked:ring-primary has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary';

const accessOptions = () =>
    [
        [
            'full',
            t('Full access'),
            t('Uploads, shares, extends and deletes, as you can.'),
        ],
        [
            'read',
            t('Read only'),
            t('Lists and downloads. Can’t send, change or delete anything.'),
        ],
    ] as const;

const expiries = () =>
    [
        { value: '30', label: t('30 days') },
        { value: '90', label: t('90 days') },
        { value: '365', label: t('1 year') },
        { value: 'never', label: t('No expiry') },
    ] as const;

export default function AuthorizeCli({
    link,
    cancelUrl,
}: {
    link: { challenge: string; port: number; state: string; name: string };
    cancelUrl: string;
}) {
    const { url, props } = usePage<SharedProps>();
    const { user, organizations } = props.auth;
    const [picked, setPicked] = useState(() =>
        organizations.map((organization) => organization.id),
    );
    const [expiry, setExpiry] = useState<string>('90');

    return (
        <main className="flex min-h-svh flex-col items-center gap-8 bg-muted px-5 py-8 md:p-10">
            <Head title={t('Sign in to the CLI')} />
            <Brand large />
            <Form
                action={store()}
                className="flex w-full max-w-2xl flex-col gap-6 rounded-xl border bg-background px-5 py-7 md:p-10"
            >
                {({ errors, processing }) => (
                    <>
                        {Object.entries(link).map(([key, value]) => (
                            <input
                                key={key}
                                type="hidden"
                                name={key}
                                value={value}
                            />
                        ))}
                        <div className="flex flex-col gap-2">
                            <h1>{t('Sign in to the Filemax CLI')}</h1>
                            <p className="text-base text-muted-foreground">
                                {tx(
                                    ':name wants to act as you from the terminal.',
                                    {
                                        name: (
                                            <strong className="font-semibold text-foreground">
                                                {link.name}
                                            </strong>
                                        ),
                                    },
                                )}
                            </p>
                        </div>
                        {user && (
                            <div className="flex items-center gap-3 rounded-lg border px-4 py-3">
                                <Avatar
                                    name={user.name}
                                    url={user.avatar_url}
                                />
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="font-semibold">
                                        {user.name}
                                    </span>
                                    <span
                                        className="truncate text-sm text-muted-foreground"
                                        title={user.email}
                                    >
                                        {user.email}
                                    </span>
                                </span>
                                <Link
                                    href={switchAccount()}
                                    method="post"
                                    data={{ return_to: url }}
                                    as="button"
                                    className="shrink-0 text-sm font-medium"
                                >
                                    {t('Not you?')}
                                </Link>
                            </div>
                        )}
                        <fieldset aria-describedby="organizations-hint">
                            <legend className="mb-2.5 text-sm font-semibold">
                                {t('Organizations')}
                            </legend>
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                {organizations.map((organization) => (
                                    <label
                                        key={organization.id}
                                        className={cn(
                                            choiceCard,
                                            'items-center gap-3',
                                        )}
                                    >
                                        <OrganizationMark
                                            name={organization.name}
                                            logoUrl={organization.logo_url}
                                            personal={organization.personal}
                                        />
                                        <span className="flex min-w-0 flex-1 flex-col">
                                            <strong>{organization.name}</strong>
                                            <span className="text-sm text-muted-foreground">
                                                {organization.personal
                                                    ? t('Only you')
                                                    : t('Organization')}
                                            </span>
                                        </span>
                                        <input
                                            type="checkbox"
                                            name="organization_ids[]"
                                            value={organization.id}
                                            checked={picked.includes(
                                                organization.id,
                                            )}
                                            onChange={(event) =>
                                                setPicked((ids) =>
                                                    event.target.checked
                                                        ? [
                                                              ...ids,
                                                              organization.id,
                                                          ]
                                                        : ids.filter(
                                                              (id) =>
                                                                  id !==
                                                                  organization.id,
                                                          ),
                                                )
                                            }
                                        />
                                    </label>
                                ))}
                            </div>
                            {picked.length ? (
                                <p
                                    id="organizations-hint"
                                    className="mt-2 text-sm text-muted-foreground"
                                >
                                    {t(
                                        'The CLI gets one token for each organization you tick.',
                                    )}
                                </p>
                            ) : (
                                <ErrorMessage id="organizations-hint">
                                    {t('Select at least one organization.')}
                                </ErrorMessage>
                            )}
                            <ErrorMessage>
                                {picked.length > 0 &&
                                    (errors.organization_ids ??
                                        errors['organization_ids.0'])}
                            </ErrorMessage>
                        </fieldset>
                        <fieldset>
                            <legend className="mb-2.5 text-sm font-semibold">
                                {t('Access')}
                            </legend>
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                {accessOptions().map(([value, label, hint]) => (
                                    <label
                                        key={value}
                                        className={cn(
                                            choiceCard,
                                            'flex-col gap-1',
                                        )}
                                    >
                                        <span className="flex items-center justify-between">
                                            <strong className="text-base">
                                                {label}
                                            </strong>
                                            <input
                                                type="radio"
                                                name="access"
                                                value={value}
                                                defaultChecked={
                                                    value === 'full'
                                                }
                                            />
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {hint}
                                        </span>
                                    </label>
                                ))}
                            </div>
                            <ErrorMessage>{errors.access}</ErrorMessage>
                        </fieldset>
                        <fieldset>
                            <legend className="mb-2.5 text-sm font-semibold">
                                {t('Expires')}
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                {expiries().map((option) => (
                                    <RadioPill
                                        key={option.value}
                                        name="expires_in_days"
                                        value={option.value}
                                        checked={expiry === option.value}
                                        onChange={() => setExpiry(option.value)}
                                    >
                                        {option.label}
                                    </RadioPill>
                                ))}
                            </div>
                            <ErrorMessage>
                                {errors.expires_in_days}
                            </ErrorMessage>
                        </fieldset>
                        <p
                            className="text-sm text-muted-foreground"
                            role="status"
                        >
                            {expiry === 'never'
                                ? t(
                                      'The CLI stays signed in until you run filemax logout or revoke its tokens.',
                                  )
                                : t(
                                      'The CLI stays signed in until :date, then asks you to sign in again.',
                                      {
                                          date: date(
                                              new Date(
                                                  Date.now() +
                                                      Number(expiry) *
                                                          86_400_000,
                                              ).toISOString(),
                                          ),
                                      },
                                  )}
                        </p>
                        <div className="flex flex-col gap-1.5 rounded-lg border border-primary/20 bg-primary/5 px-4 py-3 text-slate-700">
                            <strong className="inline-flex items-center gap-2">
                                <HugeiconsIcon
                                    icon={LockKeyIcon}
                                    size={16}
                                    aria-hidden="true"
                                />
                                {t('Only if you started this')}
                            </strong>
                            <p className="text-sm">
                                {tx(
                                    'Allow access only if you just ran :command on your computer. Filemax never sends this page by email or chat.',
                                    {
                                        command: (
                                            <code className="rounded-md bg-muted px-1 font-mono text-sm whitespace-nowrap text-foreground">
                                                filemax login
                                            </code>
                                        ),
                                    },
                                )}
                            </p>
                        </div>
                        <div className="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
                            <a
                                href={cancelUrl}
                                className={cn(
                                    buttonVariants({
                                        variant: 'outline',
                                        size: 'lg',
                                    }),
                                )}
                            >
                                {t('Cancel')}
                            </a>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={processing}
                            >
                                {processing
                                    ? t('Signing in…')
                                    : t('Allow access')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
            <p className="max-w-sm text-center text-sm text-muted-foreground">
                {tx('You can revoke these tokens any time in :link.', {
                    link: (
                        <Link href={tokens()}>
                            {t('Settings › API tokens')}
                        </Link>
                    ),
                })}
            </p>
        </main>
    );
}
