import {
    Cancel01Icon,
    Clock01Icon,
    File01Icon,
    Files01Icon,
    Folder01Icon,
    Globe02Icon,
    Image01Icon,
    MailSend01Icon,
    Tick02Icon,
    Unlink01Icon,
    Upload01Icon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Head, router } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import {
    useEffect,
    useRef,
    useState,
    type DragEvent,
    type FormEvent,
} from 'react';
import { Avatar } from '@/components/avatar';
import { ErrorMessage, FileRow, FolderTree, Shell } from '@/components/filemax';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { acceptedList, rejectReason, typesLabel } from '@/lib/drop';
import {
    droppedFiles,
    folderTree,
    pickedFiles,
    plural,
    type FolderNode,
    type Picked,
} from '@/lib/folders';
import { bytes, date, dateTime } from '@/lib/format';
import { request } from '@/lib/http';
import { intlLocale, t, tChoice, tx } from '@/lib/i18n';
import type { Branding, DropRules, TransferFile } from '@/lib/types';
import { uploadEntries, type UploadEntry } from '@/lib/upload';
import { cn } from '@/lib/utils';
import { store as sendCode, verify } from '@/routes/shared/drops/sender';
import { store } from '@/routes/shared/drops/submissions';
import {
    cancel,
    complete,
    finalize,
    remove,
    sign,
} from '@/routes/shared/drops/uploads';
type SharedDrop = DropRules & {
    token: string;
    title: string;
    instructions: string | null;
    /** Null when the owner hides their name, as on transfers and secrets. */
    owner: { name: string; avatar_url: string | null } | null;
    organization: string | null;
    open: boolean;
    /** Null for a Drop link, which has no deadline. */
    closes_at: string | null;
    closed_at: string;
    closed_early: boolean;
    max_file_size: number;
    accepted_extensions: string[];
    /** The rest is only sent for a Drop link. */
    personal?: boolean;
    handle?: string;
    domain?: string;
    require_email_code?: boolean;
    limit_reached?: 'link' | null;
    /** The email this browser already confirmed for the link. */
    verified_email?: string | null;
};
/** A failed request, with the JSON the server answered. */
type Failure = Error & {
    status?: number;
    body?: { reason?: string; tries_left?: number };
};
/** `sending` marks the files posted with the submission; the others don't fit the Drop's rules. */
type Entry = UploadEntry & {
    remote?: TransferFile;
    sending?: boolean;
    folder?: string;
};

function entriesIn(entries: Entry[], folder: FolderNode<Entry>) {
    return entries.filter(
        (entry) =>
            entry.folder === folder.path ||
            entry.folder?.startsWith(`${folder.path}/`),
    );
}
type Sent = {
    files: Entry[];
    time: string;
    open: boolean;
    closesAt: string | null;
};
type Finalized = { open: boolean; closes_at: string | null };

const START_AGAIN = () => t('This upload can’t continue. Start again.');
const SOME_FAILED = () =>
    t(
        'Some files could not be uploaded. Completed files are safe — retry sends only what’s missing, or remove the failed files to send the rest.',
    );

