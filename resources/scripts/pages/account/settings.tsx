import {
    Add01Icon,
    ArrowDown01Icon,
    AnonymousIcon,
    ApiIcon,
    Calendar01Icon,
    Clock01Icon,
    CodeXmlIcon,
    CommandLineIcon,
    Database02Icon,
    Copy01Icon,
    Delete02Icon,
    EncryptIcon,
    Key01Icon,
    LockKeyIcon,
    Notification01Icon,
    Task01Icon,
    Tick02Icon,
    UserIcon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Form, Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useEffect, useRef, useState } from 'react';
import { update as updateSettings } from '@/actions/App/Http/Controllers/AccountSettingsController';
import { ChristmasSettings } from '@/christmas';
import {
    ActivityLog,
    type Activity,
    type AuditEvents,
} from '@/components/audit-log';
import { Avatar } from '@/components/avatar';
import {
    CopyLink,
    ErrorMessage,
    NewBadge,
    OrganizationMark,
    RadioPill,
    Shell,
} from '@/components/filemax';
import { sessionExpired } from '@/components/passkey-button';
import { MemberStorage, type MemberStorageUsage } from '@/components/storage';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { toast } from '@/components/ui/toast';
import { bytes, date, dateTime, passwordHint, relativeDay } from '@/lib/format';
import { intlLocale, setLocale, t, tx } from '@/lib/i18n';
import type { SharedProps, User } from '@/lib/types';
import { cn } from '@/lib/utils';
import { settings as profileSettings } from '@/routes/account';
import {
    activity as activitySettings,
    notifications as notificationSettings,
    security as securitySettings,
    storage as storageSettings,
    tokens as tokenSettings,
} from '@/routes/account/settings';
import {
    destroy as destroyToken,
    store as storeToken,
} from '@/routes/account/tokens';
import { destroy, registrationOptions, store } from '@/routes/passkey';
import { confirm as confirmPassword } from '@/routes/password';
import { update as updatePassword } from '@/routes/user-password';
import { update as updateProfile } from '@/routes/user-profile-information';
type Passkey = {
    id: number;
    name: string;
    created_at: string;
    last_used_at: string | null;
};

type ApiToken = {
    id: number;
    name: string;
    organization: {
        id: string;
        name: string;
        personal: boolean;
        logo_url: string | null;
    };
    access: 'read' | 'full';
    created_at: string;
    last_used_at: string | null;
    expires_at: string | null;
};

type AccountSettings = {
    show_name_on_transfers: boolean;
    notify_transfer_expiring: boolean;
    notify_transfer_downloaded: boolean;
    notify_drop_received: boolean;
};

const sections = [
    {
        id: 'profile',
        label: () => t('Profile'),
        icon: UserIcon,
        href: profileSettings,
    },
    {
        id: 'notifications',
        label: () => t('Notifications'),
        icon: Notification01Icon,
        href: notificationSettings,
    },
    {
        id: 'storage',
        label: () => t('Storage'),
        icon: Database02Icon,
        href: storageSettings,
    },
    {
        id: 'security',
        label: () => t('Security'),
        icon: LockKeyIcon,
        href: securitySettings,
    },
    {
        id: 'tokens',
        label: () => t('API tokens'),
        icon: CodeXmlIcon,
        href: tokenSettings,
    },
    {
        id: 'activity',
        label: () => t('Activity'),
        icon: Task01Icon,
        href: activitySettings,
    },
] as const;

export default function Settings(
    props:
        | { section: 'profile' | 'notifications'; settings: AccountSettings }
        | { section: 'storage'; storage: MemberStorageUsage }
        | { section: 'security'; passkeys: Passkey[] }
        | { section: 'tokens'; tokens: ApiToken[] }
        | { section: 'activity'; activity: Activity; events: AuditEvents },
) {
    const { auth } = usePage<SharedProps>().props;
    const nav = useRef<HTMLElement>(null);
    const current =
        sections.find((section) => section.id === props.section) ?? sections[0];

    // Below md the tabs can overflow narrow phones; keep the active one in view without scrolling the page.
    useEffect(() => {
        const tab = nav.current?.querySelector('[aria-current="page"]');
        if (nav.current && tab) {
            nav.current.scrollLeft +=
                tab.getBoundingClientRect().right -
                nav.current.getBoundingClientRect().right;
        }
    }, [props.section]);

    return (
        <Shell active="account">
            <Head
                title={t(':section · Settings', { section: current.label() })}
            />
            <main className="flex-1 bg-muted">
                <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 px-5 py-12 sm:px-8">
                    <div className="flex flex-col gap-2">
                        <h1>{t('Settings')}</h1>
                        <p className="text-muted-foreground">
                            {t(
                                'Your profile, language, privacy, notifications, storage, password, and the devices you sign in with.',
                            )}
                        </p>
                    </div>
                    <div className="flex flex-col gap-6 md:flex-row md:items-start md:gap-10">
                        <nav
                            ref={nav}
                            aria-label={t('Settings')}
                            className="flex gap-1 overflow-x-auto shadow-[inset_0_-1px_0_var(--color-border)] md:w-48 md:shrink-0 md:flex-col md:gap-0 md:shadow-[inset_1px_0_0_var(--color-border)]"
                        >
                            {sections.map((section) => (
                                <Link
                                    key={section.id}
                                    href={section.href()}
                                    aria-current={
                                        section === current ? 'page' : undefined
                                    }
                                    className={cn(
                                        'flex min-h-11 shrink-0 items-center gap-2.5 border-b-2 border-transparent px-3 text-sm font-medium whitespace-nowrap text-muted-foreground transition-colors duration-160 ease-out hover:text-foreground focus-visible:-outline-offset-2 md:border-b-0 md:border-l-2 md:px-4',
                                        section === current &&
                                            'border-primary font-semibold text-primary hover:text-primary',
                                    )}
                                >
                                    <HugeiconsIcon
                                        icon={section.icon}
                                        size={18}
                                        aria-hidden="true"
                                    />
                                    {section.label()}
                                </Link>
                            ))}
                        </nav>
                        <div className="flex min-w-0 flex-1 flex-col gap-6">
                            {props.section === 'profile' && auth.user && (
                                <>
                                    <Profile user={auth.user} />
                                    <Language />
                                    <Privacy
                                        user={auth.user}
                                        settings={props.settings}
                                    />
                                    <ChristmasSettings />
                                </>
                            )}
                            {props.section === 'notifications' && auth.user && (
                                <Notifications
                                    user={auth.user}
                                    settings={props.settings}
                                />
                            )}
                            {props.section === 'storage' && (
                                <MemberStorage storage={props.storage} />
                            )}
                            {props.section === 'security' && (
                                <>
                                    <Password />
                                    <Passkeys passkeys={props.passkeys} />
                                </>
                            )}
                            {props.section === 'activity' && (
                                <ActivityLog
                                    activity={props.activity}
                                    events={props.events}
                                />
                            )}
                            {props.section === 'tokens' && (
                                <>
                                    <CommandLine />
                                    <ApiTokens tokens={props.tokens} />
                                </>
                            )}
                        </div>
                    </div>
                </div>
            </main>
        </Shell>
    );
}

