import {
    Alert02Icon,
    ArrowDown01Icon,
    ArrowRight01Icon,
    Copy01Icon,
    Download01Icon,
    Search01Icon,
    UserIcon,
    ViewIcon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { InfiniteScroll, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Avatar } from '@/components/avatar';
import { RadioPill } from '@/components/filemax';
import { Badge } from '@/components/ui/badge';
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
import { Skeleton } from '@/components/ui/skeleton';
import { toast } from '@/components/ui/toast';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { intlLocale, t, tChoice } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { exportMethod as exportActivity } from '@/routes/account/activity';
import { activity as activitySettings } from '@/routes/account/settings';
import { audit as organizationAudit } from '@/routes/organization';
import { exportMethod as exportOrganizationAudit } from '@/routes/organization/audit';
export type AuditFilters = {
    q: string;
    person: string;
    period: string;
    from: string | null;
    to: string | null;
    category: string;
    subject: string | null;
    mode: 'mine' | 'things';
    where: string;
};
export type AuditEvent = {
    id: string;
    event: string;
    category: string;
    category_label: string;
    at: string;
    before: string;
    /** The sentence names its own subject ("The invite expired"), so no person goes before it. */
    subject_first: boolean;
    item: string | null;
    after: string;
    flagged: boolean;
    details: string[];
    owner: string | null;
    changes: { name: string; before: string; after: string }[];
    actor: {
        type: 'user' | 'guest' | 'anonymous' | 'system';
        id: string | null;
        name: string;
        email: string | null;
        role: string | null;
        avatar_url: string | null;
        you: boolean;
        former: boolean;
    };
    via: string;
    token_name: string | null;
    ip_address: string | null;
    device: string | null;
    organization: { id: string; name: string } | null;
    subject_id: string | null;
};
export type AuditEvents = { data: AuditEvent[] };
type Option = { id: string; name: string };
type Meta = {
    filters: AuditFilters;
    periods: Record<string, string>;
    period_label: string;
    total: number;
};
export type OrganizationAudit = Meta & {
    people: Option[];
    categories: Record<string, string>;
};
export type Activity = Meta & { organizations: Option[] };

const defaults: AuditFilters = {
    q: '',
    person: 'all',
    period: '30',
    from: null,
    to: null,
    category: 'all',
    subject: null,
    mode: 'mine',
    where: 'all',
};
const cardClass = 'flex flex-col gap-5 rounded-xl border bg-background p-6';
const tableClass =
    'w-full min-w-135 border-separate border-spacing-0 text-sm [&_td]:border-b [&_td]:p-3 [&_td]:align-top [&_th]:border-b [&_th]:p-3 [&_th]:text-left [&_th]:font-normal [&_tbody_tr:last-child>*]:border-b-0 [&_thead_th]:pt-0 [&_thead_th]:text-[13px] [&_thead_th]:font-semibold [&_thead_th]:whitespace-nowrap [&_thead_th]:text-muted-foreground [&_tr>*:first-child]:pl-0 [&_tr>*:last-child]:pr-0';
const time = () =>
    new Intl.DateTimeFormat(intlLocale(), {
        hour: '2-digit',
        minute: '2-digit',
    });

/** Only the filters that differ from their defaults go in the URL. */
function query(filters: AuditFilters): Record<string, string> {
    return Object.fromEntries<string>(
        Object.entries(filters).filter(
            (entry): entry is [string, string] =>
                entry[1] !== null &&
                entry[1] !== defaults[entry[0] as keyof AuditFilters],
        ),
    );
}

function useFilterVisits(
    url: string,
    filters: AuditFilters,
    meta: 'audit' | 'activity',
) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => setSearch(filters.q), [filters.q]);
    useEffect(() => () => clearTimeout(timer.current), []);

    function visit(changes: Partial<AuditFilters>) {
        clearTimeout(timer.current);
        router.get(url, query({ ...filters, q: search, ...changes }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            // reset makes this a partial reload of events alone, so ask for the filters and counts too.
            only: [meta],
            reset: ['events'],
        });
    }

    return {
        search,
        visit,
        onSearch(value: string) {
            setSearch(value);
            clearTimeout(timer.current);
            timer.current = setTimeout(() => visit({ q: value }), 300);
        },
    };
}

