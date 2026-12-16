import { Alert02Icon, Tick02Icon } from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { router, useForm, useHttp } from '@inertiajs/react';
import {
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
    type FormEvent,
} from 'react';
import {
    ExtensionsField,
    FileTypeFields,
    SizeField,
    useDropRules,
} from '@/components/drop-fields';
import { ErrorMessage, RadioPill } from '@/components/filemax';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { date } from '@/lib/format';
import { t, tx } from '@/lib/i18n';
import type { DropLink, DropRules } from '@/lib/types';
import { cn } from '@/lib/utils';
import {
    handle as checkHandle,
    pause,
    resume,
    store,
    update,
} from '@/routes/drops/link';
import { destroy as unblock } from '@/routes/drops/link/blocked';
const keepOptions = [7, 14, 30] as const;
const subscribeNothing = () => () => {};

export type DropLinkValues = DropRules & {
    handle: string;
    organization_id: string;
    title: string;
    instructions: string | null;
    keep_days: number;
    require_email_code: boolean;
    daily_limit: number;
    sender_daily_limit: number;
    notify_each_upload: boolean;
};

type HandleCheck = {
    // "unchecked" is the browser's own: the check failed, and the server checks again on save.
    status:
        | 'invalid'
        | 'reserved'
        | 'taken'
        | 'current'
        | 'available'
        | 'unchecked';
    message: string;
    suggestions: string[];
};