function Password() {
    const { passwordRequirements } = usePage<SharedProps>().props;

    return (
        <section
            aria-labelledby="password-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-col gap-1.5">
                <h2 id="password-title" className="text-xl">
                    {t('Password')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('Used when you sign in without a passkey.')}
                </p>
            </div>
            <Form
                id="password-form"
                action={updatePassword()}
                errorBag="updatePassword"
                options={{ preserveScroll: true }}
                resetOnSuccess
                onSuccess={() =>
                    toast.add({
                        title: t('Password updated'),
                        description: t('You’re signed out everywhere else.'),
                    })
                }
                className="flex flex-col gap-5"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <label
                                    htmlFor="password-current"
                                    className="text-sm font-semibold"
                                >
                                    {t('Current password')}
                                </label>
                                <input
                                    id="password-current"
                                    name="current_password"
                                    type="password"
                                    autoComplete="current-password"
                                    required
                                    aria-invalid={!!errors.current_password}
                                />
                                <ErrorMessage>
                                    {errors.current_password}
                                </ErrorMessage>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <label
                                    htmlFor="password-new"
                                    className="text-sm font-semibold"
                                >
                                    {t('New password')}
                                </label>
                                <input
                                    id="password-new"
                                    name="password"
                                    type="password"
                                    autoComplete="new-password"
                                    minLength={passwordRequirements.min}
                                    required
                                    aria-describedby="password-requirements"
                                    aria-invalid={!!errors.password}
                                />
                                <ErrorMessage>{errors.password}</ErrorMessage>
                            </div>
                            <div className="flex flex-col gap-2">
                                <label
                                    htmlFor="password-repeat"
                                    className="text-sm font-semibold"
                                >
                                    {t('Repeat new password')}
                                </label>
                                <input
                                    id="password-repeat"
                                    name="password_confirmation"
                                    type="password"
                                    autoComplete="new-password"
                                    minLength={passwordRequirements.min}
                                    required
                                    aria-invalid={
                                        !!errors.password_confirmation
                                    }
                                />
                                <ErrorMessage>
                                    {errors.password_confirmation}
                                </ErrorMessage>
                            </div>
                        </div>
                        <p
                            id="password-requirements"
                            className="text-sm text-muted-foreground"
                        >
                            {passwordHint(passwordRequirements)}{' '}
                            {t(
                                'Changing it keeps your passkeys and signs you out everywhere else.',
                            )}
                        </p>
                        <Button
                            type="submit"
                            className="self-start"
                            disabled={processing}
                        >
                            {processing ? t('Updating…') : t('Update password')}
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}

function Profile({ user }: { user: User }) {
    const photoInput = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const profile = useForm({
        _method: 'PUT',
        name: user.name,
        avatar: null as File | null,
        remove_avatar: false,
    });

    useEffect(
        () => () => {
            if (preview) URL.revokeObjectURL(preview);
        },
        [preview],
    );

    return (
        <section
            aria-labelledby="profile-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-col gap-1.5">
                <h2 id="profile-title" className="text-xl">
                    {t('Profile')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'This is the name and picture people see on the transfers you send.',
                    )}
                </p>
            </div>
            <form
                id="profile-form"
                className="flex flex-col gap-5"
                onSubmit={(event) => {
                    event.preventDefault();
                    profile.post(updateProfile.url(), {
                        errorBag: 'updateProfileInformation',
                        preserveScroll: true,
                        onSuccess: () => {
                            profile.reset('avatar', 'remove_avatar');
                            profile.setDefaults('name', profile.data.name);
                            setPreview(null);
                            if (photoInput.current)
                                photoInput.current.value = '';
                            toast.add({ title: t('Profile saved') });
                        },
                    });
                }}
            >
                <div className="flex flex-wrap items-center gap-5">
                    <Avatar
                        name={profile.data.name}
                        url={
                            preview ??
                            (profile.data.remove_avatar
                                ? null
                                : user.avatar_url)
                        }
                        className="size-16 text-xl"
                    />
                    <div className="flex min-w-0 flex-1 flex-col gap-2">
                        <div className="flex flex-wrap gap-2.5">
                            <input
                                ref={photoInput}
                                id="avatar"
                                type="file"
                                accept="image/jpeg,image/png"
                                hidden
                                disabled={profile.processing}
                                onChange={(event) => {
                                    const avatar = event.target.files?.[0];
                                    if (!avatar) return;
                                    profile.setData((data) => ({
                                        ...data,
                                        avatar,
                                        remove_avatar: false,
                                    }));
                                    profile.clearErrors(
                                        'avatar',
                                        'remove_avatar',
                                    );
                                    setPreview(URL.createObjectURL(avatar));
                                }}
                            />
                            <Button
                                type="button"
                                variant="outline"
                                disabled={profile.processing}
                                aria-describedby="avatar-requirements"
                                onClick={() => photoInput.current?.click()}
                            >
                                {t('Upload photo')}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                disabled={
                                    profile.processing ||
                                    (!preview &&
                                        (!user.avatar_url ||
                                            profile.data.remove_avatar))
                                }
                                onClick={() => {
                                    profile.setData((data) => ({
                                        ...data,
                                        avatar: null,
                                        remove_avatar: true,
                                    }));
                                    profile.clearErrors(
                                        'avatar',
                                        'remove_avatar',
                                    );
                                    setPreview(null);
                                    if (photoInput.current)
                                        photoInput.current.value = '';
                                }}
                            >
                                {t('Remove')}
                            </Button>
                        </div>
                        <p
                            id="avatar-requirements"
                            className="text-sm text-muted-foreground"
                        >
                            {t(
                                'JPG or PNG, up to 5 MB and 200–4096 px per side. Without one we use your initials.',
                            )}
                        </p>
                        <ErrorMessage>{profile.errors.avatar}</ErrorMessage>
                        <ErrorMessage>
                            {profile.errors.remove_avatar}
                        </ErrorMessage>
                    </div>
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="flex flex-col gap-2">
                        <label
                            htmlFor="full-name"
                            className="text-sm font-semibold"
                        >
                            {t('Full name')}
                        </label>
                        <input
                            id="full-name"
                            name="name"
                            value={profile.data.name}
                            onChange={(event) =>
                                profile.setData('name', event.target.value)
                            }
                            autoComplete="name"
                            maxLength={255}
                            required
                            aria-invalid={!!profile.errors.name}
                        />
                        <ErrorMessage>{profile.errors.name}</ErrorMessage>
                    </div>
                    <div className="flex flex-col gap-2">
                        <label
                            htmlFor="account-email"
                            className="text-sm font-semibold"
                        >
                            {t('Email')}{' '}
                            <span className="font-normal text-muted-foreground">
                                {t('(cannot be changed)')}
                            </span>
                        </label>
                        <input
                            id="account-email"
                            type="email"
                            readOnly
                            value={user.email}
                            className="border-border bg-muted text-muted-foreground"
                        />
                    </div>
                </div>
                <Button
                    type="submit"
                    className="self-start"
                    disabled={profile.processing}
                >
                    {profile.processing ? t('Saving…') : t('Save profile')}
                </Button>
            </form>
        </section>
    );
}