export function OrganizationAuditLog({
    name,
    audit,
    events,
}: {
    name: string;
    audit: OrganizationAudit;
    events: AuditEvents;
}) {
    const { filters } = audit;
    const { search, visit, onSearch } = useFilterVisits(
        organizationAudit.url(),
        filters,
        'audit',
    );
    const [open, setOpen] = useState<AuditEvent | null>(null);

    return (
        <section aria-labelledby="audit-title" className={cardClass}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
                    <h2 id="audit-title" className="text-xl">
                        {t('Audit log')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'What happened in :name, who did it and from where: members, guests who received or sent files, and Filemax on its own. Kept for one year.',
                            { name },
                        )}
                    </p>
                </div>
                <ExportDialog
                    title={t('Export the audit log')}
                    url={(options) => exportOrganizationAudit.url(options)}
                    filters={filters}
                    total={audit.total}
                    periods={audit.periods}
                    note
                />
            </div>
            <div className="flex flex-wrap gap-3">
                <SearchBox
                    id="audit-search"
                    label={t('Search the audit log')}
                    placeholder={t('Search people, files, emails')}
                    value={search}
                    onChange={onSearch}
                />
                <Select
                    id="audit-person"
                    label={t('Person')}
                    value={filters.person}
                    onChange={(person) => visit({ person })}
                    className="md:w-46"
                >
                    <option value="all">{t('Everyone')}</option>
                    {audit.people.map((person) => (
                        <option key={person.id} value={person.id}>
                            {person.name}
                        </option>
                    ))}
                    <option value="guests">
                        {t('Guests: recipients and senders')}
                    </option>
                    <option value="system">{t('Filemax (automatic)')}</option>
                </Select>
                <Period
                    id="audit-period"
                    filters={filters}
                    periods={audit.periods}
                    onChange={visit}
                />
            </div>
            <div
                role="radiogroup"
                aria-label={t('Category')}
                className="-mx-6 flex [scrollbar-width:none] gap-2 overflow-x-auto px-6 py-0.5 md:mx-0 md:flex-wrap md:overflow-visible md:px-0"
            >
                {Object.entries({ all: t('All'), ...audit.categories })
                    .filter(([id]) => id !== 'account')
                    .map(([id, label]) => (
                        <span key={id} className="shrink-0">
                            <RadioPill
                                name="audit-category"
                                value={id}
                                checked={filters.category === id}
                                onChange={() => visit({ category: id })}
                            >
                                {label}
                            </RadioPill>
                        </span>
                    ))}
            </div>
            <Status meta={audit} visit={visit} />
            <EventList
                events={events}
                meta={audit}
                onOpen={setOpen}
                onClear={() =>
                    visit({
                        ...defaults,
                        period: filters.period,
                        from: filters.from,
                        to: filters.to,
                        q: '',
                    })
                }
                withActor="column"
            />
            <EventDialog
                event={open}
                onClose={() => setOpen(null)}
                pivots={(event) => [
                    event.actor.id && {
                        label: t('All of :name’s activity', {
                            name: event.actor.name ?? '',
                        }),
                        filters: { person: event.actor.id },
                    },
                    event.subject_id && {
                        label: event.item
                            ? t('Everything on :item', { item: event.item })
                            : t('Everything on this item'),
                        filters: { subject: event.subject_id },
                    },
                ]}
                onPivot={(changes) => {
                    setOpen(null);
                    visit({
                        ...defaults,
                        period: filters.period,
                        from: filters.from,
                        to: filters.to,
                        q: '',
                        ...changes,
                    });
                }}
            />
        </section>
    );
}