/** "Pause" with its confirm dialog. It never submits a surrounding form. */
export function PauseLinkButton({
    displayUrl,
    children,
}: {
    displayUrl: string;
    children: string;
}) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger render={<Button type="button" variant="outline" />}>
                {children}
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Pause your Drop link?')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'People who open :address will see it isn’t accepting files. Uploads already started may finish. Turn it back on any time: the link and your settings stay the same.',
                            { address: displayUrl },
                        )}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose
                        render={<Button type="button" variant="outline" />}
                    >
                        {t('Keep open')}
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={busy}
                        onClick={() =>
                            router.post(
                                pause.url(),
                                {},
                                {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                    onSuccess: () => setOpen(false),
                                },
                            )
                        }
                    >
                        {t('Pause link')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function ResumeLinkButton() {
    const [busy, setBusy] = useState(false);
    return (
        <Button
            type="button"
            disabled={busy}
            onClick={() =>
                router.delete(resume.url(), {
                    preserveScroll: true,
                    preserveState: true,
                    onStart: () => setBusy(true),
                    onFinish: () => setBusy(false),
                })
            }
        >
            {t('Turn back on')}
        </Button>
    );
}

/** The turn on form, and with a link the settings form with its status row and blocked senders. */
export function DropLinkForm({
    initial,
    organizations,
    dropDomain,
    link,
}: {
    initial: DropLinkValues;
    organizations: { id: string; name: string }[];
    dropDomain: string;
    link?: DropLink;
}) {
    const form = useForm({
        handle: initial.handle,
        organization_id: initial.organization_id,
        title: initial.title,
        instructions: initial.instructions ?? '',
        keep_days: initial.keep_days,
        require_email_code: initial.require_email_code,
        daily_limit: String(initial.daily_limit),
        sender_daily_limit: String(initial.sender_daily_limit),
        notify_each_upload: initial.notify_each_upload,
    });
    const restrictions = useDropRules(initial);
    const { fileError, totalError, extensionsError } = restrictions;
    const errors = form.errors as Partial<Record<string, string>>;
    const extensionsServerError = Object.entries(errors).find(([key]) =>
        key.startsWith('extensions'),
    )?.[1];
    // False while server rendering and hydrating, so the submit button waits for the browser.
    const mounted = useSyncExternalStore(
        subscribeNothing,
        () => true,
        () => false,
    );
    const maxFileInput = useRef<HTMLInputElement>(null);
    const maxTotalInput = useRef<HTMLInputElement>(null);
    const customInput = useRef<HTMLInputElement>(null);

    const handleCheck = useHttp<Record<string, never>, HandleCheck>({});
    const [checked, setChecked] = useState<
        (HandleCheck & { handle: string }) | null
    >(null);
    const handle = form.data.handle;
    const unchanged = link !== undefined && handle === link.handle;
    useEffect(() => {
        if (unchanged || handle === '') return;
        let current = true;
        const timer = setTimeout(() => {
            handleCheck
                .get(checkHandle.url({ query: { handle } }))
                // A validation error resolves with no result: keep no status rather than a broken one.
                .then((result) => result && setChecked({ ...result, handle }))
                // A failed check doesn't lock the form; a cancelled one stays quiet.
                .catch(
                    () =>
                        current &&
                        setChecked({
                            status: 'unchecked',
                            message: t(
                                'We couldn’t check this handle. You can still save, and we’ll check it then.',
                            ),
                            suggestions: [],
                            handle,
                        }),
                );
        }, 300);
        return () => {
            current = false;
            clearTimeout(timer);
            handleCheck.cancel();
        };
        // Only the handle drives the check; the request helper is a new object every render.
    }, [handle, unchanged]);
    // A result counts only for the handle it was asked about, so a stale answer never enables saving.
    const status: HandleCheck | null = unchanged
        ? {
              status: 'current',
              message: t('This is your link now.'),
              suggestions: [],
          }
        : checked?.handle === handle
          ? checked
          : null;
    const handleOk =
        !errors.handle &&
        (status?.status === 'available' ||
            status?.status === 'current' ||
            status?.status === 'unchecked');

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        if (fileError || totalError || extensionsError) {
            (fileError
                ? maxFileInput
                : totalError
                  ? maxTotalInput
                  : customInput
            ).current?.focus();
            return;
        }
        form.transform((data) => ({
            ...data,
            instructions: data.instructions.trim() || null,
            ...restrictions.rules,
        }));
        if (link) form.put(update.url(), { preserveScroll: true });
        else form.post(store.url());
    }

    const busy = form.processing;

    return (
        <form
            noValidate
            className="flex flex-col gap-7 rounded-xl border bg-background px-5 py-7 md:p-10"
            onSubmit={submit}
        >
            <div className="flex flex-col gap-3">
                <h1>
                    {link
                        ? t('Drop link settings')
                        : t('Turn on your Drop link')}
                </h1>
                <p className="text-base text-muted-foreground">
                    {link
                        ? t(
                              'People send you files at this link any time. Changes apply straight away.',
                          )
                        : t(
                              'One address that stays open, so people can send you files whenever they need to. No account needed, and they never see your transfers or what anyone else sent.',
                          )}
                </p>
                {link && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted px-4 py-3">
                        <span className="inline-flex items-center gap-2 text-sm">
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'size-2 rounded-full',
                                    link.paused_at
                                        ? 'bg-slate-400'
                                        : 'bg-emerald-600',
                                )}
                            />
                            <strong className="font-semibold">
                                {link.paused_at ? t('Paused') : t('Open')}
                            </strong>
                            <span className="text-muted-foreground">
                                ·{' '}
                                {t(':count of :limit submissions today', {
                                    count: link.today,
                                    limit: link.daily_limit,
                                })}
                            </span>
                        </span>
                        {link.paused_at ? (
                            <ResumeLinkButton />
                        ) : (
                            <PauseLinkButton
                                displayUrl={`${dropDomain}/${link.handle}`}
                            >
                                {t('Pause link')}
                            </PauseLinkButton>
                        )}
                    </div>
                )}
            </div>

            <div className="flex flex-col gap-2">
                <label className="text-sm font-semibold" htmlFor="link-handle">
                    {t('Your link')}
                </label>
                <div className="flex h-11 min-w-0 items-stretch overflow-hidden rounded-md border border-input bg-background has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-aria-invalid:border-destructive">
                    <span
                        aria-hidden="true"
                        className="flex shrink-0 items-center border-r border-input bg-muted px-3 text-sm text-muted-foreground"
                    >
                        {dropDomain}/
                    </span>
                    <input
                        id="link-handle"
                        autoComplete="off"
                        autoCapitalize="none"
                        spellCheck={false}
                        maxLength={30}
                        className="h-full flex-1 rounded-none border-0 focus-visible:outline-none"
                        aria-invalid={
                            (status !== null || !!errors.handle) && !handleOk
                        }
                        aria-describedby="link-handle-status link-handle-note"
                        value={handle}
                        onChange={(event) => {
                            form.clearErrors('handle');
                            form.setData(
                                'handle',
                                event.target.value.toLowerCase(),
                            );
                        }}
                        disabled={busy}
                    />
                </div>
                <p
                    id="link-handle-status"
                    aria-live="polite"
                    className={cn(
                        'flex items-center gap-1.5 text-sm font-medium empty:hidden',
                        status?.status === 'unchecked' && !errors.handle
                            ? 'text-muted-foreground'
                            : handleOk
                              ? 'text-emerald-700'
                              : 'text-destructive',
                    )}
                >
                    {errors.handle ? (
                        <>
                            <HugeiconsIcon
                                icon={Alert02Icon}
                                size={16}
                                strokeWidth={2}
                                aria-hidden="true"
                            />
                            {errors.handle}
                        </>
                    ) : (
                        status && (
                            <>
                                <HugeiconsIcon
                                    icon={
                                        handleOk &&
                                        status.status !== 'unchecked'
                                            ? Tick02Icon
                                            : Alert02Icon
                                    }
                                    size={16}
                                    strokeWidth={2}
                                    aria-hidden="true"
                                    className="shrink-0"
                                />
                                {status.message}
                            </>
                        )
                    )}
                </p>
                {status && status.suggestions.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">
                            {t('Available:')}
                        </span>
                        {status.suggestions.map((suggestion) => (
                            <button
                                key={suggestion}
                                type="button"
                                className="inline-flex h-8 items-center rounded-full border border-input px-3 font-medium hover:bg-muted"
                                onClick={() => {
                                    form.clearErrors('handle');
                                    form.setData('handle', suggestion);
                                }}
                            >
                                {suggestion}
                            </button>
                        ))}
                    </div>
                )}
                <p
                    id="link-handle-note"
                    className="text-sm text-muted-foreground"
                >
                    {t(
                        '3 to 30 lowercase letters, numbers or hyphens. If you change it later, the old link keeps working for 90 days.',
                    )}
                </p>
                {link && !unchanged && handleOk && (
                    <div className="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <HugeiconsIcon
                            icon={Alert02Icon}
                            size={18}
                            aria-hidden="true"
                            className="mt-px shrink-0"
                        />
                        <p>
                            {tx(
                                'Your link changes to :new when you save. :old keeps forwarding there for 90 days, until :date, and no one else can take it until then. Update anything you’ve printed or shared.',
                                {
                                    new: (
                                        <strong className="font-semibold">
                                            {dropDomain}/{handle}
                                        </strong>
                                    ),
                                    old: (
                                        <strong className="font-semibold">
                                            {dropDomain}/{link.handle}
                                        </strong>
                                    ),
                                    date: date(
                                        new Date(
                                            Date.now() + 90 * 86_400_000,
                                        ).toISOString(),
                                    ),
                                },
                            )}
                        </p>
                    </div>
                )}
            </div>

            <div className="flex flex-col gap-2">
                <label
                    className="text-sm font-semibold"
                    htmlFor="link-organization"
                >
                    {t('Files go to')}
                </label>
                <select
                    id="link-organization"
                    aria-describedby="link-organization-note"
                    aria-invalid={!!errors.organization_id}
                    value={form.data.organization_id}
                    onChange={(event) =>
                        form.setData('organization_id', event.target.value)
                    }
                    disabled={busy}
                >
                    {organizations.map((organization) => (
                        <option key={organization.id} value={organization.id}>
                            {organization.name}
                        </option>
                    ))}
                </select>
                {errors.organization_id ? (
                    <ErrorMessage id="link-organization-note">
                        {errors.organization_id}
                    </ErrorMessage>
                ) : (
                    <p
                        id="link-organization-note"
                        className="text-sm text-muted-foreground"
                    >
                        {t(
                            'Uploads arrive in My transfers › Received in this organization, and the upload page shows its name and branding.',
                        )}
                    </p>
                )}
            </div>

            <div className="flex flex-col gap-2">
                <label className="text-sm font-semibold" htmlFor="link-title">
                    {t('Title')}
                </label>
                <input
                    id="link-title"
                    required
                    maxLength={255}
                    aria-invalid={!!errors.title}
                    aria-describedby="link-title-note"
                    value={form.data.title}
                    onChange={(event) =>
                        form.setData('title', event.target.value)
                    }
                    disabled={busy}
                />
                {errors.title ? (
                    <ErrorMessage id="link-title-note">
                        {errors.title}
                    </ErrorMessage>
                ) : (
                    <p
                        id="link-title-note"
                        className="text-sm text-muted-foreground"
                    >
                        {t('The heading of the upload page.')}
                    </p>
                )}
            </div>

            <div className="flex flex-col gap-2">
                <label
                    className="text-sm font-semibold"
                    htmlFor="link-instructions"
                >
                    {t('Instructions')}{' '}
                    <span className="font-normal text-muted-foreground">
                        {t('(optional)')}
                    </span>
                </label>
                <textarea
                    id="link-instructions"
                    rows={3}
                    maxLength={2000}
                    placeholder={t('What to send, and how to name it')}
                    aria-invalid={!!errors.instructions}
                    aria-describedby="link-instructions-note"
                    value={form.data.instructions}
                    onChange={(event) =>
                        form.setData('instructions', event.target.value)
                    }
                    disabled={busy}
                />
                {errors.instructions ? (
                    <ErrorMessage id="link-instructions-note">
                        {errors.instructions}
                    </ErrorMessage>
                ) : (
                    <p
                        id="link-instructions-note"
                        className="text-sm text-muted-foreground"
                    >
                        {t('Shown above the upload area.')}
                    </p>
                )}
            </div>

            <fieldset>
                <legend className="mb-2.5 text-sm font-semibold">
                    {t('Keep received files for')}
                </legend>
                <div className="flex flex-wrap gap-2">
                    {keepOptions.map((days) => (
                        <RadioPill
                            key={days}
                            name="keep"
                            checked={form.data.keep_days === days}
                            onChange={() => form.setData('keep_days', days)}
                            disabled={busy}
                        >
                            {t(':count days', { count: days })}
                        </RadioPill>
                    ))}
                </div>
                <p className="mt-2.5 text-sm text-muted-foreground">
                    {t(
                        'Counted from each upload. Pausing the link never deletes what you’ve received.',
                    )}
                </p>
            </fieldset>

            <section
                aria-labelledby="link-senders"
                className="flex flex-col gap-4 rounded-lg border p-5"
            >
                <h2
                    id="link-senders"
                    className="font-sans text-base font-semibold tracking-normal"
                >
                    {t('Who can send')}
                </h2>
                <div className="flex items-start justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <span
                            id="link-verify-label"
                            className="text-sm font-semibold"
                        >
                            {t('Ask senders to confirm their email')}
                        </span>
                        <span
                            id="link-verify-hint"
                            className="text-sm text-muted-foreground"
                        >
                            {t(
                                'They get a 6-digit code before they can upload. You see their confirmed address on every upload, and you can block it.',
                            )}
                        </span>
                    </div>
                    <Switch
                        checked={form.data.require_email_code}
                        aria-labelledby="link-verify-label"
                        aria-describedby="link-verify-hint"
                        onCheckedChange={(checked) =>
                            form.setData('require_email_code', checked)
                        }
                        disabled={busy}
                    />
                </div>
                {!form.data.require_email_code && (
                    <div className="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <HugeiconsIcon
                            icon={Alert02Icon}
                            size={18}
                            aria-hidden="true"
                            className="mt-px shrink-0"
                        />
                        <p>
                            {t(
                                'Anyone with the link can send files under any name. The limits below then count by network instead of by email.',
                            )}
                        </p>
                    </div>
                )}
            </section>

            <section
                aria-labelledby="link-limits"
                className="flex flex-col gap-6 rounded-lg border p-5"
            >
                <div className="flex flex-col gap-1">
                    <h2
                        id="link-limits"
                        className="font-sans text-base font-semibold tracking-normal"
                    >
                        {t('Limits')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Set to keep an always-open link safe from spam. Change them whenever you need to.',
                        )}
                    </p>
                </div>
                <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <CountField
                        id="daily-limit"
                        label={t('Submissions per day')}
                        unit={t('from everyone')}
                        min={5}
                        max={100}
                        note={t(
                            'When it’s reached, the page asks people to come back tomorrow. Between 5 and 100.',
                        )}
                        value={form.data.daily_limit}
                        onChange={(value) => form.setData('daily_limit', value)}
                        error={errors.daily_limit}
                        disabled={busy}
                    />
                    <CountField
                        id="sender-limit"
                        label={t('From one sender')}
                        unit={t('a day')}
                        min={1}
                        max={20}
                        note={t('Counted by confirmed email.')}
                        value={form.data.sender_daily_limit}
                        onChange={(value) =>
                            form.setData('sender_daily_limit', value)
                        }
                        error={errors.sender_daily_limit}
                        disabled={busy}
                    />
                    <SizeField
                        ref={maxFileInput}
                        id="max-file"
                        label={t('Max size per file')}
                        note={t('Up to 100 GB per file.')}
                        value={restrictions.maxFile}
                        onValueChange={restrictions.setMaxFile}
                        unit={restrictions.maxFileUnit}
                        onUnitChange={restrictions.setMaxFileUnit}
                        error={fileError || errors.max_file_size}
                        disabled={busy}
                    />
                    <SizeField
                        ref={maxTotalInput}
                        id="max-total"
                        label={t('Max total per submission')}
                        note={t('Everything someone sends at once.')}
                        value={restrictions.maxTotal}
                        onValueChange={restrictions.setMaxTotal}
                        unit={restrictions.maxTotalUnit}
                        onUnitChange={restrictions.setMaxTotalUnit}
                        error={totalError || errors.max_submission_size}
                        disabled={busy}
                    />
                </div>
                <FileTypeFields
                    value={restrictions.fileTypes}
                    onChange={restrictions.setFileTypes}
                    accepted={restrictions.accepted}
                    error={errors.file_types}
                    disabled={busy}
                />
                <ExtensionsField
                    ref={customInput}
                    value={restrictions.custom}
                    onChange={restrictions.setCustom}
                    error={extensionsError || extensionsServerError}
                    disabled={busy}
                />
            </section>

            <fieldset>
                <legend className="mb-2.5 text-sm font-semibold">
                    {t('Email me')}
                </legend>
                <div className="flex flex-wrap gap-2">
                    <RadioPill
                        name="notify"
                        checked={!form.data.notify_each_upload}
                        onChange={() =>
                            form.setData('notify_each_upload', false)
                        }
                        disabled={busy}
                    >
                        {t('A daily summary')}
                    </RadioPill>
                    <RadioPill
                        name="notify"
                        checked={form.data.notify_each_upload}
                        onChange={() =>
                            form.setData('notify_each_upload', true)
                        }
                        disabled={busy}
                    >
                        {t('For each upload')}
                    </RadioPill>
                </div>
                <p className="mt-2.5 text-sm text-muted-foreground">
                    {form.data.notify_each_upload
                        ? t('An email every time someone sends you files.')
                        : t(
                              'One email at 18:00 listing what arrived that day. Nothing on days without uploads.',
                          )}
                </p>
            </fieldset>

            {link && (
                <section
                    aria-labelledby="link-blocked"
                    className="flex flex-col gap-3"
                >
                    <div className="flex flex-col gap-1">
                        <h2
                            id="link-blocked"
                            className="font-sans text-base font-semibold tracking-normal"
                        >
                            {t('Blocked senders')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'They can still open the page, but no code is sent and nothing they upload reaches you. Block someone from any upload in Received.',
                            )}
                        </p>
                    </div>
                    {link.blocked.length > 0 && (
                        <ul className="flex flex-col border-t">
                            {link.blocked.map((sender) => (
                                <li
                                    key={sender.id}
                                    className="flex min-h-14 items-center justify-between gap-3 border-b py-2"
                                >
                                    <span className="flex min-w-0 flex-col">
                                        <span className="truncate text-sm font-medium">
                                            {sender.email}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {t('Blocked :date', {
                                                date: date(sender.created_at),
                                            })}
                                        </span>
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        aria-label={t('Unblock :email', {
                                            email: sender.email,
                                        })}
                                        onClick={() =>
                                            router.delete(
                                                unblock.url(sender.id),
                                                {
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                },
                                            )
                                        }
                                    >
                                        {t('Unblock')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}

            <div className="flex flex-col gap-3">
                <Button
                    size="lg"
                    type="submit"
                    disabled={!mounted || busy || !handleOk}
                    aria-describedby={link ? undefined : 'submit-hint'}
                >
                    {link ? t('Save changes') : t('Turn on link')}
                </Button>
                {!link && (
                    <p
                        id="submit-hint"
                        className="text-center text-xs text-muted-foreground"
                    >
                        {t(
                            'You can pause it or change these settings from Drops. Uploads arrive in My transfers › Received.',
                        )}
                    </p>
                )}
            </div>
        </form>
    );
}

function CountField({
    id,
    label,
    unit,
    min,
    max,
    note,
    value,
    onChange,
    error,
    disabled,
}: {
    id: string;
    label: string;
    unit: string;
    min: number;
    max: number;
    note: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-col gap-2">
            <label className="text-sm font-semibold" htmlFor={id}>
                {label}
            </label>
            <div className="flex items-center gap-3">
                <input
                    id={id}
                    type="number"
                    min={min}
                    max={max}
                    step="1"
                    inputMode="numeric"
                    className="w-28"
                    aria-invalid={!!error}
                    aria-describedby={`${id}-note`}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    disabled={disabled}
                />
                <span className="text-sm text-muted-foreground">{unit}</span>
            </div>
            {error ? (
                <ErrorMessage id={`${id}-note`}>{error}</ErrorMessage>
            ) : (
                <p id={`${id}-note`} className="text-sm text-muted-foreground">
                    {note}
                </p>
            )}
        </div>
    );
}