/** English and Italian, each named in its own language. */
const languages = [
    { value: 'en', label: 'English' },
    { value: 'it', label: 'Italiano' },
] as const;

function Language() {
    const { locale } = usePage<SharedProps>().props;
    // A fixed moment, built in local time, so the sample reads the same on the server and in the browser.
    const sample = `${dateTime(new Date(2026, 11, 16, 14, 30).toISOString())} · ${bytes(1_680_000_000)}`;

    return (
        <section
            aria-labelledby="language-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-col gap-1.5">
                <div className="flex flex-wrap items-center gap-2.5">
                    <h2 id="language-title" className="text-xl">
                        {t('Language')}
                    </h2>
                    <NewBadge />
                </div>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'The language of Filemax’s pages and of the emails we send you.',
                    )}
                </p>
            </div>
            <div className="flex flex-col gap-2.5">
                <span className="relative inline-flex w-60 max-w-full">
                    <select
                        aria-labelledby="language-title"
                        aria-describedby="language-hint"
                        className="w-full appearance-none pr-9"
                        value={locale}
                        onChange={(event) =>
                            router.put(
                                updateSettings.url(),
                                { locale: event.target.value },
                                {
                                    preserveScroll: true,
                                    onSuccess: (page) => {
                                        const props =
                                            page.props as unknown as SharedProps;
                                        // The page re-renders in the new language after this; the toast speaks it now.
                                        setLocale(
                                            props.locale,
                                            props.translations,
                                        );
                                        toast.add({
                                            title: t('Language saved'),
                                            description: t(
                                                'Filemax is now in English.',
                                            ),
                                        });
                                    },
                                },
                            )
                        }
                    >
                        {languages.map((language) => (
                            <option
                                key={language.value}
                                value={language.value}
                                lang={language.value}
                            >
                                {language.label}
                            </option>
                        ))}
                    </select>
                    <HugeiconsIcon
                        icon={ArrowDown01Icon}
                        size={16}
                        className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                </span>
                <p id="language-hint" className="text-sm text-muted-foreground">
                    {t(
                        'When you email a transfer or an invite to someone without a Filemax account, that email is in English too. People with an account get it in their own language.',
                    )}
                </p>
            </div>
            <div className="flex items-center gap-3 rounded-lg bg-muted px-4 py-3">
                <span
                    aria-hidden="true"
                    className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-background text-muted-foreground"
                >
                    <HugeiconsIcon icon={Calendar01Icon} size={18} />
                </span>
                <div className="flex min-w-0 flex-col gap-0.5">
                    <span className="text-xs text-muted-foreground">
                        {t('Dates and sizes look like this')}
                    </span>
                    <span
                        className="text-sm font-semibold tabular-nums"
                        lang={intlLocale()}
                    >
                        {sample}
                    </span>
                </div>
            </div>
        </section>
    );
}

