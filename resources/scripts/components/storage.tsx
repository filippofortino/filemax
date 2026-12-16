import { Clock01Icon, UserIcon } from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Link } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Avatar } from '@/components/avatar';
import { OrganizationMark } from '@/components/filemax';
import { buttonVariants } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { bytes, date } from '@/lib/format';
import { intlLocale, t, tChoice, tx } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { switchMethod as switchOrganization } from '@/routes/organizations';
import { show as showReceived } from '@/routes/received';
import { index as myTransfers } from '@/routes/transfers';
import { show as showTransfer } from '@/routes/transfers';
type Kind = 'transfer' | 'expired' | 'drop';
type Part = { size: number; files: number };
type Summary = {
    total: number;
    files: number;
    zips: number;
    transfers: Part;
    expired: Part;
    drops: Part;
    freeing: { week: number; month: number };
};
type Item = {
    id: string;
    title: string;
    kind: Kind;
    size: number;
    expires_at: string | null;
    deletes_at: string | null;
};
type HistoryPoint = { date: string; transfers: number; drops: number };

export type OrganizationStorageUsage = {
    summary: Summary;
    members: {
        id: string;
        name: string;
        avatar_url: string | null;
        you: boolean;
        transfers: number;
        drops: number;
    }[];
    former: { count: number; transfers: number; drops: number };
    largest: (Item & { owner: string; former: boolean })[];
    history: HistoryPoint[];
};
export type MemberStorageUsage = {
    organization: { name: string; personal: boolean };
    summary: Summary;
    largest: (Item & { sender_name: string | null })[];
    others: {
        id: string;
        name: string;
        personal: boolean;
        logo_url: string | null;
        size: number;
    }[];
};

const swatches: Record<Kind, string> = {
    transfer: 'bg-primary',
    expired: 'bg-blue-200',
    drop: 'bg-amber-600',
};
const kindLabel = (kind: Kind) =>
    ({
        transfer: () => t('Transfer'),
        expired: () => t('Expired transfer'),
        drop: () => t('Drop'),
    })[kind]();
const kindPlural = (kind: Kind) =>
    ({
        transfer: () => t('Transfers'),
        expired: () => t('Expired transfers'),
        drop: () => t('Drops'),
    })[kind]();
const cardClass = 'flex flex-col gap-5 rounded-xl border bg-background p-6';
const tableClass =
    'w-full min-w-135 border-separate border-spacing-0 text-[13px] sm:min-w-0 sm:text-sm [&_td]:border-b [&_td]:p-3 [&_th]:border-b [&_th]:p-3 [&_th]:text-left [&_th]:font-normal [&_tbody_tr:last-child>*]:border-slate-300 [&_tfoot_tr>*]:border-b-0 [&_tfoot_tr>*]:font-semibold [&_thead_th]:pt-0 [&_thead_th]:text-[13px] [&_thead_th]:font-semibold [&_thead_th]:whitespace-nowrap [&_thead_th]:text-muted-foreground [&_tr>*:first-child]:pl-0 [&_tr>*:last-child]:pr-0';
const numberClass = 'text-right whitespace-nowrap tabular-nums';

// One decimal, as storage figures read at a glance; elsewhere sizes keep two.
const size = (value: number) => bytes(value, 1);
const share = (part: number, total: number) =>
    total > 0 ? (part / total) * 100 : 0;

function Swatch({ kind }: { kind: Kind }) {
    return (
        <span
            aria-hidden="true"
            className={cn('size-2.5 shrink-0 rounded-[3px]', swatches[kind])}
        />
    );
}

function Heading({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <h2 id={id} className="text-xl">
                {title}
            </h2>
            <p className="text-sm text-muted-foreground">{children}</p>
        </div>
    );
}