export function ActivityLog({
    activity,
    events,
}: {
    activity: Activity;
    events: AuditEvents;
}) {
    const { filters } = activity;
    const { search, visit, onSearch } = useFilterVisits(
        activitySettings.url(),
        filters,
        'activity',
    );
    const [open, setOpen] = useState<AuditEvent | null>(null);

    return (
        <section aria-labelledby="activity-title" className={cardClass}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
                    <h2 id="activity-title" className="text-xl">
                        {t('Your activity')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'What you did in Filemax: in Personal, in each organization you’re in, and on your account. Only you see this page. Admins of an organization see what you do there in its audit log.',
                        )}
                    </p>
                </div>
                <ExportDialog
                    title={t('Export your activity')}
                    url={(options) => exportActivity.url(options)}
                    filters={filters}
                    total={activity.total}
                    periods={activity.periods}
                />
            </div>
            <ToggleGroup
                aria-label={t('Show')}
                value={[filters.mode]}
                variant="status"
                size="lg"
                spacing={0.5}
                className="self-start rounded-lg bg-muted p-1"
                onValueChange={(values) => {
                    if (values[0])
                        visit({ mode: values[0] as AuditFilters['mode'] });
                }}
            >
                <ToggleGroupItem value="mine" className="h-10 px-3 md:h-9">
                    {t('Done by you')}
                </ToggleGroupItem>
                <ToggleGroupItem value="things" className="h-10 px-3 md:h-9">
                    {t('On your things')}
                </ToggleGroupItem>
            </ToggleGroup>
            <div className="flex flex-wrap gap-3">
                <SearchBox
                    id="activity-search"
                    label={t('Search your activity')}
                    placeholder={t('Search titles, people, emails')}
                    value={search}
                    onChange={onSearch}
                />
                <Select
                    id="activity-where"
                    label={t('Where')}
                    value={filters.where}
                    onChange={(where) => visit({ where })}
                    className="md:w-50"
                >
                    <option value="all">{t('Everywhere')}</option>
                    {activity.organizations.map((organization) => (
                        <option key={organization.id} value={organization.id}>
                            {organization.name}
                        </option>
                    ))}
                    <option value="account">{t('Your account')}</option>
                </Select>
                <Period
                    id="activity-period"
                    filters={filters}
                    periods={activity.periods}
                    onChange={visit}
                />
            </div>
            <Status
                meta={activity}
                visit={visit}
                intro={
                    filters.mode === 'things'
                        ? t(
                              'What other people, and Filemax on its own, did to your transfers, Drops, Drop link and Secrets.',
                          )
                        : undefined
                }
            />
            <EventList
                events={events}
                meta={activity}
                onOpen={setOpen}
                onClear={() =>
                    visit({
                        ...defaults,
                        mode: filters.mode,
                        period: filters.period,
                        from: filters.from,
                        to: filters.to,
                        q: '',
                    })
                }
                withActor={filters.mode === 'things' ? 'sentence' : 'none'}
            />
            <EventDialog
                event={open}
                onClose={() => setOpen(null)}
                pivots={(event) => [
                    event.subject_id && {
                        label: event.item
                            ? t('Everything on :item', { item: event.item })
                            : t('Everything on this item'),
                        filters: { subject: event.subject_id },
                    },
                ]}
                onPivot={(changes) => {
                    setOpen(null);
                    visit({
                        ...defaults,
                        mode: filters.mode,
                        period: filters.period,
                        from: filters.from,
                        to: filters.to,
                        q: '',
                        ...changes,
                    });
                }}
            />
        </section>
    );
}

function SearchBox({
    id,
    label,
    placeholder,
    value,
    onChange,
}: {
    id: string;
    label: string;
    placeholder: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <form
            role="search"
            className="relative min-w-0 flex-[1_1_240px]"
            onSubmit={(event) => event.preventDefault()}
        >
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <HugeiconsIcon
                icon={Search01Icon}
                size={18}
                aria-hidden="true"
                className="pointer-events-none absolute top-3.5 left-3 text-muted-foreground"
            />
            <input
                id={id}
                type="search"
                placeholder={placeholder}
                autoComplete="off"
                maxLength={200}
                className="w-full pl-10"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </form>
    );
}

function Select({
    id,
    label,
    value,
    onChange,
    className,
    children,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    className?: string;
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'relative inline-flex flex-[1_1_140px] md:flex-none',
                className,
            )}
        >
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <select
                id={id}
                className="w-full appearance-none pr-9"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                {children}
            </select>
            <HugeiconsIcon
                icon={ArrowDown01Icon}
                size={16}
                className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
        </span>
    );
}