function Privacy({
    user,
    settings,
}: {
    user: User;
    settings: AccountSettings;
}) {
    const showName = settings.show_name_on_transfers;

    return (
        <section
            aria-labelledby="privacy-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-col gap-1.5">
                <h2 id="privacy-title" className="text-xl">
                    {t('Privacy')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Choose what people see about you on the transfers, secrets and Drops you share.',
                    )}
                </p>
            </div>
            <div className="flex items-start justify-between gap-6">
                <div className="flex flex-col gap-1">
                    <span id="show-name-label" className="font-semibold">
                        {t('Show my name and photo')}
                    </span>
                    <p
                        id="show-name-hint"
                        className="text-sm text-muted-foreground"
                    >
                        {t(
                            'When off, download pages, secret links and Drop upload pages don’t say who you are: no name, no photo. This applies to links you’ve already shared too.',
                        )}
                    </p>
                </div>
                <Switch
                    checked={showName}
                    aria-labelledby="show-name-label"
                    aria-describedby="show-name-hint"
                    onCheckedChange={(checked) =>
                        saveSetting(
                            settings,
                            'show_name_on_transfers',
                            checked,
                            {
                                title: t('Privacy saved'),
                                description: checked
                                    ? t('People see your name and photo again.')
                                    : t(
                                          'People no longer see your name or photo.',
                                      ),
                            },
                        )
                    }
                />
            </div>
            <div className="flex items-center gap-3 rounded-lg bg-muted px-4 py-3">
                {showName ? (
                    <Avatar
                        name={user.name}
                        url={user.avatar_url}
                        className="size-9"
                    />
                ) : (
                    <span
                        aria-hidden="true"
                        className="inline-flex size-9 shrink-0 items-center justify-center rounded-full border border-dashed border-input text-muted-foreground"
                    >
                        <HugeiconsIcon icon={AnonymousIcon} size={18} />
                    </span>
                )}
                <div className="flex flex-col gap-0.5" aria-live="polite">
                    <span className="text-xs text-muted-foreground">
                        {t('What people see')}
                    </span>
                    <span className="text-sm font-semibold">
                        {showName
                            ? t('Sent by :name', { name: user.name })
                            : t('No name or photo, only what you share')}
                    </span>
                </div>
            </div>
        </section>
    );
}

const notificationSwitches = () =>
    [
        {
            key: 'notify_transfer_expiring',
            id: 'notify-expiry',
            label: t('Transfer about to expire'),
            hint: t(
                '24 hours before one of your transfers expires, so you still have time to extend it.',
            ),
            enabled: t('We’ll email you 24 hours before a transfer expires.'),
            disabled: t('You won’t get an email before a transfer expires.'),
        },
        {
            key: 'notify_transfer_downloaded',
            id: 'notify-download',
            label: t('Transfer downloaded'),
            hint: t(
                'The first time someone downloads your transfer, whether a single file or all of it. Once per transfer.',
            ),
            enabled: t(
                'We’ll email you the first time someone downloads a transfer.',
            ),
            disabled: t(
                'You won’t get an email when a transfer is downloaded.',
            ),
        },
        {
            key: 'notify_drop_received',
            id: 'notify-drop',
            label: t('Files received through a Drop'),
            hint: t('When someone sends you files through one of your Drops.'),
            enabled: t(
                'We’ll email you when someone sends you files through a Drop.',
            ),
            disabled: t(
                'You won’t get an email when files arrive through a Drop.',
            ),
        },
    ] as const;

function Notifications({
    user,
    settings,
}: {
    user: User;
    settings: AccountSettings;
}) {
    return (
        <section
            aria-labelledby="notifications-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-col gap-1.5">
                <h2 id="notifications-title" className="text-xl">
                    {t('Notifications')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('Emails about your transfers, sent to :email.', {
                        email: user.email,
                    })}
                </p>
            </div>
            <ul className="divide-y divide-slate-100 border-t border-slate-100">
                {notificationSwitches().map((option) => (
                    <li
                        key={option.key}
                        className="flex items-start justify-between gap-6 py-5"
                    >
                        <div className="flex flex-col gap-1">
                            <span
                                id={`${option.id}-label`}
                                className="font-semibold"
                            >
                                {option.label}
                            </span>
                            <p
                                id={`${option.id}-hint`}
                                className="text-sm text-muted-foreground"
                            >
                                {option.hint}
                            </p>
                        </div>
                        <Switch
                            checked={settings[option.key]}
                            aria-labelledby={`${option.id}-label`}
                            aria-describedby={`${option.id}-hint`}
                            onCheckedChange={(checked) =>
                                saveSetting(settings, option.key, checked, {
                                    title: t('Notifications saved'),
                                    description: checked
                                        ? option.enabled
                                        : option.disabled,
                                })
                            }
                        />
                    </li>
                ))}
            </ul>
        </section>
    );
}