/** The time of day, as "today, 11:02" shows it. */
function clockTime(): string {
    return new Intl.DateTimeFormat(intlLocale(), {
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date());
}

/** Why each file won't be sent, or ''. Only accepted files count towards the total, in list order. */
function rejections(entries: Entry[], drop: SharedDrop): string[] {
    let acceptedSize = 0;
    return entries.map((entry) => {
        const reason = rejectReason(entry.file, drop, acceptedSize);
        if (!reason) acceptedSize += entry.file.size;
        return reason;
    });
}

export default function SharedDropPage({
    drop,
    branding = null,
}: {
    drop: SharedDrop | null;
    branding?: Branding | null;
}) {
    const first = drop?.owner?.name.split(' ')[0];
    const closedHeading = useRef<HTMLHeadingElement>(null);
    const wasOpen = useRef(drop?.open);
    // A Drop that closes mid-send reloads into the closed screen, and the pressed button is gone.
    useEffect(() => {
        if (
            wasOpen.current &&
            !drop?.open &&
            document.activeElement === document.body
        )
            closedHeading.current?.focus();
        wasOpen.current = drop?.open;
    }, [drop?.open]);
    return (
        <Shell recipient footer={t('Requested with')} branding={branding}>
            <Head title={drop?.title ?? t('Drop unavailable')}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            {drop?.open ? (
                <Uploader drop={drop} />
            ) : (
                <main className="flex flex-1 items-center justify-center px-5 py-6 md:px-10 md:pb-2">
                    <section className="flex w-full max-w-lg min-w-0 flex-col items-center gap-4 text-center md:rounded-xl md:border md:bg-background md:px-10 md:py-11">
                        <span className="inline-flex size-16 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                            <HugeiconsIcon
                                icon={drop ? Clock01Icon : Unlink01Icon}
                                size={28}
                                strokeWidth={2}
                                aria-hidden="true"
                            />
                        </span>
                        {drop ? (
                            <>
                                <h1 ref={closedHeading} tabIndex={-1}>
                                    {t('This Drop is closed')}
                                </h1>
                                <p className="max-w-sm text-base text-muted-foreground">
                                    {first
                                        ? t(
                                              'It reached the deadline :name set, or :name closed it early. Ask :name for a new link if you still need to send files.',
                                              { name: first },
                                          )
                                        : t(
                                              'It reached its deadline, or it was closed early. Ask whoever sent you this link for a new one if you still need to send files.',
                                          )}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {drop.owner
                                        ? t(
                                              'Requested by :name · closed :date',
                                              {
                                                  name: drop.owner.name,
                                                  date: date(drop.closed_at),
                                              },
                                          )
                                        : t('Closed :date', {
                                              date: date(drop.closed_at),
                                          })}
                                </p>
                            </>
                        ) : (
                            <>
                                <h1>{t('This link isn’t working')}</h1>
                                <p className="max-w-sm text-base text-muted-foreground">
                                    {t(
                                        'Check it, or ask whoever sent it for a new one.',
                                    )}
                                </p>
                            </>
                        )}
                    </section>
                </main>
            )}
        </Shell>
    );
}

function Uploader({ drop }: { drop: SharedDrop }) {
    const [entries, setEntries] = useState<Entry[]>([]);
    const currentEntries = useRef<Entry[]>([]);
    const submission = useRef<string | null>(null);
    const abort = useRef<AbortController | null>(null);
    const upload = useRef<Promise<void> | null>(null);
    const operating = useRef(false);
    const cancelling = useRef(false);
    const picker = useRef<HTMLInputElement>(null);
    const folderPicker = useRef<HTMLInputElement>(null);
    const [skipped, setSkipped] = useState(0);
    const browseFiles = useRef<HTMLButtonElement>(null);
    const nameInput = useRef<HTMLInputElement>(null);
    const screenHeading = useRef<HTMLHeadingElement>(null);
    const focusHeading = useRef(false);
    const fileList = useRef<HTMLUListElement>(null);
    const refocusRow = useRef<number | null>(null);
    const dragDepth = useRef(0);
    const [name, setName] = useState('');
    const [message, setMessage] = useState('');
    const [tried, setTried] = useState(false);
    const [busy, setBusy] = useState(false);
    const [removing, setRemoving] = useState(false);
    const [error, setError] = useState('');
    const [remaining, setRemaining] = useState<number | null>(null);
    const [dragging, setDragging] = useState(false);
    const [sent, setSent] = useState<Sent | null>(null);
    const [allFiles, setAllFiles] = useState(false);
    const owner = drop.owner;
    // With the owner's name hidden, the copy talks about "the recipient" instead.
    const recipient = owner?.name.split(' ')[0] ?? t('the recipient');
    const personal = drop.personal === true;
    const asksEmail = personal && drop.require_email_code === true;
    const emailInput = useRef<HTMLInputElement>(null);
    const focusEmail = useRef(false);
    const codeInput = useRef<HTMLInputElement>(null);
    const focusCode = useRef(false);
    const [email, setEmail] = useState('');
    const [verifiedEmail, setVerifiedEmail] = useState(
        drop.verified_email ?? null,
    );
    const [codeStep, setCodeStep] = useState(false);
    const [code, setCode] = useState('');
    const [codeError, setCodeError] = useState('');
    const [resendIn, setResendIn] = useState(0);
    const [codeSentTo, setCodeSentTo] = useState('');
    const [limit, setLimit] = useState<{
        kind: 'link' | 'sender';
        message: string;
    } | null>(
        drop.limit_reached === 'link'
            ? {
                  kind: 'link',
                  message: t(
                      ':name has received a lot of files today, so this link is taking a break. It opens again at midnight, Rome time.',
                      { name: recipient },
                  ),
              }
            : null,
    );
    const needsCode = asksEmail && !verifiedEmail;
    const sending = entries.filter((entry) => entry.sending);
    const screen = sent
        ? 'sent'
        : sending.length
          ? 'uploading'
          : limit
            ? 'limit'
            : codeStep
              ? 'code'
              : 'form';
    const reasons = rejections(entries, drop);
    const accepted = entries.filter((entry, index) => !reasons[index]);
    const acceptedSize = accepted.reduce(
        (sum, entry) => sum + entry.file.size,
        0,
    );
    const rejected = entries.length - accepted.length;
    const nameError = tried && !name.trim();
    const emailValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim());
    const emailError = tried && needsCode && !emailValid;
    const types = typesLabel(drop);
    const totalSize = sending.reduce((sum, entry) => sum + entry.file.size, 0);
    const loaded = sending.reduce((sum, entry) => sum + entry.loaded, 0);
    const percentage = totalSize
        ? Math.min(100, Math.round((loaded / totalSize) * 100))
        : sending.length && sending.every((entry) => entry.status === 'done')
          ? 100
          : 0;
    function changeEntries(next: Entry[]) {
        currentEntries.current = next;
        setEntries(next);
        if (!next.length) setSkipped(0);
    }
    function patch(key: string, values: Partial<Entry>) {
        changeEntries(
            currentEntries.current.map((entry) =>
                entry.key === key ? { ...entry, ...values } : entry,
            ),
        );
    }
    useEffect(() => {
        function warn(event: BeforeUnloadEvent) {
            if (submission.current || operating.current) {
                event.preventDefault();
            }
        }
        window.addEventListener('beforeunload', warn);
        const stopGuardingVisits = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (
                (submission.current || operating.current) &&
                !(
                    visit.url.href === window.location.href &&
                    visit.preserveState === true
                )
            )
                return window.confirm(
                    'Leave this upload? You will need to select and upload these files again.',
                );
        });
        return () => {
            window.removeEventListener('beforeunload', warn);
            stopGuardingVisits();
            abort.current?.abort();
        };
    }, []);
    // When a screen swaps in, the pressed button is gone: move focus to the new heading.
    useEffect(() => {
        if (!focusHeading.current) return;
        focusHeading.current = false;
        if (document.activeElement === document.body)
            screenHeading.current?.focus();
    }, [screen]);
    useEffect(() => {
        if (!focusEmail.current) return;
        focusEmail.current = false;
        emailInput.current?.focus();
    }, [screen, verifiedEmail]);
    // Into the code field when the code screen opens and after each code request ends.
    useEffect(() => {
        if (!focusCode.current || busy) return;
        focusCode.current = false;
        codeInput.current?.focus();
    }, [screen, busy]);
    useEffect(() => {
        if (resendIn <= 0) return;
        const timer = window.setTimeout(
            () => setResendIn((seconds) => seconds - 1),
            1000,
        );
        return () => window.clearTimeout(timer);
    }, [resendIn]);
    useEffect(() => {
        const index = refocusRow.current;
        if (removing || index === null) return;
        refocusRow.current = null;
        if (document.activeElement !== document.body) return;
        const rows = Array.from(fileList.current?.children ?? []);
        const target =
            [...rows.slice(index), ...rows.slice(0, index).reverse()]
                .map((row) => row.querySelector('button'))
                .find(Boolean) ??
            browseFiles.current ??
            screenHeading.current;
        target?.focus();
    }, [removing, entries]);
    function addFiles(picked: Picked) {
        if (screen !== 'form' || operating.current) return;
        changeEntries([
            ...currentEntries.current,
            ...picked.files.map(({ file, folder }) => ({
                key: crypto.randomUUID(),
                file,
                folder,
                status: 'waiting' as const,
                loaded: 0,
            })),
        ]);
        setSkipped((count) => count + picked.skipped);
        setError('');
    }
    function drag(event: DragEvent) {
        event.preventDefault();
    }
    /** Drops the submission and shows the form again with every picked file. */
    function backToForm(notice = '') {
        submission.current = null;
        changeEntries(
            currentEntries.current.map((entry) => ({
                key: entry.key,
                file: entry.file,
                folder: entry.folder,
                status: 'waiting' as const,
                loaded: 0,
            })),
        );
        setError(notice);
        focusHeading.current = true;
    }
    function fail(cause: unknown) {
        const { status, body, message } = cause as Failure;
        const reason = body?.reason;
        if (
            !submission.current &&
            (reason === 'link_limit' || reason === 'sender_limit')
        ) {
            backToForm();
            setLimit({
                kind: reason === 'link_limit' ? 'link' : 'sender',
                message,
            });
        } else if (status === 403 && asksEmail && !submission.current) {
            // The confirmed email is gone from the session, so ask for it again.
            setVerifiedEmail(null);
            backToForm(message);
        } else if (status === 403 || status === 419) backToForm(START_AGAIN());
        else if (submission.current) setError((cause as Error).message);
        else backToForm((cause as Error).message);
    }
    function send(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (operating.current) return;
        setTried(true);
        if (!accepted.length) {
            browseFiles.current?.focus();
            return;
        }
        if (!name.trim()) {
            nameInput.current?.focus();
            return;
        }
        if (needsCode) {
            if (!emailValid) emailInput.current?.focus();
            // The last code still works and a new one can't be sent yet.
            else if (email.trim() === codeSentTo && resendIn > 0) {
                focusCode.current = true;
                setCodeStep(true);
            } else void requestCode();
            return;
        }
        startSending(event.timeStamp);
    }
    /** `started` is an event's timeStamp, as for start(). */
    function startSending(started: number) {
        const reasons = rejections(currentEntries.current, drop);
        changeEntries(
            currentEntries.current.map((entry, index) =>
                reasons[index] ? entry : { ...entry, sending: true },
            ),
        );
        focusHeading.current = true;
        start(started);
    }
    /** Emails a code to confirm the sender, from the form or as a new code. */
    async function requestCode() {
        if (operating.current) return;
        operating.current = true;
        setBusy(true);
        setError('');
        setCodeError('');
        // The address this request sends to, whatever the field holds by the time it answers.
        const destination = email.trim();
        try {
            const result = await request<{ resend_in: number }>(
                sendCode.url({ drop: drop.token }),
                'POST',
                { email: destination },
            );
            setResendIn(result.resend_in);
            setCodeSentTo(destination);
            setCode('');
            focusCode.current = true;
            setCodeStep(true);
        } catch (cause) {
            const { message } = cause as Failure;
            if (codeStep) {
                focusCode.current = true;
                setCodeError(message);
            } else setError(message);
        } finally {
            operating.current = false;
            setBusy(false);
        }
    }
    async function confirmCode(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (operating.current) return;
        if (code.length < 6) {
            setCodeError(t('Enter the 6-digit code from the email.'));
            codeInput.current?.focus();
            return;
        }
        const started = event.timeStamp;
        operating.current = true;
        setBusy(true);
        setCodeError('');
        try {
            await request(verify.url({ drop: drop.token }), 'POST', { code });
        } catch (cause) {
            const { body, message } = cause as Failure;
            const triesLeft = body?.tries_left ?? 0;
            if (body?.reason === 'expired') setResendIn(0);
            if (body?.reason) setCode('');
            focusCode.current = true;
            setCodeError(
                body?.reason === 'wrong'
                    ? tChoice(
                          'That code isn’t right. :count try left.|That code isn’t right. :count tries left.',
                          triesLeft,
                      )
                    : body?.reason === 'expired'
                      ? t('That code has expired. Send a new one.')
                      : body?.reason === 'too_many_tries'
                        ? t(
                              'Too many wrong codes. Wait 15 minutes, then send a new code.',
                          )
                        : message,
            );
            operating.current = false;
            setBusy(false);
            return;
        }
        setVerifiedEmail(codeSentTo.toLowerCase());
        setCodeStep(false);
        setCode('');
        operating.current = false;
        startSending(started);
    }
    /** Back to the form with the files kept, to type another email. */
    function changeEmail() {
        if (operating.current) return;
        setVerifiedEmail(null);
        setCodeStep(false);
        setCodeError('');
        setError('');
        focusEmail.current = true;
    }
    /** `started` is an event's timeStamp, on the same clock as performance.now(). */
    function start(started: number) {
        operating.current = true;
        setBusy(true);
        setError('');
        setRemaining(null);
        const controller = new AbortController();
        abort.current = controller;
        upload.current = runUpload(controller, started);
    }
    async function runUpload(controller: AbortController, started: number) {
        let transferred = 0;
        try {
            if (!submission.current) {
                const posted = currentEntries.current.filter(
                    (entry) => entry.sending,
                );
                const result = await request<{
                    submission: { id: string; files: TransferFile[] };
                }>(store.url({ drop: drop.token }), 'POST', {
                    sender_name: name,
                    message,
                    // Right after a code is confirmed this render still has no verified email: the code went to codeSentTo.
                    sender_email: verifiedEmail ?? codeSentTo.toLowerCase(),
                    files: posted.map((entry) => ({
                        name: entry.file.name,
                        size: entry.file.size,
                        type: entry.file.type,
                        folder: entry.folder,
                    })),
                });
                submission.current = result.submission.id;
                let position = 0;
                changeEntries(
                    currentEntries.current.map((entry) =>
                        entry.sending
                            ? {
                                  ...entry,
                                  remote: result.submission.files[position++],
                              }
                            : entry,
                    ),
                );
            }
            if (controller.signal.aborted) return;
            const transfer = submission.current;
            changeEntries(
                currentEntries.current.map((entry) =>
                    !entry.sending || entry.status === 'done'
                        ? entry
                        : {
                              ...entry,
                              status: 'waiting',
                              loaded: 0,
                              error: undefined,
                          },
                ),
            );
            await uploadEntries(
                currentEntries.current.filter(
                    (entry) => entry.sending && entry.status !== 'done',
                ),
                {
                    sign: (file, part) => sign.url({ transfer, file, part }),
                    complete: (file) => complete.url({ transfer, file }),
                },
                controller.signal,
                patch,
                (delta) => {
                    transferred += delta;
                    const posted = currentEntries.current.filter(
                        (entry) => entry.sending,
                    );
                    const total = posted.reduce(
                        (sum, entry) => sum + entry.file.size,
                        0,
                    );
                    const done = posted.reduce(
                        (sum, entry) => sum + entry.loaded,
                        0,
                    );
                    const elapsed = (performance.now() - started) / 1000;
                    if (elapsed > 2 && transferred > 0) {
                        setRemaining(
                            Math.max(
                                0,
                                Math.round(
                                    (total - done) / (transferred / elapsed),
                                ),
                            ),
                        );
                    }
                },
            );
            if (controller.signal.aborted) return;
            const failed = currentEntries.current.some(
                (entry) => entry.sending && entry.status !== 'done',
            );
            // Finalize even after failures: a 422 only means files are missing, a 403 or 419 that this upload can't go on.
            const result = await request<Finalized>(
                finalize.url(transfer),
                'POST',
                undefined,
                controller.signal,
            ).catch((cause: unknown) => {
                if (failed && (cause as { status?: number }).status === 422)
                    return null;
                throw cause;
            });
            if (controller.signal.aborted) return;
            if (!result) {
                setError(SOME_FAILED());
                return;
            }
            showSent(result);
        } catch (cause) {
            if (controller.signal.aborted) return;
            // The Drop closed while the form was open: the reload shows the closed screen.
            if (
                !submission.current &&
                (cause as { status?: number }).status === 410
            )
                router.reload();
            else fail(cause);
        } finally {
            if (!cancelling.current) {
                operating.current = false;
                setBusy(false);
            }
            setRemaining(null);
        }
    }
    function showSent(result: Finalized) {
        submission.current = null;
        focusHeading.current = true;
        setSent({
            files: currentEntries.current.filter((entry) => entry.sending),
            time: clockTime(),
            open: result.open,
            closesAt: result.closes_at,
        });
    }
    async function cancelUpload() {
        if (cancelling.current || removing) return;
        if (
            !window.confirm(
                t(
                    'Cancel this upload? Nothing will be sent, and the files uploaded so far will be discarded.',
                ),
            )
        )
            return;
        cancelling.current = true;
        operating.current = true;
        abort.current?.abort();
        setBusy(true);
        try {
            await upload.current;
            if (submission.current)
                await request(cancel.url(submission.current), 'DELETE');
            backToForm();
        } catch (cause) {
            // The files reached the owner before the cancel did: show what was sent.
            if (
                (cause as { status?: number }).status === 409 &&
                submission.current
            )
                await request<Finalized>(
                    finalize.url(submission.current),
                    'POST',
                ).then(showSent, fail);
            else fail(cause);
        } finally {
            cancelling.current = false;
            operating.current = false;
            setBusy(false);
        }
    }
    /** Removes files that are not uploading; before sending, a whole folder at once. Refocuses the list row that held them. */
    async function removeFiles(targets: Entry[], row: number) {
        if (operating.current) return;
        const transfer = submission.current;
        const rows = transfer
            ? currentEntries.current.filter((item) => item.sending)
            : currentEntries.current;
        refocusRow.current = row;
        const keys = new Set(targets.map((entry) => entry.key));
        const others = currentEntries.current.filter(
            (item) => !keys.has(item.key),
        );
        if (!transfer) {
            changeEntries(others);
            return;
        }
        const [entry] = targets;
        operating.current = true;
        setRemoving(true);
        setError('');
        try {
            // Removing the last file leaves nothing to send, so the submission is cancelled instead.
            if (rows.every((item) => keys.has(item.key)))
                await request(cancel.url(transfer), 'DELETE');
            else if (entry.remote)
                await request(
                    remove.url({ transfer, file: entry.remote.id }),
                    'DELETE',
                );
            changeEntries(others);
            if (rows.every((item) => keys.has(item.key))) backToForm();
        } catch (cause) {
            fail(cause);
        } finally {
            operating.current = false;
            setRemoving(false);
        }
    }
    function sendMore() {
        changeEntries([]);
        setMessage('');
        setTried(false);
        setAllFiles(false);
        setSent(null);
        focusHeading.current = true;
    }
    const avatar = owner && (
        <Avatar
            name={owner.name}
            url={owner.avatar_url}
            className="border-transparent bg-muted font-semibold text-foreground md:size-9 md:text-sm"
        />
    );
    const chooseFiles = (
        <>
            <HugeiconsIcon icon={Files01Icon} size={18} aria-hidden="true" />
            <span className="md:hidden">{t('Choose files')}</span>
            <span className="hidden md:inline">{t('Browse files')}</span>
        </>
    );
    // Phones can't pick a folder.
    const browseFolder = (
        <Button
            variant="outline"
            className="hidden md:inline-flex"
            onClick={() => folderPicker.current?.click()}
        >
            <HugeiconsIcon icon={Folder01Icon} size={18} aria-hidden="true" />
            {t('Browse folder')}
        </Button>
    );
    const formTree = folderTree(
        entries,
        (entry) => entry.folder,
        (entry) => entry.file.size,
    );
    const sendingTree = folderTree(
        sending,
        (entry) => entry.folder,
        (entry) => entry.file.size,
    );
    const sentTree = folderTree(
        sent?.files ?? [],
        (entry) => entry.folder,
        (entry) => entry.file.size,
    );
    const reasonOf = new Map(
        entries.map((entry, index) => [entry.key, reasons[index]]),
    );
    function formRow(entry: Entry, row: number) {
        const reason = reasonOf.get(entry.key);
        return (
            <>
                <FileRow
                    name={entry.file.name}
                    size={entry.file.size}
                    variant="upload"
                >
                    {reason && (
                        <span className="hidden text-sm text-destructive md:inline">
                            {reason}
                        </span>
                    )}
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t('Remove :name', {
                            name: entry.file.name,
                        })}
                        onClick={() => void removeFiles([entry], row)}
                    >
                        <HugeiconsIcon
                            icon={Cancel01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                    </Button>
                </FileRow>
                {/* Phones have no room beside the name, so the reason gets its own line. */}
                {reason && (
                    <p className="pb-3 text-sm text-destructive md:hidden">
                        {reason}
                    </p>
                )}
            </>
        );
    }
    function formFolderActions(folder: FolderNode<Entry>, row: number) {
        const inside = entriesIn(entries, folder);
        const misfits = inside.filter((entry) =>
            reasonOf.get(entry.key),
        ).length;
        return (
            <>
                {misfits > 0 && (
                    <span className="text-sm text-destructive">
                        {tChoice(
                            ':count doesn’t fit|:count don’t fit',
                            misfits,
                        )}
                    </span>
                )}
                {!folder.path.includes('/') && (
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t(
                            'Remove the folder :name and its :files',
                            {
                                name: folder.name,
                                files: plural(inside.length),
                            },
                        )}
                        onClick={() => void removeFiles(inside, row)}
                    >
                        <HugeiconsIcon
                            icon={Cancel01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                    </Button>
                )}
            </>
        );
    }
    function uploadRow(entry: Entry, row: number) {
        return (
            <>
                <FileRow
                    name={entry.file.name}
                    size={entry.file.size}
                    variant="upload"
                >
                    {entry.status === 'done' ? (
                        <span className="flex items-center gap-1 text-sm font-semibold text-emerald-700">
                            <HugeiconsIcon
                                icon={Tick02Icon}
                                size={16}
                                aria-hidden="true"
                            />
                            {t('Done')}
                        </span>
                    ) : entry.status === 'failed' ? (
                        <span className="text-sm text-destructive">
                            {t('Failed')}
                        </span>
                    ) : entry.status === 'uploading' ? (
                        <span className="text-sm text-primary">
                            {entry.file.size
                                ? Math.min(
                                      100,
                                      Math.round(
                                          (entry.loaded / entry.file.size) *
                                              100,
                                      ),
                                  )
                                : 0}
                            %
                        </span>
                    ) : (
                        <span className="text-sm text-muted-foreground">
                            {t('Waiting')}
                        </span>
                    )}
                    {!busy && entry.status === 'failed' && (
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            aria-label={t('Remove :name', {
                                name: entry.file.name,
                            })}
                            disabled={removing}
                            onClick={() => void removeFiles([entry], row)}
                        >
                            <HugeiconsIcon
                                icon={Cancel01Icon}
                                size={16}
                                aria-hidden="true"
                            />
                        </Button>
                    )}
                </FileRow>
                {entry.error && (
                    <p className="pb-3 text-sm leading-normal wrap-anywhere text-destructive">
                        {entry.error}
                    </p>
                )}
                {entry.status === 'uploading' && (
                    <progress
                        className="h-1"
                        aria-label={t('Uploading :name', {
                            name: entry.file.name,
                        })}
                        value={entry.loaded}
                        max={Math.max(entry.file.size, 1)}
                    />
                )}
            </>
        );
    }
    function uploadFolderStatus(folder: FolderNode<Entry>) {
        const inside = entriesIn(sending, folder);
        const done = inside.filter((entry) => entry.status === 'done').length;
        const failed = inside.filter(
            (entry) => entry.status === 'failed',
        ).length;
        const sent = inside.reduce((sum, entry) => sum + entry.loaded, 0);
        return done === inside.length ? (
            <span className="flex items-center gap-1 text-sm font-semibold text-emerald-700">
                <HugeiconsIcon icon={Tick02Icon} size={16} aria-hidden="true" />
                {t('Done')}
            </span>
        ) : failed ? (
            <span className="text-sm text-destructive">
                {t(':count failed', { count: failed })}
            </span>
        ) : (
            <span className="text-sm text-primary tabular-nums">
                {folder.size
                    ? Math.min(100, Math.round((sent / folder.size) * 100))
                    : 0}
                %
            </span>
        );
    }
    return (
        <main
            className={cn(
                'flex flex-1 justify-center px-5 py-6 md:px-10',
                screen === 'form' ? 'md:py-9' : 'md:items-center md:pb-2',
            )}
            onDragEnter={(event) => {
                drag(event);
                if (event.dataTransfer.types.includes('Files')) {
                    dragDepth.current++;
                    setDragging(true);
                }
            }}
            onDragOver={drag}
            onDragLeave={(event) => {
                drag(event);
                dragDepth.current--;
                if (dragDepth.current <= 0) setDragging(false);
            }}
            onDrop={(event) => {
                drag(event);
                dragDepth.current = 0;
                setDragging(false);
                droppedFiles(event.dataTransfer).then(addFiles, () =>
                    setError(
                        'That folder could not be read. Try Browse folder instead.',
                    ),
                );
            }}
        >
            {sent ? (
                <section
                    key="sent"
                    className="flex w-full max-w-xl min-w-0 flex-col gap-6 transition-opacity duration-300 ease-out md:gap-7 md:rounded-xl md:border md:bg-background md:p-10 starting:opacity-0"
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
                            ref={screenHeading}
                            tabIndex={-1}
                            className="text-4xl"
                        >
                            {t('Files sent')}
                        </h1>
                        <p className="text-base text-muted-foreground">
                            {t(':name can download them now.', {
                                name: owner?.name ?? t('The recipient'),
                            })}
                        </p>
                    </div>
                    <div>
                        <div className="mb-2 flex flex-wrap items-baseline justify-between gap-3">
                            <h2 className="font-sans text-sm font-semibold tracking-normal">
                                {t('You sent')}
                            </h2>
                            <span className="text-sm text-muted-foreground">
                                {tChoice(
                                    ':count file|:count files',
                                    sent.files.length,
                                )}{' '}
                                ·{' '}
                                {bytes(
                                    sent.files.reduce(
                                        (sum, entry) => sum + entry.file.size,
                                        0,
                                    ),
                                )}{' '}
                                · {t('today, :time', { time: sent.time })}
                            </span>
                        </div>
                        <ul className="border-y border-border">
                            <FolderTree
                                node={{
                                    ...sentTree,
                                    files: sentTree.files.slice(
                                        0,
                                        allFiles ? undefined : 4,
                                    ),
                                }}
                                fileKey={(entry) => entry.key}
                                renderFile={(entry) => (
                                    <li>
                                        <FileRow
                                            name={entry.file.name}
                                            size={entry.file.size}
                                        />
                                    </li>
                                )}
                            />
                        </ul>
                        {sentTree.files.length > 4 && (
                            <Button
                                className="mt-3 h-auto min-h-0 p-0 text-sm"
                                variant="link"
                                onClick={() => setAllFiles(!allFiles)}
                            >
                                {allFiles
                                    ? t('Show fewer files')
                                    : t('Show all :count files', {
                                          count: sentTree.files.length,
                                      })}
                            </Button>
                        )}
                    </div>
                    <p className="rounded-lg bg-muted px-4 py-3 text-sm text-slate-700">
                        {t(
                            'This link can’t open these files, not even for you. Only :name can.',
                            { name: recipient },
                        )}
                    </p>
                    {sent.open && (
                        <div className="flex flex-col items-center gap-3 text-center">
                            {sent.closesAt && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Forgot something? The same link takes more files until :date.',
                                        { date: dateTime(sent.closesAt) },
                                    )}
                                </p>
                            )}
                            <Button variant="outline" onClick={sendMore}>
                                {t('Send more files')}
                            </Button>
                        </div>
                    )}
                </section>
            ) : screen === 'limit' && limit ? (
                <section className="flex w-full max-w-lg min-w-0 flex-col items-center gap-4 self-center text-center md:rounded-xl md:border md:bg-background md:px-10 md:py-11">
                    <span className="inline-flex size-16 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                        <HugeiconsIcon
                            icon={Clock01Icon}
                            size={28}
                            strokeWidth={2}
                            aria-hidden="true"
                        />
                    </span>
                    <h1 ref={screenHeading} tabIndex={-1}>
                        {limit.kind === 'link'
                            ? t('Try again tomorrow')
                            : t('You’ve sent a lot today')}
                    </h1>
                    <p className="max-w-sm text-base text-muted-foreground">
                        {limit.message}
                    </p>
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        {[owner?.name, `${drop.domain}/${drop.handle}`]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </section>
            ) : screen === 'code' ? (
                <section className="flex w-full max-w-lg min-w-0 flex-col items-center gap-4 self-center text-center md:rounded-xl md:border md:bg-background md:px-10 md:py-11">
                    <span className="inline-flex size-16 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                        <HugeiconsIcon
                            icon={MailSend01Icon}
                            size={28}
                            strokeWidth={2}
                            aria-hidden="true"
                        />
                    </span>
                    <h1 ref={screenHeading} tabIndex={-1}>
                        {t('Check your email')}
                    </h1>
                    <p
                        id="code-sent"
                        className="max-w-sm text-base text-muted-foreground"
                    >
                        {tx(
                            'We sent a 6-digit code to :email. Enter it to send your :files to :name.',
                            {
                                email: (
                                    <strong className="font-semibold wrap-anywhere text-foreground">
                                        {codeSentTo}
                                    </strong>
                                ),
                                files: plural(accepted.length),
                                name: recipient,
                            },
                        )}
                    </p>
                    <form
                        noValidate
                        className="flex w-full flex-col gap-3 text-left"
                        onSubmit={(event) => void confirmCode(event)}
                    >
                        <label
                            className="text-sm font-semibold"
                            htmlFor="sender-code"
                        >
                            {t('Code')}
                        </label>
                        <InputOTP
                            ref={codeInput}
                            id="sender-code"
                            maxLength={6}
                            pattern={REGEXP_ONLY_DIGITS}
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            value={code}
                            onChange={(value) => {
                                setCode(value);
                                setCodeError('');
                            }}
                            readOnly={busy}
                            aria-invalid={codeError ? true : undefined}
                            aria-describedby="code-sent code-note"
                        >
                            <InputOTPGroup className="w-full">
                                {[0, 1, 2, 3, 4, 5].map((index) => (
                                    <InputOTPSlot
                                        key={index}
                                        index={index}
                                        aria-invalid={
                                            codeError ? true : undefined
                                        }
                                        className="h-14 flex-1 font-heading text-2xl tabular-nums"
                                    />
                                ))}
                            </InputOTPGroup>
                        </InputOTP>
                        {codeError ? (
                            <ErrorMessage id="code-note">
                                {codeError}
                            </ErrorMessage>
                        ) : (
                            <p
                                id="code-note"
                                className="text-sm text-muted-foreground"
                            >
                                {t(
                                    'It expires in 10 minutes. Check your spam folder if it isn’t there.',
                                )}
                            </p>
                        )}
                        <Button
                            size="lg"
                            type="submit"
                            disabled={busy}
                            aria-busy={busy}
                        >
                            {t('Confirm and send')}
                        </Button>
                    </form>
                    <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm">
                        {resendIn > 0 ? (
                            <span className="text-muted-foreground tabular-nums">
                                {t('Send a new code in :time', {
                                    time: `${Math.floor(resendIn / 60)}:${String(resendIn % 60).padStart(2, '0')}`,
                                })}
                            </span>
                        ) : (
                            <Button
                                variant="link"
                                className="h-auto min-h-0 p-0 text-sm font-semibold"
                                disabled={busy}
                                onClick={() => void requestCode()}
                            >
                                {t('Send a new code')}
                            </Button>
                        )}
                        <Button
                            variant="link"
                            className="h-auto min-h-0 p-0 text-sm font-semibold text-foreground hover:text-foreground/80"
                            onClick={changeEmail}
                        >
                            {t('Change email')}
                        </Button>
                    </div>
                </section>
            ) : screen === 'uploading' ? (
                <section className="flex w-full max-w-xl min-w-0 flex-col gap-6 md:gap-7 md:rounded-xl md:border md:bg-background md:p-10">
                    <div className="flex items-center gap-2.5 text-sm leading-snug text-muted-foreground">
                        {avatar}
                        <span className="min-w-0 wrap-anywhere">
                            <strong className="text-foreground">
                                {drop.title}
                            </strong>
                            <span className="block">
                                {[
                                    owner && `For ${owner.name}`,
                                    drop.organization,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </span>
                    </div>
                    <div className="flex flex-col gap-3">
                        <div className="flex items-baseline justify-between gap-3">
                            <h1
                                ref={screenHeading}
                                tabIndex={-1}
                                className="text-3xl"
                            >
                                {busy
                                    ? t('Uploading…')
                                    : sending.some(
                                            (entry) =>
                                                entry.status === 'failed',
                                        )
                                      ? t('Upload incomplete')
                                      : t('Ready to send')}
                            </h1>
                            <strong className="font-heading text-3xl text-primary">
                                {percentage}%
                            </strong>
                        </div>
                        <progress
                            aria-label={t('Overall upload progress')}
                            value={percentage}
                            max={100}
                        />
                        <div className="flex justify-between gap-2 text-sm text-muted-foreground">
                            <span>
                                {t(':loaded of :total', {
                                    loaded: bytes(loaded),
                                    total: bytes(totalSize),
                                })}
                            </span>
                            {remaining !== null && (
                                <span>
                                    {remaining < 60
                                        ? tChoice(
                                              'About :count second left|About :count seconds left',
                                              remaining,
                                          )
                                        : tChoice(
                                              'About :count minute left|About :count minutes left',
                                              Math.ceil(remaining / 60),
                                          )}
                                </span>
                            )}
                        </div>
                    </div>
                    <ul ref={fileList} className="flex flex-col gap-2">
                        {sendingTree.folders.map((folder, row) => (
                            <li
                                key={folder.path}
                                className="overflow-hidden rounded-lg border bg-background px-3"
                            >
                                <ul>
                                    <FolderTree
                                        node={{
                                            ...sendingTree,
                                            folders: [folder],
                                            files: [],
                                        }}
                                        variant="upload"
                                        fileKey={(entry) => entry.key}
                                        folderActions={uploadFolderStatus}
                                        renderFile={(entry) => (
                                            <li>{uploadRow(entry, row)}</li>
                                        )}
                                    />
                                </ul>
                            </li>
                        ))}
                        {sendingTree.files.map((entry, index) => (
                            <li
                                className="overflow-hidden rounded-lg border bg-background px-3"
                                key={entry.key}
                            >
                                {uploadRow(
                                    entry,
                                    sendingTree.folders.length + index,
                                )}
                            </li>
                        ))}
                    </ul>
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        {message.trim()
                            ? t('Sending as :name, with your message.', {
                                  name: name.trim(),
                              })
                            : t('Sending as :name.', { name: name.trim() })}
                    </p>
                    <div className="flex flex-col gap-3">
                        <ErrorMessage>{error}</ErrorMessage>
                        {!busy && (
                            <Button
                                size="lg"
                                disabled={removing}
                                onClick={(event) => {
                                    if (operating.current) return;
                                    screenHeading.current?.focus();
                                    start(event.timeStamp);
                                }}
                            >
                                {t('Retry and send')}
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            size="lg"
                            disabled={removing}
                            onClick={() => void cancelUpload()}
                        >
                            {t('Cancel upload')}
                        </Button>
                        {busy && (
                            <p className="text-center text-sm text-muted-foreground">
                                <span className="md:hidden">
                                    {t(
                                        'Keep this page open and your screen on until the upload finishes.',
                                    )}
                                </span>
                                <span className="hidden md:inline">
                                    {t(
                                        'Keep this tab open until the upload finishes.',
                                    )}
                                </span>
                            </p>
                        )}
                    </div>
                </section>
            ) : (
                <form
                    noValidate
                    className="flex w-full max-w-xl min-w-0 flex-col gap-6 self-start md:gap-7 md:rounded-xl md:border md:bg-background md:p-10"
                    onSubmit={send}
                >
                    <div className="flex flex-col gap-3 md:gap-3.5">
                        {owner && (
                            <div className="flex items-center gap-2.5 text-sm leading-snug text-muted-foreground">
                                {avatar}
                                <span>
                                    <strong className="text-foreground">
                                        {owner.name}
                                    </strong>{' '}
                                    {personal
                                        ? t('is accepting files')
                                        : t('is asking for files')}
                                    {drop.organization && (
                                        <span className="block">
                                            {drop.organization}
                                        </span>
                                    )}
                                </span>
                            </div>
                        )}
                        <h1
                            ref={screenHeading}
                            tabIndex={-1}
                            className="text-3xl leading-tight text-pretty wrap-anywhere"
                        >
                            {drop.title}
                        </h1>
                        {drop.instructions && (
                            <p className="text-base wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                                {drop.instructions}
                            </p>
                        )}
                    </div>
                    <ul
                        aria-label={
                            personal
                                ? t('What this link accepts')
                                : t('What this Drop accepts')
                        }
                        className="flex flex-col gap-2.5 rounded-lg bg-muted px-4 py-3 text-sm text-slate-700"
                    >
                        <li className="flex items-start gap-2.5">
                            <HugeiconsIcon
                                icon={personal ? Globe02Icon : Clock01Icon}
                                size={16}
                                className="mt-0.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                {personal
                                    ? t('Open any time')
                                    : t('Open until :date', {
                                          date: dateTime(drop.closes_at),
                                      })}
                            </span>
                        </li>
                        {!types && personal && (
                            <li className="flex items-start gap-2.5">
                                <HugeiconsIcon
                                    icon={Files01Icon}
                                    size={16}
                                    className="mt-0.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{t('Any file type')}</span>
                            </li>
                        )}
                        {types && (
                            <li className="flex items-start gap-2.5">
                                <HugeiconsIcon
                                    icon={
                                        drop.file_types.some(
                                            (type) => type !== 'documents',
                                        )
                                            ? Image01Icon
                                            : File01Icon
                                    }
                                    size={16}
                                    className="mt-0.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    {t(':types only', { types })}
                                    <span className="block text-xs text-muted-foreground">
                                        {acceptedList(drop).join(', ')}
                                    </span>
                                </span>
                            </li>
                        )}
                        <li className="flex items-start gap-2.5">
                            <HugeiconsIcon
                                icon={Upload01Icon}
                                size={16}
                                className="mt-0.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                {drop.max_submission_size !== null
                                    ? t(
                                          'Up to :size per file, :total in total',
                                          {
                                              size: bytes(drop.max_file_size),
                                              total: bytes(
                                                  drop.max_submission_size,
                                              ),
                                          },
                                      )
                                    : t('Up to :size per file', {
                                          size: bytes(drop.max_file_size),
                                      })}
                            </span>
                        </li>
                    </ul>
                    <input
                        ref={picker}
                        type="file"
                        multiple
                        hidden
                        onChange={(event) => {
                            if (event.target.files)
                                addFiles(pickedFiles(event.target.files));
                            event.target.value = '';
                        }}
                    />
                    <input
                        ref={folderPicker}
                        type="file"
                        hidden
                        {...{ webkitdirectory: '' }}
                        onChange={(event) => {
                            if (event.target.files)
                                addFiles(pickedFiles(event.target.files));
                            event.target.value = '';
                        }}
                    />
                    {!entries.length ? (
                        <div className="flex flex-col items-center gap-3 rounded-xl border-2 border-dashed border-input px-5 py-8 text-center">
                            <span className="inline-flex size-14 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <HugeiconsIcon
                                    icon={Upload01Icon}
                                    size={26}
                                    strokeWidth={2}
                                    aria-hidden="true"
                                />
                            </span>
                            <h2 className="text-xl">
                                <span className="md:hidden">
                                    {t('Choose the files to send')}
                                </span>
                                <span className="hidden md:inline">
                                    {t('Drop files or folders here')}
                                </span>
                            </h2>
                            <div className="flex flex-wrap justify-center gap-2">
                                <Button
                                    ref={browseFiles}
                                    variant="outline"
                                    aria-describedby="send-hint"
                                    onClick={() => picker.current?.click()}
                                >
                                    {chooseFiles}
                                </Button>
                                {browseFolder}
                            </div>
                        </div>
                    ) : (
                        <div className="flex flex-col gap-3">
                            <div className="flex flex-wrap items-center gap-3 rounded-lg border-2 border-dashed border-input p-4">
                                <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <HugeiconsIcon
                                        icon={Upload01Icon}
                                        size={20}
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className="min-w-35 flex-1 text-sm text-muted-foreground">
                                    <span className="md:hidden">
                                        {t('Add more files')}
                                    </span>
                                    <span className="hidden md:inline">
                                        {t('Drop more files or folders here')}
                                    </span>
                                </span>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        ref={browseFiles}
                                        variant="outline"
                                        onClick={() => picker.current?.click()}
                                    >
                                        {chooseFiles}
                                    </Button>
                                    {browseFolder}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-baseline justify-between gap-3">
                                <h2 className="font-sans text-sm font-semibold tracking-normal">
                                    {t('Files')}
                                </h2>
                                <span className="text-sm text-muted-foreground tabular-nums">
                                    {tChoice(
                                        ':count file|:count files',
                                        accepted.length,
                                    )}{' '}
                                    ·{' '}
                                    {drop.max_submission_size !== null
                                        ? t(':loaded of :total', {
                                              loaded: bytes(acceptedSize),
                                              total: bytes(
                                                  drop.max_submission_size,
                                              ),
                                          })
                                        : bytes(acceptedSize)}
                                </span>
                            </div>
                            <ul ref={fileList} className="flex flex-col gap-2">
                                {formTree.folders.map((folder, row) => (
                                    <li
                                        key={folder.path}
                                        className={cn(
                                            'overflow-hidden rounded-lg border bg-background px-3',
                                            entriesIn(entries, folder).some(
                                                (entry) =>
                                                    reasonOf.get(entry.key),
                                            ) && 'border-red-200',
                                        )}
                                    >
                                        <ul>
                                            <FolderTree
                                                node={{
                                                    ...formTree,
                                                    folders: [folder],
                                                    files: [],
                                                }}
                                                variant="upload"
                                                fileKey={(entry) => entry.key}
                                                folderActions={(inner) =>
                                                    formFolderActions(
                                                        inner,
                                                        row,
                                                    )
                                                }
                                                renderFile={(entry) => (
                                                    <li>
                                                        {formRow(entry, row)}
                                                    </li>
                                                )}
                                            />
                                        </ul>
                                    </li>
                                ))}
                                {formTree.files.map((entry, index) => (
                                    <li
                                        key={entry.key}
                                        className={cn(
                                            'overflow-hidden rounded-lg border bg-background px-3',
                                            reasonOf.get(entry.key) &&
                                                'border-red-200',
                                        )}
                                    >
                                        {formRow(
                                            entry,
                                            formTree.folders.length + index,
                                        )}
                                    </li>
                                ))}
                            </ul>
                            {skipped > 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Left out :items: system files like .DS_Store and empty folders, which can’t be sent.',
                                        { items: plural(skipped, 'item') },
                                    )}
                                </p>
                            )}
                            {rejected > 0 && (
                                <ErrorMessage>
                                    {tChoice(
                                        ':count file won’t be sent because it doesn’t fit this Drop’s rules.|:count files won’t be sent because they don’t fit this Drop’s rules.',
                                        rejected,
                                    )}
                                </ErrorMessage>
                            )}
                        </div>
                    )}
                    <div className="flex flex-col gap-2">
                        <label
                            className="text-sm font-semibold"
                            htmlFor="uploader-name"
                        >
                            {t('Your name')}
                        </label>
                        <input
                            ref={nameInput}
                            id="uploader-name"
                            autoComplete="name"
                            maxLength={120}
                            required
                            aria-invalid={nameError}
                            aria-describedby="name-note"
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                        />
                        {nameError ? (
                            <ErrorMessage id="name-note">
                                {t(
                                    'Enter your name so :name knows who sent the files.',
                                    { name: recipient },
                                )}
                            </ErrorMessage>
                        ) : (
                            <p
                                id="name-note"
                                className="text-sm text-muted-foreground"
                            >
                                {t('So :name knows who sent the files.', {
                                    name: recipient,
                                })}
                            </p>
                        )}
                    </div>
                    {needsCode ? (
                        <div className="flex flex-col gap-2">
                            <label
                                className="text-sm font-semibold"
                                htmlFor="sender-email"
                            >
                                {t('Your email')}
                            </label>
                            <input
                                ref={emailInput}
                                id="sender-email"
                                type="email"
                                autoComplete="email"
                                inputMode="email"
                                maxLength={254}
                                required
                                aria-invalid={emailError}
                                aria-describedby="email-note"
                                value={email}
                                readOnly={busy}
                                onChange={(event) =>
                                    setEmail(event.target.value)
                                }
                            />
                            {emailError ? (
                                <ErrorMessage id="email-note">
                                    {t(
                                        'Enter your email so we can send you the code.',
                                    )}
                                </ErrorMessage>
                            ) : (
                                <p
                                    id="email-note"
                                    className="text-sm text-muted-foreground"
                                >
                                    {t(
                                        'We’ll send you a 6-digit code to confirm it’s you. :name sees this address.',
                                        { name: recipient },
                                    )}
                                </p>
                            )}
                        </div>
                    ) : (
                        asksEmail &&
                        verifiedEmail && (
                            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 text-sm">
                                <p className="min-w-0 wrap-anywhere text-muted-foreground">
                                    {tx('Sending as :email', {
                                        email: (
                                            <strong className="font-semibold text-foreground">
                                                {verifiedEmail}
                                            </strong>
                                        ),
                                    })}
                                </p>
                                <Button
                                    variant="link"
                                    className="h-auto min-h-0 p-0 text-sm font-semibold"
                                    onClick={changeEmail}
                                >
                                    {t('Change email')}
                                </Button>
                            </div>
                        )
                    )}
                    <div className="flex flex-col gap-2">
                        <label
                            className="text-sm font-semibold"
                            htmlFor="uploader-message"
                        >
                            {t('Message')}{' '}
                            <span className="font-normal text-muted-foreground">
                                {t('(optional)')}
                            </span>
                        </label>
                        <textarea
                            id="uploader-message"
                            rows={3}
                            maxLength={2000}
                            placeholder={t('Anything :name should know', {
                                name: recipient,
                            })}
                            value={message}
                            onChange={(event) => setMessage(event.target.value)}
                        />
                    </div>
                    <div className="flex flex-col gap-3">
                        <ErrorMessage>{error}</ErrorMessage>
                        <Button
                            size="lg"
                            type="submit"
                            aria-describedby={
                                accepted.length ? undefined : 'send-hint'
                            }
                        >
                            {needsCode
                                ? t('Continue')
                                : accepted.length
                                  ? `${tChoice('Send :count file|Send :count files', accepted.length)} · ${bytes(acceptedSize)}`
                                  : t('Send files')}
                        </Button>
                        {!accepted.length && (
                            <p
                                id="send-hint"
                                className={cn(
                                    'text-center text-sm text-muted-foreground',
                                    tried && 'text-destructive',
                                )}
                            >
                                {t('Add at least one file to continue')}
                            </p>
                        )}
                        <p className="text-center text-sm text-muted-foreground">
                            {t(
                                'Only :name sees what you send. This link can’t open or list any files.',
                                { name: owner?.name ?? t('the recipient') },
                            )}
                        </p>
                    </div>
                </form>
            )}
            {dragging && screen === 'form' && (
                <div className="pointer-events-none fixed inset-3 z-50 flex items-center justify-center rounded-xl border-2 border-dashed border-primary bg-accent/95 p-6 text-center font-heading text-4xl transition-opacity duration-150 ease-out starting:opacity-0">
                    {t('Drop to add your files')}
                </div>
            )}
        </main>
    );
}
