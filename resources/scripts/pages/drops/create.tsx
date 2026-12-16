import {
    ArrowLeft01Icon,
    ArrowRight01Icon,
    Tick02Icon,
    Upload01Icon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
    type FormEvent,
} from 'react';
import { flushSync } from 'react-dom';
import {
    ExtensionsField,
    FileTypeFields,
    SizeField,
    useDropRules,
} from '@/components/drop-fields';
import { CopyLink, ErrorMessage, RadioPill, Shell } from '@/components/filemax';
import { Button, buttonVariants } from '@/components/ui/button';
import { fileSizeLimit, rulesSummary, typesLabel } from '@/lib/drop';
import { bytes, dateTime } from '@/lib/format';
import { request } from '@/lib/http';
import { t, tChoice, tx } from '@/lib/i18n';
import type { Drop, SharedProps } from '@/lib/types';
import { cn } from '@/lib/utils';
import { create, index, store } from '@/routes/drops';
import { index as received } from '@/routes/received';
const acceptOptions = [1, 7, 14, 30] as const;
const keepOptions = [7, 14, 30] as const;
const subscribeNothing = () => () => {};

export default function CreateDrop() {
    const organization = usePage<SharedProps>().props.auth.organizations.find(
        (organization) => organization.current,
    );
    const [title, setTitle] = useState('');
    const [instructions, setInstructions] = useState('');
    const [acceptDays, setAcceptDays] =
        useState<(typeof acceptOptions)[number]>(7);
    const [keepDays, setKeepDays] = useState<(typeof keepOptions)[number]>(30);
    const [restrictionsOpen, setRestrictionsOpen] = useState(false);
    const {
        maxFile,
        setMaxFile,
        maxFileUnit,
        setMaxFileUnit,
        maxTotal,
        setMaxTotal,
        maxTotalUnit,
        setMaxTotalUnit,
        fileTypes,
        setFileTypes,
        custom,
        setCustom,
        fileError,
        totalError,
        extensionsError,
        rules,
        accepted,
    } = useDropRules();
    const [tried, setTried] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    // False while server rendering and hydrating, so the local date and the submit button wait for the browser.
    const mounted = useSyncExternalStore(
        subscribeNothing,
        () => true,
        () => false,
    );
    const [openedAt] = useState(() => Date.now());
    const [ready, setReady] = useState<Drop | null>(null);
    const readyHeading = useRef<HTMLHeadingElement>(null);
    const titleInput = useRef<HTMLInputElement>(null);
    const maxFileInput = useRef<HTMLInputElement>(null);
    const maxTotalInput = useRef<HTMLInputElement>(null);
    const customInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (ready && document.activeElement === document.body)
            readyHeading.current?.focus();
    }, [ready]);

    const titleMissing = tried && !title.trim();

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) return;
        setTried(true);
        if (!title.trim()) {
            titleInput.current?.focus();
            return;
        }
        if (fileError || totalError || extensionsError) {
            flushSync(() => setRestrictionsOpen(true));
            (fileError
                ? maxFileInput
                : totalError
                  ? maxTotalInput
                  : customInput
            ).current?.focus();
            return;
        }
        setBusy(true);
        setError('');
        try {
            const result = await request<{ drop: Drop }>(store.url(), 'POST', {
                organization_id: organization?.id,
                title: title.trim(),
                instructions: instructions.trim() || null,
                accept_days: acceptDays,
                keep_days: keepDays,
                ...rules,
            });
            setReady(result.drop);
        } catch (cause) {
            setError(
                cause instanceof Error
                    ? cause.message
                    : 'This Drop could not be created. Please try again.',
            );
        } finally {
            setBusy(false);
        }
    }

    if (ready)
        return (
            <Shell active="new-drop">
                <Head title={t('Your Drop is ready')} />
                <main className="flex flex-1 items-center justify-center bg-muted px-5 py-6 md:p-10">
                    <section
                        key="ready"
                        className="flex w-full max-w-2xl flex-col gap-6 rounded-xl border bg-background px-5 py-7 transition-opacity duration-300 ease-out md:p-10 starting:opacity-0"
                    >
                        <div className="flex flex-col items-center gap-3.5 text-center">
                            <span className="inline-flex size-18 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary transition-[opacity,scale] [transition-delay:80ms] duration-300 ease-out starting:opacity-0 motion-safe:starting:scale-90">
                                <HugeiconsIcon
                                    icon={Tick02Icon}
                                    size={30}
                                    aria-hidden="true"
                                />
                            </span>
                            <h1
                                ref={readyHeading}
                                tabIndex={-1}
                                className="text-4xl"
                            >
                                {t('Your Drop is ready')}
                            </h1>
                            <p className="wrap-anywhere text-muted-foreground">
                                {ready.title} ·{' '}
                                {t('open until :date', {
                                    date: dateTime(ready.closes_at),
                                })}
                            </p>
                        </div>
                        <CopyLink url={ready.url} shareable />
                        <div className="flex flex-col gap-1.5 rounded-lg border border-primary/20 bg-primary/5 px-4 py-3 text-slate-700">
                            <strong className="inline-flex items-center gap-2">
                                <HugeiconsIcon
                                    icon={Upload01Icon}
                                    size={16}
                                    aria-hidden="true"
                                />
                                {t('Upload only')}
                            </strong>
                            <p className="text-sm">
                                {t(
                                    'Anyone with this link can send you files until the deadline. They can’t see your transfers, or what anyone else sent.',
                                )}
                            </p>
                        </div>
                        <dl className="border-t text-sm">
                            {[
                                [
                                    t('Accepts'),
                                    typesLabel(ready) ?? t('Any file type'),
                                ],
                                [
                                    t('Size per file'),
                                    t('Up to :size', {
                                        size: bytes(fileSizeLimit(ready)),
                                    }),
                                ],
                                [
                                    t('Size per submission'),
                                    ready.max_submission_size
                                        ? t('Up to :size', {
                                              size: bytes(
                                                  ready.max_submission_size,
                                              ),
                                          })
                                        : t('No limit'),
                                ],
                                [
                                    t('Received files kept'),
                                    t(':count days after each upload', {
                                        count: ready.keep_days,
                                    }),
                                ],
                            ].map(([term, value]) => (
                                <div
                                    key={term}
                                    className="flex min-h-11 items-center justify-between gap-3 border-b py-2.5"
                                >
                                    <dt className="text-muted-foreground">
                                        {term}
                                    </dt>
                                    <dd className="text-right font-medium wrap-anywhere">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <p className="text-sm text-muted-foreground">
                            {tx(
                                'Each upload arrives in :link, and you get an email.',
                                {
                                    link: (
                                        <Link
                                            href={received()}
                                            className="font-semibold"
                                        >
                                            {t('My transfers › Received')}
                                        </Link>
                                    ),
                                },
                            )}
                        </p>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <Link href={index()} className="font-semibold">
                                {t('View Drops')}
                            </Link>
                            <Link
                                href={create()}
                                className={cn(
                                    buttonVariants({ variant: 'outline' }),
                                )}
                            >
                                {t('Create another')}
                            </Link>
                        </div>
                    </section>
                </main>
            </Shell>
        );

    return (
        <Shell active="new-drop">
            <Head title={t('New Drop')} />
            <main className="flex flex-1 justify-center bg-muted px-5 py-6 md:p-10">
                <div className="flex w-full max-w-2xl min-w-0 flex-col gap-6">
                    <Link
                        href={index()}
                        className="inline-flex w-fit items-center gap-1.5 text-sm font-semibold"
                    >
                        <HugeiconsIcon
                            icon={ArrowLeft01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {t('Drops')}
                    </Link>
                    <form
                        noValidate
                        className="flex flex-col gap-6 rounded-xl border bg-background px-5 py-7 md:p-10"
                        onSubmit={submit}
                    >
                        <div className="flex flex-col gap-2">
                            <h1>{t('New Drop')}</h1>
                            <p className="text-base text-muted-foreground">
                                {t(
                                    'Ask anyone for files, no account needed. The link only lets them upload: they never see your transfers or what anyone else sent.',
                                )}
                            </p>
                        </div>
                        <div className="flex flex-col gap-2">
                            <label
                                className="text-sm font-semibold"
                                htmlFor="drop-title"
                            >
                                {t('Title')}
                            </label>
                            <input
                                ref={titleInput}
                                id="drop-title"
                                required
                                maxLength={255}
                                placeholder={t('What do you need?')}
                                aria-invalid={titleMissing}
                                aria-describedby="title-note"
                                value={title}
                                onChange={(event) =>
                                    setTitle(event.target.value)
                                }
                                disabled={busy}
                            />
                            {titleMissing ? (
                                <ErrorMessage id="title-note">
                                    {t(
                                        'Add a title so people know what to send.',
                                    )}
                                </ErrorMessage>
                            ) : (
                                <p
                                    id="title-note"
                                    className="text-sm text-muted-foreground"
                                >
                                    {t('The heading of the upload page.')}
                                </p>
                            )}
                        </div>
                        <div className="flex flex-col gap-2">
                            <label
                                className="text-sm font-semibold"
                                htmlFor="drop-instructions"
                            >
                                {t('Instructions')}{' '}
                                <span className="font-normal text-muted-foreground">
                                    {t('(optional)')}
                                </span>
                            </label>
                            <textarea
                                id="drop-instructions"
                                rows={3}
                                maxLength={2000}
                                placeholder={t(
                                    'What to send, and how to name it',
                                )}
                                aria-describedby="instructions-note"
                                value={instructions}
                                onChange={(event) =>
                                    setInstructions(event.target.value)
                                }
                                disabled={busy}
                            />
                            <p
                                id="instructions-note"
                                className="text-sm text-muted-foreground"
                            >
                                {t('Shown above the upload area.')}
                            </p>
                        </div>
                        <fieldset>
                            <legend className="mb-2.5 text-sm font-semibold">
                                {t('Accept uploads for')}
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                {acceptOptions.map((days) => (
                                    <RadioPill
                                        key={days}
                                        name="accept"
                                        checked={acceptDays === days}
                                        onChange={() => setAcceptDays(days)}
                                        disabled={busy}
                                    >
                                        {tChoice(
                                            ':count day|:count days',
                                            days,
                                        )}
                                    </RadioPill>
                                ))}
                            </div>
                            <p
                                className="mt-2.5 text-sm text-muted-foreground"
                                role="status"
                            >
                                {mounted &&
                                    `${t('Until :date.', {
                                        date: dateTime(
                                            new Date(
                                                openedAt +
                                                    acceptDays * 86_400_000,
                                            ).toISOString(),
                                        ),
                                    })} `}
                                {t('You can close it sooner from Drops.')}
                            </p>
                        </fieldset>
                        <fieldset>
                            <legend className="mb-2.5 text-sm font-semibold">
                                {t('Keep received files for')}
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                {keepOptions.map((days) => (
                                    <RadioPill
                                        key={days}
                                        name="keep"
                                        checked={keepDays === days}
                                        onChange={() => setKeepDays(days)}
                                        disabled={busy}
                                    >
                                        {t(':count days', { count: days })}
                                    </RadioPill>
                                ))}
                            </div>
                            <p className="mt-2.5 text-sm text-muted-foreground">
                                {t(
                                    'Counted from each upload. Closing the Drop, or reaching its deadline, never deletes what you’ve received.',
                                )}
                            </p>
                        </fieldset>
                        <section className="rounded-lg border">
                            <button
                                type="button"
                                className="flex w-full items-center justify-between gap-3 rounded-lg p-4 text-left hover:bg-muted/50"
                                aria-expanded={restrictionsOpen}
                                aria-controls="upload-restrictions"
                                onClick={() =>
                                    setRestrictionsOpen(!restrictionsOpen)
                                }
                            >
                                <span className="flex min-w-0 flex-col gap-0.5">
                                    <span className="text-sm font-semibold">
                                        {t('Upload restrictions')}{' '}
                                        <span className="font-normal text-muted-foreground">
                                            {t('(optional)')}
                                        </span>
                                    </span>
                                    <span className="text-sm wrap-anywhere text-muted-foreground">
                                        {rulesSummary(rules, true)}
                                    </span>
                                </span>
                                <HugeiconsIcon
                                    icon={ArrowRight01Icon}
                                    size={18}
                                    aria-hidden="true"
                                    className={cn(
                                        'shrink-0 text-slate-600 transition-transform duration-160 ease-out motion-reduce:transition-none',
                                        restrictionsOpen && 'rotate-90',
                                    )}
                                />
                            </button>
                            <div
                                id="upload-restrictions"
                                hidden={!restrictionsOpen}
                                className="flex flex-col gap-6 border-t p-5"
                            >
                                <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                    <SizeField
                                        ref={maxFileInput}
                                        id="max-file"
                                        label={t('Max size per file')}
                                        note={t('Up to 100 GB per file.')}
                                        value={maxFile}
                                        onValueChange={setMaxFile}
                                        unit={maxFileUnit}
                                        onUnitChange={setMaxFileUnit}
                                        error={fileError}
                                        disabled={busy}
                                    />
                                    <SizeField
                                        ref={maxTotalInput}
                                        id="max-total"
                                        label={t('Max total per submission')}
                                        note={t(
                                            'Everything someone sends at once, so many files can’t add up past your limit.',
                                        )}
                                        value={maxTotal}
                                        onValueChange={setMaxTotal}
                                        unit={maxTotalUnit}
                                        onUnitChange={setMaxTotalUnit}
                                        error={totalError}
                                        disabled={busy}
                                    />
                                </div>
                                <FileTypeFields
                                    value={fileTypes}
                                    onChange={setFileTypes}
                                    accepted={accepted}
                                    disabled={busy}
                                />
                                <ExtensionsField
                                    ref={customInput}
                                    value={custom}
                                    onChange={setCustom}
                                    error={extensionsError}
                                    disabled={busy}
                                />
                            </div>
                        </section>
                        <div className="flex flex-col gap-3">
                            <ErrorMessage>{error}</ErrorMessage>
                            <Button
                                size="lg"
                                type="submit"
                                disabled={!mounted || busy}
                                aria-describedby="submit-hint"
                            >
                                {busy ? t('Creating…') : t('Create Drop')}
                            </Button>
                            <p
                                id="submit-hint"
                                className="text-center text-sm text-muted-foreground"
                            >
                                {t(
                                    'You’ll copy the link on the next screen. Uploads arrive in My transfers › Received.',
                                )}
                            </p>
                        </div>
                    </form>
                </div>
            </main>
        </Shell>
    );
}