/** A preset period, or two dates once "Choose dates…" is picked. The dates apply as soon as both make sense. */
function Period({
    id,
    filters,
    periods,
    onChange,
}: {
    id: string;
    filters: AuditFilters;
    periods: Record<string, string>;
    onChange: (changes: Partial<AuditFilters>) => void;
}) {
    const [choosing, setChoosing] = useState(filters.period === 'custom');
    const today = new Date().toLocaleDateString('en-CA');
    const [from, setFrom] = useState(
        filters.from ??
            new Date(Date.now() - 29 * 86_400_000).toLocaleDateString('en-CA'),
    );
    const [to, setTo] = useState(filters.to ?? today);

    function pick(nextFrom: string, nextTo: string) {
        setFrom(nextFrom);
        setTo(nextTo);
        if (nextFrom && nextTo && nextFrom <= nextTo) {
            onChange({ period: 'custom', from: nextFrom, to: nextTo });
        }
    }

    return (
        <>
            <Select
                id={id}
                label={t('Period')}
                value={choosing ? 'custom' : filters.period}
                onChange={(period) => {
                    setChoosing(period === 'custom');
                    if (period === 'custom') {
                        pick(from, to);
                    } else {
                        onChange({ period, from: null, to: null });
                    }
                }}
                className="md:w-40"
            >
                {Object.entries(periods).map(([value, label]) => (
                    <option key={value} value={value}>
                        {label}
                    </option>
                ))}
                <option value="custom">{t('Choose dates…')}</option>
            </Select>
            {choosing && (
                <div className="flex basis-full flex-wrap items-center gap-3">
                    <label className="flex items-center gap-2 text-sm">
                        {t('From')}
                        <input
                            type="date"
                            value={from}
                            max={to || today}
                            onChange={(event) => pick(event.target.value, to)}
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        {t('to')}
                        <input
                            type="date"
                            value={to}
                            min={from}
                            max={today}
                            onChange={(event) => pick(from, event.target.value)}
                        />
                    </label>
                </div>
            )}
        </>
    );
}

function Status({
    meta,
    visit,
    intro,
}: {
    meta: Meta;
    visit: (changes: Partial<AuditFilters>) => void;
    intro?: string;
}) {
    const { filters, total } = meta;
    const count = tChoice(':count event|:count events', total);

    return (
        <p role="status" className="m-0 text-sm text-muted-foreground">
            {intro ? `${intro} ` : ''}
            {filters.subject ? (
                <>
                    {t(':count on one item in :period.', {
                        count,
                        period: meta.period_label,
                    })}{' '}
                    <button
                        type="button"
                        className="font-semibold text-primary underline-offset-4 hover:underline"
                        onClick={() => visit({ subject: null })}
                    >
                        {t('Show everything')}
                    </button>
                </>
            ) : (
                t(':count in :period, newest first.', {
                    count,
                    period: meta.period_label,
                })
            )}
        </p>
    );
}

function isFiltered(filters: AuditFilters): boolean {
    return (
        filters.q !== '' ||
        filters.person !== 'all' ||
        filters.category !== 'all' ||
        filters.subject !== null ||
        filters.where !== 'all'
    );
}

function groupByDay(events: AuditEvent[]) {
    const groups: { key: string; label: string; events: AuditEvent[] }[] = [];
    for (const event of events) {
        const at = new Date(event.at);
        const key = at.toDateString();
        let group = groups.at(-1);
        if (group?.key !== key) {
            group = { key, label: dayLabel(at), events: [] };
            groups.push(group);
        }
        group.events.push(event);
    }

    return groups;
}

function dayLabel(at: Date): string {
    const day = new Intl.DateTimeFormat(intlLocale(), {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        ...(at.getFullYear() !== new Date().getFullYear() && {
            year: 'numeric',
        }),
    }).format(at);
    const days = Math.round(
        (new Date(at).setHours(0, 0, 0, 0) - new Date().setHours(0, 0, 0, 0)) /
            86_400_000,
    );

    return days === 0
        ? t('Today, :day', { day })
        : days === -1
          ? t('Yesterday, :day', { day })
          : day;
}

/**
 * Days of events, loading older ones as the end comes into view. On phones each event is one tappable row; wider,
 * a table with who did it in its own column, or, on "On your things", in the sentence.
 */
