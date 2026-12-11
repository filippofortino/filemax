import {
    Add01Icon,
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
import { date, passwordHint, relativeDay } from '@/lib/format';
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
    { id: 'profile', label: 'Profile', icon: UserIcon, href: profileSettings },
    {
        id: 'notifications',
        label: 'Notifications',
        icon: Notification01Icon,
        href: notificationSettings,
    },
    {
        id: 'storage',
        label: 'Storage',
        icon: Database02Icon,
        href: storageSettings,
    },
    {
        id: 'security',
        label: 'Security',
        icon: LockKeyIcon,
        href: securitySettings,
    },
    {
        id: 'tokens',
        label: 'API tokens',
        icon: CodeXmlIcon,
        href: tokenSettings,
    },
    {
        id: 'activity',
        label: 'Activity',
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
            <Head title={`${current.label} · Settings`} />
            <main className="flex-1 bg-muted">
                <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 px-5 py-12 sm:px-8">
                    <div className="flex flex-col gap-2">
                        <h1>Settings</h1>
                        <p className="text-muted-foreground">
                            Your profile, privacy, notifications, storage,
                            password, and the devices you sign in with.
                        </p>
                    </div>
                    <div className="flex flex-col gap-6 md:flex-row md:items-start md:gap-10">
                        <nav
                            ref={nav}
                            aria-label="Settings"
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
                                    {section.label}
                                </Link>
                            ))}
                        </nav>
                        <div className="flex min-w-0 flex-1 flex-col gap-6">
                            {props.section === 'profile' && auth.user && (
                                <>
                                    <Profile user={auth.user} />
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
                    Password
                </h2>
                <p className="text-sm text-muted-foreground">
                    Used when you sign in without a passkey.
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
                        title: 'Password updated',
                        description: 'You’re signed out everywhere else.',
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
                                    Current password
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
                                    New password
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
                                    Repeat new password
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
                            {passwordHint(passwordRequirements)} Changing it
                            keeps your passkeys and signs you out everywhere
                            else.
                        </p>
                        <Button
                            type="submit"
                            className="self-start"
                            disabled={processing}
                        >
                            {processing ? 'Updating…' : 'Update password'}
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
                    Profile
                </h2>
                <p className="text-sm text-muted-foreground">
                    This is the name and picture people see on the transfers you
                    send.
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
                            toast.add({ title: 'Profile saved' });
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
                                Upload photo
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
                                Remove
                            </Button>
                        </div>
                        <p
                            id="avatar-requirements"
                            className="text-sm text-muted-foreground"
                        >
                            JPG or PNG, up to 5 MB and 200–4096 px per side.
                            Without one we use your initials.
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
                            Full name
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
                            Email{' '}
                            <span className="font-normal text-muted-foreground">
                                (cannot be changed)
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
                    {profile.processing ? 'Saving…' : 'Save profile'}
                </Button>
            </form>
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
                    Privacy
                </h2>
                <p className="text-sm text-muted-foreground">
                    Choose what people see about you on the transfers, secrets
                    and Drops you share.
                </p>
            </div>
            <div className="flex items-start justify-between gap-6">
                <div className="flex flex-col gap-1">
                    <span id="show-name-label" className="font-semibold">
                        Show my name and photo
                    </span>
                    <p
                        id="show-name-hint"
                        className="text-sm text-muted-foreground"
                    >
                        When off, download pages, secret links and Drop upload
                        pages don’t say who you are: no name, no photo. This
                        applies to links you’ve already shared too.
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
                                title: 'Privacy saved',
                                description: checked
                                    ? 'People see your name and photo again.'
                                    : 'People no longer see your name or photo.',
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
                        What people see
                    </span>
                    <span className="text-sm font-semibold">
                        {showName
                            ? `Sent by ${user.name}`
                            : 'No name or photo, only what you share'}
                    </span>
                </div>
            </div>
        </section>
    );
}

