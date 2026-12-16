import {
    Add01Icon,
    Clock01Icon,
    Copy01Icon,
    Globe02Icon,
    PackageReceiveIcon,
    Settings01Icon,
    Tick02Icon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { PauseLinkButton, ResumeLinkButton } from '@/components/drop-link-form';
import {
    CopyLink,
    ErrorMessage,
    Pagination,
    Shell,
    type Paginated,
} from '@/components/filemax';
import { Button, buttonVariants } from '@/components/ui/button';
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
import { toast } from '@/components/ui/toast';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { rulesSummary, suggestedHandle } from '@/lib/drop';
import {
    bytes,
    date,
    dateTime,
    daysFromToday,
    relativeDay,
} from '@/lib/format';
import { intlLocale, t, tChoice, tx } from '@/lib/i18n';
import type { Drop, DropLink, SharedProps } from '@/lib/types';
import { cn } from '@/lib/utils';
import { close, create, index } from '@/routes/drops';
import {
    create as turnOnLink,
    edit as linkSettings,
} from '@/routes/drops/link';
import { index as received, show as receivedTransfer } from '@/routes/received';
type Status = 'all' | 'open' | 'closed';
const statuses = (): { value: Status; label: string; dot?: string }[] => [
    { value: 'all', label: t('All') },
    { value: 'open', label: t('Open'), dot: 'bg-emerald-600' },
    { value: 'closed', label: t('Closed'), dot: 'bg-slate-400' },
];

function deadline(drop: Drop): {
    label: string;
    title?: string;
    soon: boolean;
} {
    if (drop.open) {
        const daysLeft = daysFromToday(drop.closes_at);
        return daysLeft <= 3
            ? {
                  label: t('Closes :day', {
                      day: relativeDay(drop.closes_at),
                  }),
                  title: t('Closes :date', {
                      date: dateTime(drop.closes_at),
                  }),
                  soon: true,
              }
            : {
                  label: t('Open until :date', {
                      date: dateTime(drop.closes_at),
                  }),
                  soon: false,
              };
    }
    if (!drop.closed_early) {
        return {
            label: t('Closed :date', { date: date(drop.closed_at) }),
            title: t('Reached its deadline'),
            soon: false,
        };
    }
    return {
        label:
            daysFromToday(drop.closed_at) === 0
                ? t('Closed by you today, :time', {
                      time: time(drop.closed_at),
                  })
                : t('Closed by you :date', { date: date(drop.closed_at) }),
        soon: false,
    };
}

function DropRow({ drop }: { drop: Drop }) {
    const [copied, setCopied] = useState(false);
    const copyTimer = useRef<ReturnType<typeof setTimeout> | undefined>(
        undefined,
    );
    useEffect(() => () => clearTimeout(copyTimer.current), []);
    const due = deadline(drop);

    async function copy() {
        try {
            await navigator.clipboard.writeText(drop.url);
        } catch {
            toast.add({
                type: 'error',
                title: t('Link not copied'),
                description: t(
                    'Copy is unavailable. Copy the link manually: :url',
                    { url: drop.url },
                ),
                timeout: 0,
            });
            return;
        }
        setCopied(true);
        clearTimeout(copyTimer.current);
        copyTimer.current = setTimeout(() => setCopied(false), 2000);
    }

    return (
        <div
            className={cn(
                'flex min-h-16 flex-wrap items-start gap-3 border-b py-3 md:flex-nowrap md:items-center md:p-3',
                drop.open ? 'text-foreground' : 'text-muted-foreground',
            )}
        >
            <span
                className={cn(
                    'flex size-9 shrink-0 items-center justify-center rounded-lg',
                    drop.open
                        ? 'bg-primary/10 text-primary'
                        : 'bg-muted text-muted-foreground',
                )}
            >
                <HugeiconsIcon
                    icon={PackageReceiveIcon}
                    size={20}
                    aria-hidden="true"
                />
            </span>
            <div className="grid min-w-0 flex-1 grid-cols-1 items-center gap-2 md:grid-cols-6 md:gap-3 lg:grid-cols-8">
                <div className="min-w-0 md:col-span-3">
                    <h2
                        id={`drop-${drop.id}`}
                        tabIndex={-1}
                        className="truncate font-sans text-sm leading-snug tracking-normal"
                    >
                        {drop.title}
                    </h2>
                    <p className="truncate text-muted-foreground">
                        {rulesSummary(drop)}
                    </p>
                </div>
                <span className="text-sm md:col-span-2">
                    {drop.uploads_count > 0 ? (
                        <Link
                            href={received({ query: { search: drop.title } })}
                            className="font-semibold"
                        >
                            {tChoice(
                                ':count upload|:count uploads',
                                drop.uploads_count,
                            )}
                        </Link>
                    ) : (
                        <span className="text-muted-foreground">
                            {t('No uploads yet')}
                        </span>
                    )}
                </span>
                <span
                    className={cn(
                        'text-sm md:col-span-6 lg:col-span-2',
                        due.soon
                            ? 'inline-flex items-center gap-1.5 font-medium text-orange-700'
                            : 'text-muted-foreground',
                    )}
                    title={due.title}
                >
                    {due.soon && (
                        <HugeiconsIcon
                            icon={Clock01Icon}
                            size={15}
                            strokeWidth={2}
                            aria-hidden="true"
                        />
                    )}
                    {due.label}
                </span>
            </div>
            {/* Closed rows keep the empty column on wider screens so the rows stay aligned. */}
            <div className="flex w-full shrink-0 flex-wrap items-center gap-2 pl-12 max-md:empty:hidden md:w-58 md:justify-end md:pl-0">
                {drop.open && (
                    <>
                        <Button
                            variant="outline"
                            aria-label={t('Copy link to :title', {
                                title: drop.title,
                            })}
                            onClick={copy}
                        >
                            <HugeiconsIcon
                                key={copied ? 'copied' : 'copy'}
                                icon={copied ? Tick02Icon : Copy01Icon}
                                size={16}
                                aria-hidden="true"
                                className={
                                    copied
                                        ? 'transition-[opacity,scale,filter] duration-150 ease-out starting:opacity-0 starting:blur-[2px] motion-safe:starting:scale-90'
                                        : undefined
                                }
                            />
                            {copied ? t('Copied') : t('Copy link')}
                        </Button>
                        <span role="status" className="sr-only">
                            {copied ? t('Link copied to clipboard') : ''}
                        </span>
                        <Dialog>
                            <DialogTrigger
                                render={
                                    <Button
                                        variant="outline"
                                        aria-label={t('Close :title', {
                                            title: drop.title,
                                        })}
                                    />
                                }
                            >
                                {t('Close')}
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>
                                        {t('Close this Drop?')}
                                    </DialogTitle>
                                    <DialogDescription>
                                        {t(
                                            '“:title” stops accepting files now. Uploads already started may finish. Everything you’ve received stays in Received.',
                                            { title: drop.title },
                                        )}
                                    </DialogDescription>
                                </DialogHeader>
                                <Form
                                    action={close(drop.id)}
                                    options={{
                                        preserveScroll: true,
                                        preserveState: true,
                                    }}
                                    className="flex flex-col gap-4"
                                    // The Close button goes away with the dialog, so focus the row, or the heading if it left this filter.
                                    onSuccess={() =>
                                        requestAnimationFrame(() =>
                                            (
                                                document.getElementById(
                                                    `drop-${drop.id}`,
                                                ) ??
                                                document.getElementById(
                                                    'drops-heading',
                                                )
                                            )?.focus(),
                                        )
                                    }
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <ErrorMessage>
                                                {Object.values(errors).join(
                                                    ' ',
                                                )}
                                            </ErrorMessage>
                                            <DialogFooter>
                                                <DialogClose
                                                    render={
                                                        <Button variant="outline" />
                                                    }
                                                >
                                                    {t('Keep open')}
                                                </DialogClose>
                                                <Button
                                                    type="submit"
                                                    variant="destructive"
                                                    disabled={processing}
                                                >
                                                    {t('Close Drop')}
                                                </Button>
                                            </DialogFooter>
                                        </>
                                    )}
                                </Form>
                            </DialogContent>
                        </Dialog>
                    </>
                )}
            </div>
        </div>
    );
}