function EventList({
    events,
    meta,
    onOpen,
    onClear,
    withActor,
}: {
    events: AuditEvents;
    meta: Meta;
    onOpen: (event: AuditEvent) => void;
    onClear: () => void;
    withActor: 'column' | 'sentence' | 'none';
}) {
    if (events.data.length === 0) {
        return isFiltered(meta.filters) ? (
            <Empty
                title={t('No events match')}
                text={t('Try another person or category, or a longer period.')}
                action={
                    <Button variant="outline" onClick={onClear}>
                        {t('Clear filters')}
                    </Button>
                }
            />
        ) : (
            <Empty
                title={t('Nothing in :period', { period: meta.period_label })}
                text={t(
                    'Events show up here as people use Filemax. Try a longer period.',
                )}
            />
        );
    }

    return (
        <InfiniteScroll
            data="events"
            onlyNext
            preserveUrl
            buffer={600}
            className="flex flex-col gap-7"
            loading={() => <LoadingRows />}
            next={({ hasMore }) =>
                hasMore ? null : (
                    <p className="m-0 text-center text-sm text-muted-foreground">
                        {t('That’s everything from :period.', {
                            period: meta.period_label,
                        })}
                    </p>
                )
            }
        >
            {groupByDay(events.data).map((group) => (
                <div key={group.key} className="flex flex-col gap-1 md:gap-3">
                    <h3 className="m-0 text-sm font-semibold">{group.label}</h3>
                    <ul className="m-0 flex list-none flex-col p-0 md:hidden">
                        {group.events.map((event) => (
                            <li
                                key={event.id}
                                className="border-b last:border-b-0"
                            >
                                <button
                                    type="button"
                                    className="flex w-full items-start gap-3 py-3.5 text-left"
                                    aria-label={t('Details: :event', {
                                        event: sentence(event),
                                    })}
                                    onClick={() => onOpen(event)}
                                >
                                    {withActor !== 'none' && (
                                        <ActorMark event={event} />
                                    )}
                                    <span className="flex min-w-0 flex-1 flex-col gap-1">
                                        <span className="flex justify-between gap-3 text-[13px]">
                                            <span className="font-semibold wrap-anywhere">
                                                {withActor === 'column'
                                                    ? event.actor.name
                                                    : (event.organization
                                                          ?.name ??
                                                      t('Your account'))}
                                            </span>
                                            <span className="text-muted-foreground tabular-nums">
                                                {time().format(
                                                    new Date(event.at),
                                                )}
                                            </span>
                                        </span>
                                        <Line
                                            event={event}
                                            withActor={withActor === 'sentence'}
                                        />
                                        <Meta
                                            event={event}
                                            owner={withActor === 'column'}
                                        />
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    <table className={cn(tableClass, 'hidden md:table')}>
                        <thead>
                            <tr>
                                <th scope="col" className="w-[9%]">
                                    {t('Time')}
                                </th>
                                {withActor === 'column' && (
                                    <th scope="col" className="w-[29%]">
                                        {t('Who')}
                                    </th>
                                )}
                                <th scope="col">{t('What happened')}</th>
                                {withActor !== 'column' && (
                                    <th scope="col" className="w-[24%]">
                                        {t('Where')}
                                    </th>
                                )}
                                <th scope="col" className="w-12">
                                    <span className="sr-only">
                                        {t('Details')}
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {group.events.map((event) => (
                                <tr key={event.id}>
                                    <td className="pt-3.5! text-muted-foreground tabular-nums">
                                        {time().format(new Date(event.at))}
                                    </td>
                                    {withActor === 'column' && (
                                        <td>
                                            <div className="flex min-w-0 items-start gap-2.5">
                                                <ActorMark event={event} />
                                                <span className="flex min-w-0 flex-col">
                                                    <span className="font-semibold wrap-anywhere">
                                                        {event.actor.name}
                                                    </span>
                                                    <span className="text-[13px] wrap-anywhere text-muted-foreground">
                                                        {actorNote(event)}
                                                    </span>
                                                </span>
                                            </div>
                                        </td>
                                    )}
                                    <td>
                                        <div className="flex min-w-0 flex-col gap-1">
                                            <Line
                                                event={event}
                                                withActor={
                                                    withActor === 'sentence'
                                                }
                                            />
                                            <Meta
                                                event={event}
                                                owner={withActor === 'column'}
                                            />
                                        </div>
                                    </td>
                                    {withActor !== 'column' && (
                                        <td className="wrap-anywhere">
                                            {event.organization?.name ??
                                                t('Your account')}
                                        </td>
                                    )}
                                    <td className="pt-1.5!">
                                        <Button
                                            variant="ghost"
                                            size="icon-sm"
                                            className="size-9 text-muted-foreground"
                                            aria-label={t('Details: :event', {
                                                event: sentence(event),
                                            })}
                                            onClick={() => onOpen(event)}
                                        >
                                            <HugeiconsIcon
                                                icon={ArrowRight01Icon}
                                                size={17}
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ))}
        </InfiniteScroll>
    );
}

function Empty({
    title,
    text,
    action,
}: {
    title: string;
    text: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed px-6 py-12 text-center">
            <span className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <HugeiconsIcon
                    icon={Search01Icon}
                    size={22}
                    aria-hidden="true"
                />
            </span>
            <p className="m-0 font-semibold">{title}</p>
            <p className="m-0 text-sm text-muted-foreground">{text}</p>
            {action}
        </div>
    );
}

function LoadingRows() {
    return (
        <div
            className="flex flex-col gap-1"
            aria-label={t('Loading older events')}
        >
            {[0, 1].map((row) => (
                <div
                    key={row}
                    className="flex items-start gap-3 border-b py-3.5 last:border-b-0"
                >
                    <Skeleton className="size-8 shrink-0 rounded-full" />
                    <div className="flex flex-1 flex-col gap-2 pt-1">
                        <Skeleton className="h-3.5 w-3/5" />
                        <Skeleton className="h-3 w-2/5" />
                    </div>
                </div>
            ))}
            <p className="m-0 pt-2 text-center text-sm text-muted-foreground">
                {t('Loading older events as you scroll')}
            </p>
        </div>
    );
}

/** On "On your things" the sentence says who: "anna@client.com downloaded …". Sentences about Filemax's own work don't. */
function actorInSentence(event: AuditEvent): string | null {
    return event.actor.type === 'system' ||
        event.subject_first ||
        event.before === ''
        ? null
        : event.actor.name;
}

function sentence(event: AuditEvent, withActor = false): string {
    const actor = withActor ? actorInSentence(event) : null;
    const before = actor
        ? `${actor} ${event.before.charAt(0).toLowerCase()}${event.before.slice(1)}`
        : event.before;

    return `${before}${event.item ?? ''}${event.after}`;
}

function Line({ event, withActor }: { event: AuditEvent; withActor: boolean }) {
    const actor = withActor ? actorInSentence(event) : null;

    return (
        <span className="block wrap-anywhere">
            {event.flagged && (
                <span
                    title={t('Worth a look')}
                    className="mr-1.5 inline-flex align-[-3px] text-amber-600"
                >
                    <HugeiconsIcon
                        icon={Alert02Icon}
                        size={16}
                        aria-hidden="true"
                    />
                    <span className="sr-only">{t('Worth a look:')} </span>
                </span>
            )}
            {actor
                ? `${actor} ${event.before.charAt(0).toLowerCase()}${event.before.slice(1)}`
                : event.before}
            {event.item && (
                <strong className="font-semibold">{event.item}</strong>
            )}
            {event.after}
        </span>
    );
}

function Meta({ event, owner }: { event: AuditEvent; owner: boolean }) {
    const parts = [
        ...event.details,
        ...event.changes.map(
            (change) => `${change.name} ${change.before} → ${change.after}`,
        ),
        owner && event.owner ? t('Owner :name', { name: event.owner }) : null,
    ].filter(Boolean);

    return (
        <span className="block text-[13px] wrap-anywhere text-muted-foreground">
            {parts.join(' · ')}
            <Badge
                variant="secondary"
                className={cn('align-[1px]', parts.length > 0 && 'ml-1.5')}
            >
                {[event.via, event.token_name].filter(Boolean).join(' · ')}
            </Badge>
        </span>
    );
}

function actorNote(event: AuditEvent): string {
    const { actor } = event;
    switch (actor.type) {
        case 'user':
            return actor.former
                ? t('Former member')
                : [actor.role, actor.you && t('you')]
                      .filter(Boolean)
                      .join(' · ');
        case 'guest':
            return actor.email && actor.email !== actor.name
                ? `${t('Guest')} · ${actor.email}`
                : t('Guest');
        case 'anonymous':
            return event.ip_address ?? t('Guest');
        default:
            return t('Automatic');
    }
}

function ActorMark({ event }: { event: AuditEvent }) {
    const { actor } = event;
    if (actor.type === 'system') {
        return (
            <span
                aria-hidden="true"
                className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
            >
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none">
                    <path
                        d="M12 19V6M7 11l5-5 5 5"
                        stroke="currentColor"
                        strokeWidth="2.6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                    />
                </svg>
            </span>
        );
    }

    if (actor.type === 'anonymous') {
        return (
            <span
                aria-hidden="true"
                className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <HugeiconsIcon icon={UserIcon} size={15} />
            </span>
        );
    }

    return (
        <Avatar
            name={actor.name}
            url={actor.avatar_url}
            className={cn(
                !actor.you && 'border-transparent bg-muted text-foreground',
                actor.former &&
                    'border-dashed border-slate-400 bg-transparent text-muted-foreground',
                actor.type === 'guest' && 'bg-amber-100 text-amber-800',
            )}
        />
    );
}

function EventDialog({
    event,
    onClose,
    pivots,
    onPivot,
}: {
    event: AuditEvent | null;
    onClose: () => void;
    pivots: (
        event: AuditEvent,
    ) => (
        | false
        | null
        | ''
        | { label: string; filters: Partial<AuditFilters> }
    )[];
    onPivot: (filters: Partial<AuditFilters>) => void;
}) {
    // Kept while the dialog animates out.
    const [shown, setShown] = useState(event);
    useEffect(() => {
        if (event) setShown(event);
    }, [event]);

    type Fact = [string, ReactNode] | null;
    const facts = shown
        ? (
              [
                  [
                      t('When'),
                      new Intl.DateTimeFormat(intlLocale(), {
                          dateStyle: 'full',
                          timeStyle: 'medium',
                      }).format(new Date(shown.at)),
                  ],
                  [
                      t('Who'),
                      [
                          shown.actor.name,
                          shown.actor.email !== shown.actor.name &&
                              shown.actor.email,
                          shown.actor.role,
                      ]
                          .filter(Boolean)
                          .join(' · '),
                  ],
                  [
                      t('Organization'),
                      shown.organization?.name ?? t('Your account'),
                  ],
                  shown.owner ? [t('Owner'), shown.owner] : null,
                  [
                      t('Via'),
                      [shown.via, shown.token_name, shown.device]
                          .filter(Boolean)
                          .join(' · '),
                  ],
                  shown.ip_address
                      ? [
                            t('IP address'),
                            <span className="tabular-nums">
                                {shown.ip_address}
                            </span>,
                        ]
                      : null,
                  [t('Event ID'), <CopyId id={shown.id} />],
              ] satisfies Fact[] as Fact[]
          ).filter((fact) => fact !== null)
        : [];
    const links = shown ? pivots(shown).filter((pivot) => !!pivot) : [];

    return (
        <Dialog
            open={event !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="sm:max-w-2xl">
                {shown && (
                    <>
                        <DialogHeader>
                            <Badge>{shown.category_label}</Badge>
                            <DialogTitle>{sentence(shown)}</DialogTitle>
                            {shown.details.length > 0 && (
                                <DialogDescription>
                                    {shown.details.join(' · ')}
                                </DialogDescription>
                            )}
                        </DialogHeader>
                        <div className="flex min-w-0 flex-col gap-6">
                            {shown.changes.length > 0 && (
                                <div className="overflow-x-auto">
                                    <table
                                        className={cn(tableClass, 'min-w-0')}
                                    >
                                        <thead>
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="w-[52%]"
                                                >
                                                    {t('Setting')}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="w-[24%]"
                                                >
                                                    {t('Before')}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="w-[24%]"
                                                >
                                                    {t('After')}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {shown.changes.map((change) => (
                                                <tr key={change.name}>
                                                    <th
                                                        scope="row"
                                                        className="font-medium!"
                                                    >
                                                        {change.name}
                                                    </th>
                                                    <td className="wrap-anywhere text-muted-foreground line-through decoration-slate-400">
                                                        {change.before}
                                                    </td>
                                                    <td className="font-semibold wrap-anywhere">
                                                        {change.after}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <dl className="m-0 grid grid-cols-[120px_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-sm">
                                {facts.map(([term, value]) => (
                                    <div key={term} className="contents">
                                        <dt className="text-muted-foreground">
                                            {term}
                                        </dt>
                                        <dd className="m-0 wrap-anywhere">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                            {links.length > 0 && (
                                <div className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                                    {links.map((link) => (
                                        <button
                                            key={link.label}
                                            type="button"
                                            className="text-left font-semibold text-primary underline-offset-4 hover:underline"
                                            onClick={() =>
                                                onPivot(link.filters)
                                            }
                                        >
                                            {link.label}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                        <DialogFooter>
                            <DialogClose render={<Button variant="outline" />}>
                                {t('Close')}
                            </DialogClose>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

function CopyId({ id }: { id: string }) {
    return (
        <span className="flex items-center gap-1">
            <span className="font-mono text-[13px] break-all">{id}</span>
            <Button
                variant="ghost"
                size="icon-sm"
                aria-label={t('Copy event ID')}
                onClick={async () => {
                    try {
                        await navigator.clipboard.writeText(id);
                        toast.add({ title: t('Event ID copied') });
                    } catch {
                        toast.add({
                            title: t('Couldn’t copy the event ID'),
                            description: t('Select it and copy it instead.'),
                        });
                    }
                }}
            >
                <HugeiconsIcon icon={Copy01Icon} size={16} aria-hidden="true" />
            </Button>
        </span>
    );
}

function ExportDialog({
    title,
    url,
    filters,
    total,
    periods,
    note = false,
}: {
    title: string;
    url: (options: { query: Record<string, string> }) => string;
    filters: AuditFilters;
    total: number;
    periods: Record<string, string>;
    note?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [scope, setScope] = useState<'filtered' | 'all'>('filtered');
    const [period, setPeriod] = useState(
        filters.period === 'custom' ? 'filters' : filters.period,
    );
    const filtered = isFiltered(filters);
    const exportFilters: AuditFilters =
        period === 'filters'
            ? filters
            : { ...filters, period, from: null, to: null };
    const href = url({
        query: {
            ...query(exportFilters),
            ...(scope === 'all' && filtered && { scope: 'all' }),
        },
    });

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (next) {
                    setScope('filtered');
                    setPeriod(
                        filters.period === 'custom'
                            ? 'filters'
                            : filters.period,
                    );
                }
            }}
        >
            <DialogTrigger render={<Button variant="outline" />}>
                <HugeiconsIcon
                    icon={Download01Icon}
                    size={16}
                    aria-hidden="true"
                />
                {t('Export CSV')}
            </DialogTrigger>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'A CSV file that opens in Excel or Numbers, one row per event, times in Rome time.',
                        )}
                    </DialogDescription>
                </DialogHeader>
                <div className="flex flex-col gap-5">
                    {filtered && (
                        <fieldset>
                            <legend className="mb-2.5 text-sm font-semibold">
                                {t('Events')}
                            </legend>
                            <div className="flex flex-col gap-3">
                                {(
                                    [
                                        [
                                            'filtered',
                                            t('The ones your filters show'),
                                            tChoice(
                                                ':count event now|:count events now',
                                                total,
                                            ),
                                        ],
                                        [
                                            'all',
                                            t('Everything in the period'),
                                            t('Every person and category'),
                                        ],
                                    ] as const
                                ).map(([value, label, hint]) => (
                                    <label
                                        key={value}
                                        className="flex cursor-pointer flex-col gap-1 rounded-lg border border-input p-4 has-checked:border-primary has-checked:bg-primary/5 has-checked:ring-1 has-checked:ring-primary has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary"
                                    >
                                        <span className="flex items-center justify-between gap-3">
                                            <strong className="text-base">
                                                {label}
                                            </strong>
                                            <input
                                                type="radio"
                                                name="export-scope"
                                                value={value}
                                                checked={scope === value}
                                                onChange={() => setScope(value)}
                                            />
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {hint}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    <div className="flex flex-col gap-2">
                        <label
                            htmlFor="export-period"
                            className="text-sm font-semibold"
                        >
                            {t('Period')}
                        </label>
                        <span className="relative inline-flex">
                            <select
                                id="export-period"
                                className="w-full appearance-none pr-9"
                                value={period}
                                onChange={(event) =>
                                    setPeriod(event.target.value)
                                }
                            >
                                {filters.period === 'custom' && (
                                    <option value="filters">
                                        {t(':from to :to', {
                                            from: filters.from ?? '',
                                            to: filters.to ?? '',
                                        })}
                                    </option>
                                )}
                                {Object.entries(periods).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {value === '365'
                                                ? t(
                                                      'Last year, all that’s kept',
                                                  )
                                                : label}
                                        </option>
                                    ),
                                )}
                            </select>
                            <HugeiconsIcon
                                icon={ArrowDown01Icon}
                                size={16}
                                className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </span>
                    </div>
                    <p className="m-0 text-sm text-slate-700">
                        <strong className="text-foreground">
                            {t('Columns:')}
                        </strong>{' '}
                        {t(
                            'time, person, email, role, event, item, details, organization, via, IP address, device, event ID.',
                        )}
                    </p>
                    {note && (
                        <p className="m-0 flex items-start gap-3 rounded-lg bg-muted px-4 py-3.5 text-sm text-slate-700">
                            <HugeiconsIcon
                                icon={ViewIcon}
                                size={18}
                                className="shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                {t(
                                    'Exports are recorded in the audit log too, so the other admins can see who downloaded what.',
                                )}
                            </span>
                        </p>
                    )}
                </div>
                <DialogFooter>
                    <DialogClose render={<Button variant="outline" />}>
                        {t('Cancel')}
                    </DialogClose>
                    <a
                        href={href}
                        download
                        className={buttonVariants()}
                        onClick={() => setOpen(false)}
                    >
                        <HugeiconsIcon
                            icon={Download01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {t('Download CSV')}
                    </a>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