function SummaryCard({
    title,
    description,
    summary,
    hints,
    note,
}: {
    title: string;
    description: string;
    summary: Summary;
    hints: Record<Kind, string>;
    note: ReactNode;
}) {
    const parts = (['transfer', 'expired', 'drop'] as const).map((kind) => ({
        kind,
        ...summary[
            (
                {
                    transfer: 'transfers',
                    expired: 'expired',
                    drop: 'drops',
                } as const
            )[kind]
        ],
    }));

    return (
        <section aria-labelledby="storage-title" className={cardClass}>
            <Heading id="storage-title" title={title}>
                {description}
            </Heading>
            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <strong className="font-heading text-[40px] leading-[1.05] font-bold tracking-[-0.02em] whitespace-nowrap tabular-nums sm:text-[44px]">
                    {size(summary.total)}
                </strong>
                <span className="text-sm text-muted-foreground">
                    {summary.zips > 0
                        ? tChoice(
                              'in :count file, including :size of zip downloads|in :count files, including :size of zip downloads',
                              summary.files,
                              { size: size(summary.zips) },
                          )
                        : tChoice(
                              'in :count file|in :count files',
                              summary.files,
                          )}
                </span>
            </div>
            <div
                role="img"
                aria-label={parts
                    .map(
                        (part) => `${kindPlural(part.kind)} ${size(part.size)}`,
                    )
                    .join(', ')}
                className="flex h-3 gap-0.5 overflow-hidden rounded-full bg-muted"
            >
                {parts.map(
                    (part) =>
                        part.size > 0 && (
                            <span
                                key={part.kind}
                                className={swatches[part.kind]}
                                style={{
                                    width: `${share(part.size, summary.total)}%`,
                                }}
                            />
                        ),
                )}
            </div>
            <dl className="grid gap-4 sm:grid-cols-3">
                {parts.map((part) => (
                    <div
                        key={part.kind}
                        className="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-0.5 sm:flex-col sm:flex-nowrap sm:items-stretch"
                    >
                        <dt className="flex w-full items-center gap-2 text-sm font-semibold">
                            <Swatch kind={part.kind} />
                            {kindPlural(part.kind)}
                        </dt>
                        <dd>
                            <span className="text-xl font-semibold whitespace-nowrap tabular-nums">
                                {size(part.size)}
                            </span>{' '}
                            <span className="text-sm text-muted-foreground">
                                {Math.round(share(part.size, summary.total))}%
                            </span>
                        </dd>
                        <dd className="text-sm text-muted-foreground">
                            {tChoice(':count file|:count files', part.files)}
                            {part.files > 0 && hints[part.kind]}
                        </dd>
                    </div>
                ))}
            </dl>
            {summary.freeing.month > 0 && (
                <p className="flex items-start gap-3 rounded-lg bg-muted px-4 py-3.5 text-sm text-slate-700">
                    <HugeiconsIcon
                        icon={Clock01Icon}
                        size={18}
                        aria-hidden="true"
                        className="mt-px shrink-0"
                    />
                    <span className="[&_strong]:text-foreground">{note}</span>
                </p>
            )}
        </section>
    );
}