function time(value: string): string {
    return new Intl.DateTimeFormat(intlLocale(), {
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}

/** "10:42" today, the full date and time before that. */
function todayOrDateTime(value: string, withToday = false): string {
    return daysFromToday(value) === 0
        ? withToday
            ? t('today, :time', { time: time(value) })
            : time(value)
        : dateTime(value);
}

function DropLinkOffCard({ dropDomain }: { dropDomain: string }) {
    const user = usePage<SharedProps>().props.auth.user;
    return (
        <section
            aria-labelledby="drop-link-title"
            className="mb-6 flex flex-wrap items-center gap-5 rounded-xl border bg-background p-5"
        >
            <span className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                <HugeiconsIcon
                    icon={Globe02Icon}
                    size={22}
                    aria-hidden="true"
                />
            </span>
            <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
                <h2
                    id="drop-link-title"
                    className="font-sans text-base font-semibold tracking-normal"
                >
                    {t('Get a link that’s always open')}
                </h2>
                <p className="max-w-2xl text-sm text-muted-foreground">
                    {tx(
                        'One address people can save, like :address. They send you files whenever they need to, no account and no new Drop each time. Pause it whenever you like.',
                        {
                            address: (
                                <strong className="font-semibold text-foreground">
                                    {dropDomain}/
                                    {suggestedHandle(user?.name ?? '')}
                                </strong>
                            ),
                        },
                    )}
                </p>
            </div>
            <Link href={turnOnLink()} className={cn(buttonVariants())}>
                {t('Turn on')}
            </Link>
        </section>
    );
}

function DropLinkCard({ link }: { link: DropLink }) {
    const paused = link.paused_at !== null;
    const displayUrl = link.url.replace(/^https?:\/\//, '');
    const latest = link.latest;
    return (
        <section
            aria-labelledby="drop-link-title"
            className="mb-6 flex flex-col gap-5 rounded-xl border bg-background p-5"
        >
            <div className="flex flex-wrap items-start gap-4">
                <span
                    className={cn(
                        'flex size-11 shrink-0 items-center justify-center rounded-lg',
                        paused
                            ? 'bg-muted text-muted-foreground'
                            : 'bg-primary/10 text-primary',
                    )}
                >
                    <HugeiconsIcon
                        icon={Globe02Icon}
                        size={22}
                        aria-hidden="true"
                    />
                </span>
                <div className="flex min-w-0 flex-[1_1_300px] flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2.5">
                        <h2
                            id="drop-link-title"
                            className="font-sans text-base font-semibold tracking-normal"
                        >
                            {t('Your Drop link')}
                        </h2>
                        <span
                            className={cn(
                                'inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold',
                                paused
                                    ? 'bg-muted text-slate-700'
                                    : 'bg-emerald-50 text-emerald-700',
                            )}
                        >
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'size-2 rounded-full',
                                    paused ? 'bg-slate-400' : 'bg-emerald-600',
                                )}
                            />
                            {paused ? t('Paused') : t('Open')}
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {link.paused_at
                            ? t(
                                  'Paused since :when. People who open it see that it isn’t accepting files. Your link and settings stay the same.',
                                  {
                                      when: todayOrDateTime(
                                          link.paused_at,
                                          true,
                                      ),
                                  },
                              )
                            : [
                                  t('Always open'),
                                  rulesSummary(link),
                                  ...(link.require_email_code
                                      ? [t('senders confirm their email')]
                                      : []),
                              ].join(' · ')}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href={linkSettings()}
                        className={cn(buttonVariants({ variant: 'outline' }))}
                    >
                        <HugeiconsIcon
                            icon={Settings01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {t('Settings')}
                    </Link>
                    {paused ? (
                        <ResumeLinkButton />
                    ) : (
                        <PauseLinkButton displayUrl={displayUrl}>
                            {t('Pause')}
                        </PauseLinkButton>
                    )}
                </div>
            </div>
            <CopyLink
                url={link.url}
                shareable
                hiddenLabel={t('Your Drop link')}
            />
            <dl className="grid grid-cols-1 gap-4 border-t pt-5 text-sm md:grid-cols-3">
                <div className="flex flex-col gap-2">
                    <dt className="text-muted-foreground">{t('Today')}</dt>
                    <dd className="flex flex-col gap-2">
                        <strong className="font-semibold tabular-nums">
                            {t(':count of :limit submissions', {
                                count: link.today,
                                limit: link.daily_limit,
                            })}
                        </strong>
                        <span
                            aria-hidden="true"
                            className="block h-1.5 overflow-hidden rounded-full bg-muted"
                        >
                            <span
                                className="block h-full rounded-full bg-primary"
                                style={{
                                    width: `${Math.min(100, (link.today / link.daily_limit) * 100)}%`,
                                }}
                            />
                        </span>
                    </dd>
                </div>
                <div className="flex flex-col gap-2">
                    <dt className="text-muted-foreground">
                        {t('Last 7 days')}
                    </dt>
                    <dd className="font-semibold tabular-nums">
                        {tChoice(
                            ':count submission|:count submissions',
                            link.last_7_days.count,
                        )}{' '}
                        · {bytes(link.last_7_days.size)}
                    </dd>
                </div>
                <div className="flex min-w-0 flex-col gap-2">
                    <dt className="text-muted-foreground">{t('Latest')}</dt>
                    <dd className="flex min-w-0 flex-wrap gap-x-1">
                        {latest ? (
                            <>
                                {/* Only the sender truncates; the time always shows. */}
                                <Link
                                    href={receivedTransfer(latest.id)}
                                    className="min-w-0 truncate font-semibold"
                                >
                                    {[
                                        latest.sender_name ?? t('Someone'),
                                        latest.sender_email,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </Link>
                                <span className="whitespace-nowrap text-muted-foreground">
                                    · {todayOrDateTime(latest.received_at)}
                                </span>
                            </>
                        ) : (
                            <span className="text-muted-foreground">
                                {t('No uploads yet')}
                            </span>
                        )}
                    </dd>
                </div>
            </dl>
        </section>
    );
}

type Props = {
    drops: Paginated<Drop>;
    status: Status;
    statusCounts: Record<Status, number>;
    dropLink: DropLink | null;
    dropDomain: string;
};
export default function Index({
    drops,
    status,
    statusCounts,
    dropLink,
    dropDomain,
}: Props) {
    const [pending, setPending] = useState(false);
    const cancelVisit = useRef<(() => void) | undefined>(undefined);
    const cancelPending = useCallback(() => {
        cancelVisit.current?.();
        cancelVisit.current = undefined;
    }, []);

    useEffect(() => {
        window.addEventListener('popstate', cancelPending);
        return () => {
            window.removeEventListener('popstate', cancelPending);
            cancelPending();
        };
    }, [cancelPending]);

    const navigation = {
        preserveState: true,
        preserveScroll: true,
        onBefore: cancelPending,
        onCancelToken: (token: { cancel: () => void }) => {
            cancelVisit.current = () => token.cancel();
        },
        onStart: () => setPending(true),
        onFinish: () => {
            setPending(false);
            cancelVisit.current = undefined;
        },
    };

    return (
        <Shell active="drops">
            <Head title={t('Drops')} />
            <main className="mx-auto w-full max-w-6xl px-5 py-7 md:p-10">
                <div className="mb-2 flex flex-col gap-1 md:flex-row md:flex-wrap md:items-baseline md:justify-between md:gap-5">
                    <h1 id="drops-heading" tabIndex={-1}>
                        {t('Drops')}
                    </h1>
                    {statusCounts.all > 0 && (
                        <p className="text-muted-foreground">
                            {tChoice(
                                ':count Drop|:count Drops',
                                statusCounts.all,
                            )}{' '}
                            · {t(':count open', { count: statusCounts.open })}
                        </p>
                    )}
                </div>
                <p className="mb-6 max-w-2xl text-base text-muted-foreground">
                    {t(
                        'Links that let people send you files, no account needed.',
                    )}
                    <br />
                    {tx('What they send arrives in :link.', {
                        link: (
                            <Link href={received()} className="font-semibold">
                                {t('My transfers › Received')}
                            </Link>
                        ),
                    })}
                </p>
                {dropLink ? (
                    <DropLinkCard link={dropLink} />
                ) : (
                    <DropLinkOffCard dropDomain={dropDomain} />
                )}
                {statusCounts.all > 0 && (
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <ToggleGroup
                            aria-label={t('Filter by status')}
                            value={[status]}
                            variant="status"
                            size="lg"
                            spacing={0.5}
                            className="w-full rounded-lg bg-muted p-1 md:w-fit"
                            onValueChange={(values) => {
                                if (values[0] || pending) {
                                    router.get(
                                        index.url(),
                                        { status: values[0] ?? status },
                                        navigation,
                                    );
                                }
                            }}
                        >
                            {statuses().map((option) => (
                                <ToggleGroupItem
                                    key={option.value}
                                    value={option.value}
                                    aria-label={`${option.label}, ${statusCounts[option.value]}`}
                                    className="h-10 min-w-0 flex-1 gap-1.5 px-1 md:h-9 md:flex-none md:gap-2 md:px-2.5"
                                >
                                    {option.dot && (
                                        <span
                                            aria-hidden="true"
                                            className={cn(
                                                'size-2 shrink-0 rounded-full',
                                                option.dot,
                                            )}
                                        />
                                    )}
                                    {option.label}
                                    <span className="hidden text-xs text-muted-foreground tabular-nums md:inline">
                                        {statusCounts[option.value]}
                                    </span>
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>
                    </div>
                )}
                <div aria-busy={pending}>
                    <p role="status" className="sr-only">
                        {pending
                            ? t('Updating Drops')
                            : tChoice(
                                  ':count matching Drop|:count matching Drops',
                                  drops.meta.total,
                              )}
                    </p>
                    {!drops.data.length ? (
                        <div className="flex min-h-80 flex-col items-center justify-center gap-4 rounded-xl border border-dashed border-input px-6 py-16 text-center">
                            <span className="flex size-14 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                <HugeiconsIcon
                                    icon={PackageReceiveIcon}
                                    size={24}
                                    aria-hidden="true"
                                />
                            </span>
                            <h2>{t('No Drops here')}</h2>
                            <p className="max-w-sm text-base text-muted-foreground">
                                {t(
                                    'Create a Drop whenever you need files from someone. They won’t need an account.',
                                )}
                            </p>
                            <Link
                                href={create()}
                                className={cn(buttonVariants(), 'mt-2')}
                            >
                                <HugeiconsIcon
                                    icon={Add01Icon}
                                    size={16}
                                    aria-hidden="true"
                                />
                                {t('New Drop')}
                            </Link>
                        </div>
                    ) : (
                        <div className="flex flex-col border-t">
                            {drops.data.map((drop) => (
                                <DropRow key={drop.id} drop={drop} />
                            ))}
                        </div>
                    )}
                    {drops.data.length > 0 && (
                        <Pagination page={drops} navigation={navigation} />
                    )}
                </div>
            </main>
        </Shell>
    );
}