const notificationSwitches = [
    {
        key: 'notify_transfer_expiring',
        id: 'notify-expiry',
        label: 'Transfer about to expire',
        hint: '24 hours before one of your transfers expires, so you still have time to extend it.',
        enabled: 'We’ll email you 24 hours before a transfer expires.',
        disabled: 'You won’t get an email before a transfer expires.',
    },
    {
        key: 'notify_transfer_downloaded',
        id: 'notify-download',
        label: 'Transfer downloaded',
        hint: 'The first time someone downloads your transfer, whether a single file or all of it. Once per transfer.',
        enabled: 'We’ll email you the first time someone downloads a transfer.',
        disabled: 'You won’t get an email when a transfer is downloaded.',
    },
    {
        key: 'notify_drop_received',
        id: 'notify-drop',
        label: 'Files received through a Drop',
        hint: 'When someone sends you files through one of your Drops.',
        enabled: 'We’ll email you when someone sends you files through a Drop.',
        disabled: 'You won’t get an email when files arrive through a Drop.',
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
                    Notifications
                </h2>
                <p className="text-sm text-muted-foreground">
                    Emails about your transfers, sent to {user.email}.
                </p>
            </div>
            <ul className="divide-y divide-slate-100 border-t border-slate-100">
                {notificationSwitches.map((option) => (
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
                                    title: 'Notifications saved',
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
                title: 'Passkey added',
                description: 'You can now use it to sign in.',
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
                title: 'Passkey not added',
                description: expired
                    ? 'Your session expired. Reload this page and try again.'
                    : error.message,
                timeout: 0,
                priority: 'high',
                actionProps: {
                    children: expired ? 'Reload page' : 'Try again',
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
                    Passkeys
                </h2>
                <p className="text-sm text-muted-foreground">
                    Sign in with your fingerprint, face, or device lock. Your
                    password stays available. Give each key a name you’ll
                    recognize, such as “Work MacBook”.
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
                        Passkey name
                    </label>
                    <input
                        id="passkey-name"
                        value={name}
                        onChange={(event) => setName(event.target.value)}
                        placeholder="Work MacBook"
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
                    {isLoading ? 'Waiting for your device…' : 'Add passkey'}
                </Button>
            </form>
            {!isSupported && (
                <p className="text-sm text-muted-foreground">
                    Passkeys aren’t supported in this browser. You can still
                    sign in with your password.
                </p>
            )}
            {passkeys.length === 0 ? (
                <p className="border-t py-6 text-center text-muted-foreground">
                    You haven’t added any passkeys yet.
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
                                    Added {date(passkey.created_at)} ·{' '}
                                    {passkey.last_used_at
                                        ? `Last used ${date(passkey.last_used_at)}`
                                        : 'Not used yet'}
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
                                        title: 'Passkey removed',
                                        description: `“${passkey.name}” can no longer sign you in.`,
                                    });
                                }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="sm"
                                        disabled={processing || isLoading}
                                        aria-label={`Remove ${passkey.name}`}
                                    >
                                        {processing ? 'Removing…' : 'Remove'}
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
                'Copy is unavailable. Select the command and copy it manually.',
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
                        Filemax in your terminal
                    </h2>
                    <NewBadge />
                </div>
                <p className="max-w-lg text-sm text-muted-foreground">
                    The Filemax CLI sends files and whole folders, lists your
                    transfers and what you’ve received, sets up Drops and your
                    Drop link, and creates Secrets, all from the command line.
                </p>
            </div>
            <div className="flex flex-col gap-2">
                <span id="cli-install-label" className="text-sm font-semibold">
                    Install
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
                        {copied ? 'Copied' : 'Copy'}
                    </Button>
                </div>
                <span role="status" className="sr-only">
                    {copied ? 'Install command copied to clipboard' : ''}
                </span>
                <ErrorMessage>{error}</ErrorMessage>
            </div>
            <p className="text-sm text-muted-foreground">
                Then run{' '}
                <code className="rounded-md bg-muted px-1 font-mono text-sm whitespace-nowrap text-foreground">
                    filemax login
                </code>{' '}
                and approve it in your browser. The CLI adds its own token
                below, so there’s nothing to copy. Needs Node.js 22.18 or newer.{' '}
                <a
                    href="https://github.com/filippofortino/filemax-cli#readme"
                    target="_blank"
                    rel="noopener"
                    className="font-semibold text-primary underline hover:text-primary/90"
                >
                    All commands
                </a>
            </p>
        </section>
    );
}

const tokenExpiries = [
    { value: '30', label: '30 days' },
    { value: '90', label: '90 days' },
    { value: '365', label: '1 year' },
    { value: 'never', label: 'No expiry' },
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
                        API tokens
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Let your own scripts and tools act as you. Each token
                        works in one organization, and you can revoke it at any
                        time.{' '}
                        <a
                            href="/docs/api"
                            className="font-semibold text-primary underline hover:text-primary/90"
                        >
                            API reference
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
                        Create token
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
                    <strong className="text-lg">No tokens yet</strong>
                    <p className="max-w-sm text-sm text-muted-foreground">
                        Create one to connect Filemax to your own scripts and
                        tools. The CLI doesn’t need one: it signs in from the
                        browser.
                    </p>
                    <Button className="mt-2" onClick={openCreate}>
                        <HugeiconsIcon
                            icon={Add01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        Create token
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
                                                Full access
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                                Read only
                                            </span>
                                        )}
                                        {expired && (
                                            <span className="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
                                                Expired
                                            </span>
                                        )}
                                        {created?.token?.id === token.id && (
                                            <NewBadge>Just created</NewBadge>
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
                                                ? `Last used ${relativeDay(token.last_used_at)}`
                                                : expired
                                                  ? 'Never used'
                                                  : 'Not used yet'}
                                        </span>
                                        <span aria-hidden="true">·</span>
                                        <span>
                                            {token.expires_at === null
                                                ? 'No expiry'
                                                : `${expired ? 'Expired' : 'Expires'} ${date(token.expires_at)}`}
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
                                                aria-label={`Remove ${token.name}`}
                                            >
                                                {processing
                                                    ? 'Removing…'
                                                    : 'Remove'}
                                            </Button>
                                        )}
                                    </Form>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Revoke ${token.name}`}
                                        onClick={() => setRevoking(token)}
                                    >
                                        Revoke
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
                        <DialogTitle>Create an API token</DialogTitle>
                        <DialogDescription>
                            The token can do what you can do in the organization
                            you pick, and nothing outside it.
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
                                            Name
                                        </label>
                                        <input
                                            id="token-name"
                                            name="name"
                                            placeholder="Deploy script"
                                            required
                                            maxLength={100}
                                            aria-invalid={!!errors.name}
                                            aria-describedby="token-name-hint"
                                        />
                                        <p
                                            id="token-name-hint"
                                            className="text-sm text-muted-foreground"
                                        >
                                            So you can tell your tokens apart.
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
                                            Organization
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
                                            Where its transfers and Drops live.
                                        </p>
                                        <ErrorMessage>
                                            {errors.organization_id}
                                        </ErrorMessage>
                                    </div>
                                </div>
                                <fieldset>
                                    <legend className="mb-2.5 text-sm font-semibold">
                                        Access
                                    </legend>
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {(
                                            [
                                                [
                                                    'read',
                                                    'Read only',
                                                    'Lists and downloads. Can’t send, change or delete anything.',
                                                ],
                                                [
                                                    'full',
                                                    'Full access',
                                                    'Also uploads, shares, extends and deletes.',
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
                                        Expires
                                    </legend>
                                    <div className="flex flex-wrap gap-2">
                                        {tokenExpiries.map((option) => (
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
                                            ? 'Never expires. Revoke it when you stop using it.'
                                            : `Expires on ${date(new Date(Date.now() + expiryDays * 86_400_000).toISOString())}.`}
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
                                        Cancel
                                    </DialogClose>
                                    <Button type="submit" disabled={processing}>
                                        {processing
                                            ? 'Creating…'
                                            : 'Create token'}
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
                        <DialogTitle>Your token is ready</DialogTitle>
                        {created?.token && (
                            <DialogDescription>
                                {created.token.name} ·{' '}
                                {created.token.organization.name} ·{' '}
                                {created.token.access === 'full'
                                    ? 'Full access'
                                    : 'Read only'}{' '}
                                ·{' '}
                                {created.token.expires_at
                                    ? `expires ${date(created.token.expires_at)}`
                                    : 'no expiry'}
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
                            Copy it now
                        </strong>
                        <p className="text-sm">
                            Filemax only keeps a fingerprint of the token, so
                            this is the only time you’ll see it. Lost it? Revoke
                            it and create a new one.
                        </p>
                    </div>
                    {created && (
                        <CopyLink noun="token" url={created.plainText} />
                    )}
                    {created && (
                        <div className="flex min-w-0 flex-col gap-2">
                            <span className="text-sm font-semibold">
                                Try it
                            </span>
                            <pre className="m-0 overflow-x-auto rounded-lg bg-slate-900 px-4 py-3 font-mono text-[13px] leading-relaxed text-slate-100">
                                {`curl ${window.location.origin}/api/v1/user \\\n  -H "Authorization: Bearer ${created.plainText}"`}
                            </pre>
                            <p className="text-sm text-muted-foreground">
                                Everything else is in the{' '}
                                <a
                                    href="/docs/api"
                                    target="_blank"
                                    rel="noopener"
                                    className="font-semibold text-primary underline hover:text-primary/90"
                                >
                                    API reference
                                </a>
                                .
                            </p>
                        </div>
                    )}
                    <DialogFooter>
                        <Button onClick={() => setCreated(null)}>Done</Button>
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
                        <DialogTitle>Revoke “{revoking?.name}”?</DialogTitle>
                        <DialogDescription>
                            Anything using it stops working right away: the
                            command line, scripts, other tools. This can’t be
                            undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <DialogClose
                            disabled={busy}
                            render={<Button variant="outline" />}
                        >
                            Keep it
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
                            {busy ? 'Revoking…' : 'Revoke token'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