function LargestItems<T extends Item>({
    title,
    description,
    items,
    describe,
}: {
    title: string;
    description: string;
    items: T[];
    describe: (item: T) => ReactNode;
}) {
    return (
        <section aria-labelledby="largest-title" className={cardClass}>
            <Heading id="largest-title" title={title}>
                {description}
            </Heading>
            {items.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('Nothing is stored right now.')}
                </p>
            ) : (
                <div className="overflow-x-auto">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th scope="col" className="w-[46%]">
                                    {t('Item')}
                                </th>
                                <th scope="col" className="w-[25%]">
                                    {t('Type')}
                                </th>
                                <th scope="col" className="w-[12%] text-right!">
                                    {t('Size')}
                                </th>
                                <th scope="col" className="w-[17%] text-right!">
                                    {t('Deleted on')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((item) => (
                                <tr key={item.id}>
                                    <th scope="row">
                                        <div className="flex min-w-0 flex-col gap-0.5">
                                            {describe(item)}
                                        </div>
                                    </th>
                                    <td>
                                        <span className="inline-flex items-center gap-2 whitespace-nowrap">
                                            <Swatch kind={item.kind} />
                                            {kindLabel(item.kind)}
                                        </span>
                                    </td>
                                    <td
                                        className={cn(
                                            numberClass,
                                            'font-semibold',
                                        )}
                                    >
                                        {size(item.size)}
                                    </td>
                                    <td className={numberClass}>
                                        {date(item.deletes_at)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

/** A round step that splits the chart into about four rows, in the same 1000-based units as size(). */
function tickStep(peak: number): number {
    const rough = Math.max(peak, 1) / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    // Never below one byte, so an empty chart still labels whole bytes.
    return Math.max(
        1,
        ([1, 2, 2.5, 5, 10].find((m) => m * power >= rough) ?? 10) * power,
    );
}

const shortDate = (value: string) =>
    new Intl.DateTimeFormat(intlLocale(), {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(`${value}T00:00:00Z`));

function Trend({ history }: { history: HistoryPoint[] }) {
    const [range, setRange] = useState(90);
    const points = history.slice(-range);
    const totals = points.map((point) => point.transfers + point.drops);
    const step = tickStep(Math.max(...totals));
    const max = Math.max(step, Math.ceil(Math.max(...totals) / step) * step);
    const x = (index: number) =>
        ((index / Math.max(points.length - 1, 1)) * 1000).toFixed(1);
    const y = (value: number) => (300 - (value / max) * 300).toFixed(1);
    const dropsTop = points.map((point, i) => `${x(i)},${y(point.drops)}`);
    const totalTop = points.map(
        (point, i) => `${x(i)},${y(point.transfers + point.drops)}`,
    );
    const first = totals[0] ?? 0;
    const now = totals.at(-1) ?? 0;
    const change = now - first;
    const span =
        range === 365 ? t('a year') : t(':count days', { count: range });
    const months = points.flatMap((point, i) => {
        const day = new Date(`${point.date}T00:00:00Z`);
        const left = (i / Math.max(points.length - 1, 1)) * 100;
        const show =
            range === 30
                ? i % 7 === 4
                : day.getUTCDate() === 1 &&
                  (range === 90 || day.getUTCMonth() % 2 === 0);
        return show && left >= 5 && left <= 95
            ? [
                  {
                      left,
                      label:
                          range === 30
                              ? shortDate(point.date)
                              : new Intl.DateTimeFormat(intlLocale(), {
                                    month: 'short',
                                    timeZone: 'UTC',
                                }).format(day),
                  },
              ]
            : [];
    });
    const ticks = Array.from(
        { length: Math.round(max / step) + 1 },
        (_, i) => i * step,
    );

    return (
        <section aria-labelledby="trend-title" className={cardClass}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading
                    id="trend-title"
                    title={
                        change === 0
                            ? t('No change in :span', { span })
                            : change > 0
                              ? t('Up :size in :span', {
                                    size: size(Math.abs(change)),
                                    span,
                                })
                              : t('Down :size in :span', {
                                    size: size(Math.abs(change)),
                                    span,
                                })
                    }
                >
                    {t(
                        ':now today, from :first on :date. Stored at the end of each day.',
                        {
                            now: size(now),
                            first: size(first),
                            date: points[0] ? shortDate(points[0].date) : '—',
                        },
                    )}
                </Heading>
                <ToggleGroup
                    aria-label={t('Period')}
                    value={[String(range)]}
                    variant="status"
                    size="lg"
                    spacing={0.5}
                    className="rounded-lg bg-muted p-1"
                    onValueChange={(values) => {
                        if (values[0]) setRange(Number(values[0]));
                    }}
                >
                    {[
                        [30, t('30 days')],
                        [90, t('90 days')],
                        [365, t('1 year')],
                    ].map(([value, label]) => (
                        <ToggleGroupItem
                            key={value}
                            value={String(value)}
                            className="h-10 px-3 md:h-9"
                        >
                            {label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
            </div>
            <div
                role="img"
                aria-label={t(
                    'Storage over the last :span: from :first to :now.',
                    { span, first: size(first), now: size(now) },
                )}
                className="grid grid-cols-[auto_minmax(0,1fr)] grid-rows-[180px_auto] gap-x-3 gap-y-2 sm:grid-rows-[220px_auto]"
            >
                <div
                    aria-hidden="true"
                    className="relative w-11 text-[13px] text-muted-foreground sm:w-13"
                >
                    {ticks.map((tick) => (
                        <span
                            key={tick}
                            className="absolute right-0 -translate-y-1/2 whitespace-nowrap tabular-nums"
                            style={{ top: `${100 - (tick / max) * 100}%` }}
                        >
                            {/* Zero takes the unit of the other ticks. */}
                            {tick === 0
                                ? size(step).replace(/[\d.,]+/, '0')
                                : size(tick)}
                        </span>
                    ))}
                </div>
                <div
                    aria-hidden="true"
                    className="relative border-b border-slate-300"
                >
                    {ticks.map((tick) => (
                        <span
                            key={tick}
                            className="absolute inset-x-0 border-t"
                            style={{ top: `${100 - (tick / max) * 100}%` }}
                        />
                    ))}
                    <svg
                        viewBox="0 0 1000 300"
                        preserveAspectRatio="none"
                        className="absolute inset-0 size-full overflow-visible"
                    >
                        <path
                            d={`M0,300 L${dropsTop.join(' L')} L1000,300 Z`}
                            className="fill-amber-600/85"
                        />
                        <path
                            d={`M${totalTop.join(' L')} L${[...dropsTop].reverse().join(' L')} Z`}
                            className="fill-primary/85"
                        />
                        <path
                            d={`M${totalTop.join(' L')}`}
                            fill="none"
                            strokeWidth={2}
                            vectorEffect="non-scaling-stroke"
                            className="stroke-primary"
                        />
                    </svg>
                    <span
                        className="absolute -right-1.25 size-2.5 -translate-y-1/2 rounded-full border-2 border-white bg-primary"
                        style={{ top: `${100 - (now / max) * 100}%` }}
                    />
                </div>
                <div
                    aria-hidden="true"
                    className="relative col-start-2 h-5 text-[13px] text-muted-foreground"
                >
                    {months.map((month) => (
                        <span
                            key={month.left}
                            className="absolute top-0 -translate-x-1/2 whitespace-nowrap"
                            style={{ left: `${month.left}%` }}
                        >
                            {month.label}
                        </span>
                    ))}
                </div>
            </div>
            <div className="flex flex-wrap gap-x-5 gap-y-2 text-[13px] text-muted-foreground">
                <span className="inline-flex items-center gap-2">
                    <Swatch kind="transfer" />
                    {t('Transfers, expired ones included')}
                </span>
                <span className="inline-flex items-center gap-2">
                    <Swatch kind="drop" />
                    {t('Drops')}
                </span>
            </div>
        </section>
    );
}

function ShareCell({ part, total }: { part: number; total: number }) {
    const percent = share(part, total);

    return (
        <td>
            <div className="flex items-center justify-end gap-2.5">
                <span className="h-1.5 w-14 overflow-hidden rounded-full bg-muted">
                    <span
                        className="block h-full rounded-full bg-primary"
                        style={{ width: `${percent}%` }}
                    />
                </span>
                <span className="tabular-nums">{percent.toFixed(1)}%</span>
            </div>
        </td>
    );
}

function Amount({ value }: { value: number }) {
    return (
        <td className={cn(numberClass, value === 0 && 'text-muted-foreground')}>
            {value === 0 ? t('None') : size(value)}
        </td>
    );
}

function ByMember({ storage }: { storage: OrganizationStorageUsage }) {
    const total = storage.summary.total;
    const top = storage.members[0];
    const totals = {
        transfers:
            storage.members.reduce((sum, row) => sum + row.transfers, 0) +
            storage.former.transfers,
        drops:
            storage.members.reduce((sum, row) => sum + row.drops, 0) +
            storage.former.drops,
    };

    return (
        <section aria-labelledby="members-title" className={cardClass}>
            <Heading id="members-title" title={t('By member')}>
                {top && top.transfers + top.drops > 0
                    ? `${
                          top.you
                              ? t(
                                    'You keep the most, :percent% of the total.',
                                    {
                                        percent: Math.round(
                                            share(
                                                top.transfers + top.drops,
                                                total,
                                            ),
                                        ),
                                    },
                                )
                              : t(
                                    ':name keeps the most, :percent% of the total.',
                                    {
                                        name: top.name,
                                        percent: Math.round(
                                            share(
                                                top.transfers + top.drops,
                                                total,
                                            ),
                                        ),
                                    },
                                )
                      } `
                    : ''}
                {t('People who left still count until their files expire.')}
            </Heading>
            <div className="overflow-x-auto">
                <table className={tableClass}>
                    <thead>
                        <tr>
                            <th scope="col" className="w-[38%]">
                                {t('Member')}
                            </th>
                            <th scope="col" className="w-[15%] text-right!">
                                {t('Transfers')}
                            </th>
                            <th scope="col" className="w-[13%] text-right!">
                                {t('Drops')}
                            </th>
                            <th scope="col" className="w-[14%] text-right!">
                                {t('Total')}
                            </th>
                            <th scope="col" className="w-[20%] text-right!">
                                {t('Share')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {storage.members.map((member) => (
                            <tr key={member.id}>
                                <th scope="row">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <Avatar
                                            name={member.name}
                                            url={member.avatar_url}
                                            className="border-transparent bg-muted font-semibold text-foreground"
                                        />
                                        <span className="wrap-anywhere">
                                            {member.name}
                                            {member.you && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    {t('(you)')}
                                                </span>
                                            )}
                                        </span>
                                    </div>
                                </th>
                                <Amount value={member.transfers} />
                                <Amount value={member.drops} />
                                <td
                                    className={cn(numberClass, 'font-semibold')}
                                >
                                    {size(member.transfers + member.drops)}
                                </td>
                                <ShareCell
                                    part={member.transfers + member.drops}
                                    total={total}
                                />
                            </tr>
                        ))}
                        {storage.former.count > 0 && (
                            <tr>
                                <th scope="row">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <span
                                            aria-hidden="true"
                                            className="inline-flex size-8 shrink-0 items-center justify-center rounded-full border border-dashed border-slate-300 text-muted-foreground"
                                        >
                                            <HugeiconsIcon
                                                icon={UserIcon}
                                                size={16}
                                            />
                                        </span>
                                        <span>
                                            {tChoice(
                                                ':count former member|:count former members',
                                                storage.former.count,
                                            )}
                                            <span className="block text-[13px] text-muted-foreground">
                                                {t('Until their files expire')}
                                            </span>
                                        </span>
                                    </div>
                                </th>
                                <Amount value={storage.former.transfers} />
                                <Amount value={storage.former.drops} />
                                <td
                                    className={cn(numberClass, 'font-semibold')}
                                >
                                    {size(
                                        storage.former.transfers +
                                            storage.former.drops,
                                    )}
                                </td>
                                <ShareCell
                                    part={
                                        storage.former.transfers +
                                        storage.former.drops
                                    }
                                    total={total}
                                />
                            </tr>
                        )}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">{t('Total')}</th>
                            <td className={numberClass}>
                                {size(totals.transfers)}
                            </td>
                            <td className={numberClass}>
                                {size(totals.drops)}
                            </td>
                            <td className={numberClass}>{size(total)}</td>
                            <td className={numberClass}>100%</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    );
}

export function OrganizationStorage({
    name,
    storage,
}: {
    name: string;
    storage: OrganizationStorageUsage;
}) {
    return (
        <>
            <SummaryCard
                title={t('Storage')}
                description={t(
                    'Everything :name keeps on Filemax right now. Sent transfers count for their sender, Drop uploads for the Drop’s owner.',
                    { name },
                )}
                summary={storage.summary}
                hints={{
                    transfer: '',
                    expired: t(', still extendable'),
                    drop: t(', Drops and Drop links'),
                }}
                note={tx(
                    ':week will be deleted on its own in the next 7 days, and :month within 30 days. Expired transfers go 30 days after they expire, Drop uploads when their keep period ends.',
                    {
                        week: (
                            <strong>
                                {size(storage.summary.freeing.week)}
                            </strong>
                        ),
                        month: (
                            <strong>
                                {size(storage.summary.freeing.month)}
                            </strong>
                        ),
                    },
                )}
            />
            <Trend history={storage.history} />
            <ByMember storage={storage} />
            <LargestItems
                title={t('Largest items')}
                description={t(
                    'The 10 biggest transfers and Drop uploads. Only their owners can open them. “Deleted on” is when the files leave storage, unless the owner extends a transfer.',
                )}
                items={storage.largest}
                describe={(item) => (
                    <>
                        <strong className="font-semibold wrap-anywhere">
                            {item.title}
                        </strong>
                        <span className="text-[13px] text-muted-foreground">
                            {item.owner}
                            {item.former && t(', former member')}
                        </span>
                    </>
                )}
            />
        </>
    );
}

export function MemberStorage({ storage }: { storage: MemberStorageUsage }) {
    return (
        <>
            <SummaryCard
                title={
                    storage.organization.personal
                        ? t('Your personal storage')
                        : t('Your storage in :name', {
                              name: storage.organization.name,
                          })
                }
                description={t(
                    'The transfers you sent and the files your Drops received, as they’re kept right now.',
                )}
                summary={storage.summary}
                hints={{
                    transfer: '',
                    expired: t(', you can still extend them'),
                    drop: t(', Drops and your Drop link'),
                }}
                note={tx(
                    ':week of yours will be deleted on its own in the next 7 days, and :month within 30 days. To keep an expired transfer, extend it from :link before it’s deleted.',
                    {
                        week: (
                            <strong>
                                {size(storage.summary.freeing.week)}
                            </strong>
                        ),
                        month: (
                            <strong>
                                {size(storage.summary.freeing.month)}
                            </strong>
                        ),
                        link: (
                            <Link
                                href={myTransfers()}
                                className="font-semibold text-primary underline hover:text-primary/90"
                            >
                                {t('My transfers')}
                            </Link>
                        ),
                    },
                )}
            />
            <LargestItems
                title={t('Your largest items')}
                description={t(
                    'Open one to extend or delete it. “Deleted on” is when its files leave storage.',
                )}
                items={storage.largest}
                describe={(row) => (
                    <>
                        <Link
                            href={
                                row.kind === 'drop'
                                    ? showReceived(row.id)
                                    : showTransfer(row.id)
                            }
                            className="font-semibold wrap-anywhere text-primary underline underline-offset-3 hover:text-blue-900"
                        >
                            {row.title}
                        </Link>
                        <span className="text-[13px] text-muted-foreground">
                            {row.kind === 'drop'
                                ? t('From :name', {
                                      name:
                                          row.sender_name ??
                                          t('an unnamed sender'),
                                  })
                                : row.kind === 'expired'
                                  ? t('Expired :date', {
                                        date: date(row.expires_at),
                                    })
                                  : t('Expires :date', {
                                        date: date(row.expires_at),
                                    })}
                        </span>
                    </>
                )}
            />
            {storage.others.length > 0 && (
                <section
                    aria-labelledby="other-title"
                    className="flex flex-col gap-4 rounded-xl border bg-background p-6"
                >
                    <Heading
                        id="other-title"
                        title={t('Your other organizations')}
                    >
                        {t(
                            'Each organization counts its own storage. Switch to see the details there.',
                        )}
                    </Heading>
                    {storage.others.map((other) => (
                        <div
                            key={other.id}
                            className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                        >
                            <div className="flex min-w-0 items-center gap-3">
                                <OrganizationMark
                                    name={other.name}
                                    logoUrl={other.logo_url}
                                    personal={other.personal}
                                />
                                <span className="text-sm font-semibold wrap-anywhere">
                                    {other.name}
                                </span>
                            </div>
                            <div className="flex items-center gap-4">
                                <span className="text-sm font-semibold whitespace-nowrap tabular-nums">
                                    {size(other.size)}
                                </span>
                                <Link
                                    href={switchOrganization(other.id)}
                                    as="button"
                                    preserveState={false}
                                    aria-label={t('Switch to :name', {
                                        name: other.name,
                                    })}
                                    className={cn(
                                        buttonVariants({ variant: 'outline' }),
                                    )}
                                >
                                    {t('Switch')}
                                </Link>
                            </div>
                        </div>
                    ))}
                </section>
            )}
        </>
    );
}