function saveSetting(
    settings: AccountSettings,
    key: keyof AccountSettings,
    value: boolean,
    saved: { title: string; description: string },
) {
    router.put(
        updateSettings.url(),
        { [key]: value },
        {
            preserveScroll: true,
            optimistic: () => ({ settings: { ...settings, [key]: value } }),
            onSuccess: () => toast.add(saved),
        },
    );
}

function Passkeys({ passkeys }: { passkeys: Passkey[] }) {
    const passkeyForm = useRef<HTMLFormElement>(null);
    const [name, setName] = useState('');
    const { register, isLoading, isSupported } = usePasskeyRegister({
        routes: { options: registrationOptions.url(), submit: store.url() },
        onSuccess: () => {
            setName('');
            toast.add({
                title: t('Passkey added'),
                description: t('You can now use it to sign in.'),
            });
            router.reload();
        },
        onError: (error) => {
            if (error.message === 'Password confirmation required.') {
                router.visit(confirmPassword());
                return;
            }
            const expired = sessionExpired(error.message);
            toast.add({
                id: 'passkey-error',
                type: 'error',
                title: t('Passkey not added'),
                description: expired
                    ? t('Your session expired. Reload this page and try again.')
                    : error.message,
                timeout: 0,
                priority: 'high',
                actionProps: {
                    children: expired ? t('Reload page') : t('Try again'),
                    onClick: () => {
                        toast.close('passkey-error');
                        if (expired) {
                            window.location.reload();
                        } else {
                            passkeyForm.current?.requestSubmit();
                        }
                    },
                },
            });
        },
    });

    return (
        <section
            aria-labelledby="passkeys-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-col gap-1.5">
                <h2 id="passkeys-title" className="text-xl">
                    {t('Passkeys')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Sign in with your fingerprint, face, or device lock. Your password stays available. Give each key a name you’ll recognize, such as “Work MacBook”.',
                    )}
                </p>
            </div>
            <form
                ref={passkeyForm}
                id="passkey-form"
                className="flex flex-col gap-3 sm:flex-row sm:items-end"
                onSubmit={(event) => {
                    event.preventDefault();
                    void register(name.trim());
                }}
            >
                <div className="flex flex-1 flex-col gap-2">
                    <label
                        htmlFor="passkey-name"
                        className="text-sm font-semibold"
                    >
                        {t('Passkey name')}
                    </label>
                    <input
                        id="passkey-name"
                        value={name}
                        onChange={(event) => setName(event.target.value)}
                        placeholder={t('Work MacBook')}
                        required
                        maxLength={255}
                        disabled={isLoading}
                    />
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={isLoading || !isSupported || !name.trim()}
                >
                    {isLoading
                        ? t('Waiting for your device…')
                        : t('Add passkey')}
                </Button>
            </form>
            {!isSupported && (
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Passkeys aren’t supported in this browser. You can still sign in with your password.',
                    )}
                </p>
            )}
            {passkeys.length === 0 ? (
                <p className="border-t py-6 text-center text-muted-foreground">
                    {t('You haven’t added any passkeys yet.')}
                </p>
            ) : (
                <ul className="divide-y divide-slate-100 border-t border-slate-100">
                    {passkeys.map((passkey) => (
                        <li
                            key={passkey.id}
                            className="flex items-center gap-4 py-5"
                        >
                            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent text-primary">
                                <HugeiconsIcon
                                    icon={Key01Icon}
                                    size={20}
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="flex min-w-0 flex-1 flex-col">
                                <strong className="wrap-anywhere">
                                    {passkey.name}
                                </strong>
                                <p className="text-sm text-muted-foreground">
                                    {t('Added :date', {
                                        date: date(passkey.created_at),
                                    })}{' '}
                                    ·{' '}
                                    {passkey.last_used_at
                                        ? t('Last used :date', {
                                              date: date(passkey.last_used_at),
                                          })
                                        : t('Not used yet')}
                                </p>
                            </div>
                            <Form
                                action={destroy(passkey.id)}
                                options={{ preserveScroll: true }}
                                onSuccess={(page) => {
                                    if (
                                        page.props.status !== 'passkey-deleted'
                                    ) {
                                        return;
                                    }

                                    toast.add({
                                        title: t('Passkey removed'),
                                        description: t(
                                            '“:name” can no longer sign you in.',
                                            { name: passkey.name },
                                        ),
                                    });
                                }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="sm"
                                        disabled={processing || isLoading}
                                        aria-label={t('Remove :name', {
                                            name: passkey.name,
                                        })}
                                    >
                                        {processing
                                            ? t('Removing…')
                                            : t('Remove')}
                                    </Button>
                                )}
                            </Form>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

const cliInstallCommand = 'npm install -g @filemax/cli';

function CommandLine() {
    const [copied, setCopied] = useState(false);
    const [error, setError] = useState('');

    async function copy() {
        try {
            await navigator.clipboard.writeText(cliInstallCommand);
            setCopied(true);
            setError('');
        } catch {
            setError(
                t(
                    'Copy is unavailable. Select the command and copy it manually.',
                ),
            );
        }
    }

    return (
        <section
            id="cli"
            aria-labelledby="cli-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-col gap-1.5">
                <div className="flex flex-wrap items-center gap-3">
                    <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent text-primary">
                        <HugeiconsIcon
                            icon={CommandLineIcon}
                            size={20}
                            aria-hidden="true"
                        />
                    </span>
                    <h2 id="cli-title" className="text-xl">
                        {t('Filemax in your terminal')}
                    </h2>
                    <NewBadge />
                </div>
                <p className="max-w-lg text-sm text-muted-foreground">
                    {t(
                        'The Filemax CLI sends files and whole folders, lists your transfers and what you’ve received, sets up Drops and your Drop link, and creates Secrets, all from the command line.',
                    )}
                </p>
            </div>
            <div className="flex flex-col gap-2">
                <span id="cli-install-label" className="text-sm font-semibold">
                    {t('Install')}
                </span>
                <div className="flex flex-wrap gap-2 md:flex-nowrap">
                    <pre
                        aria-labelledby="cli-install-label"
                        className="m-0 min-w-0 flex-1 rounded-lg bg-slate-900 px-4 py-3 font-mono text-[13px] leading-relaxed wrap-anywhere whitespace-pre-wrap text-slate-100"
                    >
                        <span
                            aria-hidden="true"
                            className="text-slate-400 select-none"
                        >
                            ${' '}
                        </span>
                        {cliInstallCommand}
                    </pre>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={copy}
                        className="w-full md:w-auto"
                    >
                        <HugeiconsIcon
                            key={copied ? 'copied' : 'copy'}
                            icon={copied ? Tick02Icon : Copy01Icon}
                            size={18}
                            aria-hidden="true"
                            className={
                                copied
                                    ? 'transition-[opacity,scale,filter] duration-150 ease-out starting:opacity-0 starting:blur-[2px] motion-safe:starting:scale-90'
                                    : undefined
                            }
                        />
                        {copied ? t('Copied') : t('Copy')}
                    </Button>
                </div>
                <span role="status" className="sr-only">
                    {copied ? t('Install command copied to clipboard') : ''}
                </span>
                <ErrorMessage>{error}</ErrorMessage>
            </div>
            <p className="text-sm text-muted-foreground">
                {tx(
                    'Then run :command and approve it in your browser. The CLI adds its own token below, so there’s nothing to copy. Needs Node.js 22.18 or newer.',
                    {
                        command: (
                            <code className="rounded-md bg-muted px-1 font-mono text-sm whitespace-nowrap text-foreground">
                                filemax login
                            </code>
                        ),
                    },
                )}{' '}
                <a
                    href="https://github.com/filippofortino/filemax-cli#readme"
                    target="_blank"
                    rel="noopener"
                    className="font-semibold text-primary underline hover:text-primary/90"
                >
                    {t('All commands')}
                </a>
            </p>
        </section>
    );
}

const tokenExpiries = () =>
    [
        { value: '30', label: t('30 days') },
        { value: '90', label: t('90 days') },
        { value: '365', label: t('1 year') },
        { value: 'never', label: t('No expiry') },
    ] as const;

function isExpired(token: ApiToken): boolean {
    return (
        token.expires_at !== null && new Date(token.expires_at) <= new Date()
    );
}

function ApiTokens({ tokens }: { tokens: ApiToken[] }) {
    const { organizations } = usePage<SharedProps>().props.auth;
    const [creating, setCreating] = useState(false);
    const [expiry, setExpiry] = useState<string>('90');
    const [created, setCreated] = useState<{
        plainText: string;
        token: ApiToken | undefined;
    } | null>(null);
    const [revoking, setRevoking] = useState<ApiToken | null>(null);
    const [busy, setBusy] = useState(false);
    const expiryDays = Number(expiry);

    function openCreate() {
        setExpiry('90');
        setCreating(true);
    }

    return (
        <section
            aria-labelledby="tokens-title"
            className="flex flex-col gap-5 rounded-xl border bg-background p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex max-w-lg flex-col gap-1.5">
                    <h2 id="tokens-title" className="text-xl">
                        {t('API tokens')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Let your own scripts and tools act as you. Each token works in one organization, and you can revoke it at any time.',
                        )}{' '}
                        <a
                            href="/docs/api"
                            className="font-semibold text-primary underline hover:text-primary/90"
                        >
                            {t('API reference')}
                        </a>
                    </p>
                </div>
                {tokens.length > 0 && (
                    <Button onClick={openCreate}>
                        <HugeiconsIcon
                            icon={Add01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {t('Create token')}
                    </Button>
                )}
            </div>
            {tokens.length === 0 ? (
                <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed border-input px-6 py-12 text-center">
                    <span className="inline-flex size-12 items-center justify-center rounded-full bg-accent text-primary">
                        <HugeiconsIcon
                            icon={ApiIcon}
                            size={22}
                            aria-hidden="true"
                        />
                    </span>
                    <strong className="text-lg">{t('No tokens yet')}</strong>
                    <p className="max-w-sm text-sm text-muted-foreground">
                        {t(
                            'Create one to connect Filemax to your own scripts and tools. The CLI doesn’t need one: it signs in from the browser.',
                        )}
                    </p>
                    <Button className="mt-2" onClick={openCreate}>
                        <HugeiconsIcon
                            icon={Add01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {t('Create token')}
                    </Button>
                </div>
            ) : (
                <ul className="divide-y divide-slate-100 border-t border-slate-100">
                    {tokens.map((token) => {
                        const expired = isExpired(token);
                        return (
                            <li
                                key={token.id}
                                className="flex items-center gap-4 py-5"
                            >
                                <span
                                    className={cn(
                                        'inline-flex size-10 shrink-0 items-center justify-center rounded-lg',
                                        expired
                                            ? 'bg-muted text-muted-foreground'
                                            : 'bg-accent text-primary',
                                    )}
                                >
                                    <HugeiconsIcon
                                        icon={expired ? Clock01Icon : ApiIcon}
                                        size={20}
                                        aria-hidden="true"
                                    />
                                </span>
                                <div className="flex min-w-0 flex-1 flex-col gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="wrap-anywhere">
                                            {token.name}
                                        </strong>
                                        {token.access === 'full' ? (
                                            <span className="inline-flex items-center rounded-full bg-accent px-2.5 py-0.5 text-xs font-semibold text-primary">
                                                {t('Full access')}
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                                {t('Read only')}
                                            </span>
                                        )}
                                        {expired && (
                                            <span className="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
                                                {t('Expired')}
                                            </span>
                                        )}
                                        {created?.token?.id === token.id && (
                                            <NewBadge>
                                                {t('Just created')}
                                            </NewBadge>
                                        )}
                                    </div>
                                    <p className="flex flex-wrap items-center gap-x-1.5 text-sm text-muted-foreground">
                                        <span className="inline-flex items-center gap-1.5 font-medium text-slate-700">
                                            <OrganizationMark
                                                name={token.organization.name}
                                                logoUrl={
                                                    token.organization.logo_url
                                                }
                                                personal={
                                                    token.organization.personal
                                                }
                                                className="size-4 rounded text-[9px]"
                                            />
                                            {token.organization.name}
                                        </span>
                                        <span aria-hidden="true">·</span>
                                        <span>
                                            {token.last_used_at
                                                ? t('Last used :date', {
                                                      date: relativeDay(
                                                          token.last_used_at,
                                                      ),
                                                  })
                                                : expired
                                                  ? t('Never used')
                                                  : t('Not used yet')}
                                        </span>
                                        <span aria-hidden="true">·</span>
                                        <span>
                                            {token.expires_at === null
                                                ? t('No expiry')
                                                : expired
                                                  ? t('Expired :date', {
                                                        date: date(
                                                            token.expires_at,
                                                        ),
                                                    })
                                                  : t('Expires :date', {
                                                        date: date(
                                                            token.expires_at,
                                                        ),
                                                    })}
                                        </span>
                                    </p>
                                </div>
                                {expired ? (
                                    <Form
                                        action={destroyToken(token.id)}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                variant="outline"
                                                size="sm"
                                                disabled={processing}
                                                aria-label={t('Remove :name', {
                                                    name: token.name,
                                                })}
                                            >
                                                {processing
                                                    ? t('Removing…')
                                                    : t('Remove')}
                                            </Button>
                                        )}
                                    </Form>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={t('Revoke :name', {
                                            name: token.name,
                                        })}
                                        onClick={() => setRevoking(token)}
                                    >
                                        {t('Revoke')}
                                    </Button>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            <Dialog open={creating} onOpenChange={setCreating}>
                <DialogContent className="max-h-[calc(100dvh-2rem)] max-w-xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{t('Create an API token')}</DialogTitle>
                        <DialogDescription>
                            {t(
                                'The token can do what you can do in the organization you pick, and nothing outside it.',
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        action={storeToken()}
                        options={{ preserveScroll: true }}
                        className="flex flex-col gap-5"
                        onSuccess={(page) => {
                            const flashed = page.flash.token;
                            if (!flashed) return;
                            setCreating(false);
                            setCreated({
                                plainText: flashed.plain_text,
                                token: (page.props.tokens as ApiToken[]).find(
                                    (token) => token.id === flashed.id,
                                ),
                            });
                        }}
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="flex flex-col gap-2">
                                        <label
                                            className="text-sm font-semibold"
                                            htmlFor="token-name"
                                        >
                                            {t('Name')}
                                        </label>
                                        <input
                                            id="token-name"
                                            name="name"
                                            placeholder={t('Deploy script')}
                                            required
                                            maxLength={100}
                                            aria-invalid={!!errors.name}
                                            aria-describedby="token-name-hint"
                                        />
                                        <p
                                            id="token-name-hint"
                                            className="text-sm text-muted-foreground"
                                        >
                                            {t(
                                                'So you can tell your tokens apart.',
                                            )}
                                        </p>
                                        <ErrorMessage>
                                            {errors.name}
                                        </ErrorMessage>
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <label
                                            className="text-sm font-semibold"
                                            htmlFor="token-organization"
                                        >
                                            {t('Organization')}
                                        </label>
                                        <select
                                            id="token-organization"
                                            name="organization_id"
                                            defaultValue={
                                                organizations.find(
                                                    (organization) =>
                                                        organization.current,
                                                )?.id
                                            }
                                            aria-invalid={
                                                !!errors.organization_id
                                            }
                                            aria-describedby="token-organization-hint"
                                        >
                                            {organizations.map(
                                                (organization) => (
                                                    <option
                                                        key={organization.id}
                                                        value={organization.id}
                                                    >
                                                        {organization.name}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                        <p
                                            id="token-organization-hint"
                                            className="text-sm text-muted-foreground"
                                        >
                                            {t(
                                                'Where its transfers and Drops live.',
                                            )}
                                        </p>
                                        <ErrorMessage>
                                            {errors.organization_id}
                                        </ErrorMessage>
                                    </div>
                                </div>
                                <fieldset>
                                    <legend className="mb-2.5 text-sm font-semibold">
                                        {t('Access')}
                                    </legend>
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {(
                                            [
                                                [
                                                    'read',
                                                    t('Read only'),
                                                    t(
                                                        'Lists and downloads. Can’t send, change or delete anything.',
                                                    ),
                                                ],
                                                [
                                                    'full',
                                                    t('Full access'),
                                                    t(
                                                        'Also uploads, shares, extends and deletes.',
                                                    ),
                                                ],
                                            ] as const
                                        ).map(([value, label, hint]) => (
                                            <label
                                                key={value}
                                                className="flex cursor-pointer flex-col gap-1 rounded-lg border border-input p-4 has-checked:border-primary has-checked:bg-primary/5 has-checked:ring-1 has-checked:ring-primary has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary"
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
                                <fieldset className="flex flex-col gap-2.5">
                                    <legend className="mb-2.5 text-sm font-semibold">
                                        {t('Expires')}
                                    </legend>
                                    <div className="flex flex-wrap gap-2">
                                        {tokenExpiries().map((option) => (
                                            <RadioPill
                                                key={option.value}
                                                name="expires_in_days"
                                                value={option.value}
                                                checked={
                                                    expiry === option.value
                                                }
                                                onChange={() =>
                                                    setExpiry(option.value)
                                                }
                                            >
                                                {option.label}
                                            </RadioPill>
                                        ))}
                                    </div>
                                    <p
                                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground"
                                        aria-live="polite"
                                    >
                                        <HugeiconsIcon
                                            icon={Calendar01Icon}
                                            size={16}
                                            aria-hidden="true"
                                        />
                                        {expiry === 'never'
                                            ? t(
                                                  'Never expires. Revoke it when you stop using it.',
                                              )
                                            : t('Expires on :date.', {
                                                  date: date(
                                                      new Date(
                                                          Date.now() +
                                                              expiryDays *
                                                                  86_400_000,
                                                      ).toISOString(),
                                                  ),
                                              })}
                                    </p>
                                    <ErrorMessage>
                                        {errors.expires_in_days}
                                    </ErrorMessage>
                                </fieldset>
                                <DialogFooter>
                                    <DialogClose
                                        disabled={processing}
                                        render={<Button variant="outline" />}
                                    >
                                        {t('Cancel')}
                                    </DialogClose>
                                    <Button type="submit" disabled={processing}>
                                        {processing
                                            ? t('Creating…')
                                            : t('Create token')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={created !== null}
                disablePointerDismissal
                onOpenChange={(open) => {
                    if (!open) setCreated(null);
                }}
            >
                <DialogContent className="max-w-xl" showCloseButton={false}>
                    <DialogHeader>
                        <DialogTitle>{t('Your token is ready')}</DialogTitle>
                        {created?.token && (
                            <DialogDescription>
                                {created.token.name} ·{' '}
                                {created.token.organization.name} ·{' '}
                                {created.token.access === 'full'
                                    ? t('Full access')
                                    : t('Read only')}{' '}
                                ·{' '}
                                {created.token.expires_at
                                    ? t('expires :date', {
                                          date: date(created.token.expires_at),
                                      })
                                    : t('no expiry')}
                            </DialogDescription>
                        )}
                    </DialogHeader>
                    <div className="flex flex-col gap-1.5 rounded-lg border border-primary/20 bg-primary/5 px-4 py-3 text-slate-700">
                        <strong className="inline-flex items-center gap-2">
                            <HugeiconsIcon
                                icon={EncryptIcon}
                                size={16}
                                aria-hidden="true"
                            />
                            {t('Copy it now')}
                        </strong>
                        <p className="text-sm">
                            {t(
                                'Filemax only keeps a fingerprint of the token, so this is the only time you’ll see it. Lost it? Revoke it and create a new one.',
                            )}
                        </p>
                    </div>
                    {created && (
                        <CopyLink noun="token" url={created.plainText} />
                    )}
                    {created && (
                        <div className="flex min-w-0 flex-col gap-2">
                            <span className="text-sm font-semibold">
                                {t('Try it')}
                            </span>
                            <pre className="m-0 overflow-x-auto rounded-lg bg-slate-900 px-4 py-3 font-mono text-[13px] leading-relaxed text-slate-100">
                                {`curl ${window.location.origin}/api/v1/user \\\n  -H "Authorization: Bearer ${created.plainText}"`}
                            </pre>
                            <p className="text-sm text-muted-foreground">
                                {tx('Everything else is in the :link.', {
                                    link: (
                                        <a
                                            href="/docs/api"
                                            target="_blank"
                                            rel="noopener"
                                            className="font-semibold text-primary underline hover:text-primary/90"
                                        >
                                            {t('API reference')}
                                        </a>
                                    ),
                                })}
                            </p>
                        </div>
                    )}
                    <DialogFooter>
                        <Button onClick={() => setCreated(null)}>
                            {t('Done')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={revoking !== null}
                onOpenChange={(open) => {
                    if (!open && !busy) setRevoking(null);
                }}
            >
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {t('Revoke “:name”?', {
                                name: revoking?.name ?? '',
                            })}
                        </DialogTitle>
                        <DialogDescription>
                            {t(
                                'Anything using it stops working right away: the command line, scripts, other tools. This can’t be undone.',
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <DialogClose
                            disabled={busy}
                            render={<Button variant="outline" />}
                        >
                            {t('Keep it')}
                        </DialogClose>
                        <Button
                            variant="destructive"
                            disabled={busy}
                            onClick={() => {
                                if (!revoking) return;
                                router.delete(destroyToken.url(revoking.id), {
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => {
                                        setBusy(false);
                                        setRevoking(null);
                                    },
                                });
                            }}
                        >
                            <HugeiconsIcon
                                icon={Delete02Icon}
                                size={16}
                                aria-hidden="true"
                            />
                            {busy ? t('Revoking…') : t('Revoke token')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
