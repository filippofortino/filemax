import {
    Add01Icon,
    ArrowDown01Icon,
    ArrowLeft01Icon,
    ArrowRight01Icon,
    Copy01Icon,
    File01Icon,
    FileZipIcon,
    Folder01Icon,
    Globe02Icon,
    Image01Icon,
    LockKeyIcon,
    Logout01Icon,
    QrCodeIcon,
    Settings01Icon,
    Share01Icon,
    Tick02Icon,
    UserGroupIcon,
    UserIcon,
    Video01Icon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Link, router, usePage } from '@inertiajs/react';
import { QRCodeSVG } from 'qrcode.react';
import {
    Fragment,
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
    type ComponentProps,
    type CSSProperties,
    type ReactElement,
    type ReactNode,
} from 'react';
import { BrandDecoration } from '@/christmas';
import { Avatar } from '@/components/avatar';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    Popover,
    PopoverContent,
    PopoverHeader,
    PopoverTrigger,
} from '@/components/ui/popover';
import { plural, type FolderNode } from '@/lib/folders';
import { bytes } from '@/lib/format';
import { languages, t, tChoice, tx } from '@/lib/i18n';
import type { Branding, SharedProps } from '@/lib/types';
import { cn } from '@/lib/utils';
import { home, logout } from '@/routes';
import { settings } from '@/routes/account';
import { create as newDrop, index as drops } from '@/routes/drops';
import { update as updateLocale } from '@/routes/locale';
import { members as organizationSettings } from '@/routes/organization';
import { switchMethod as switchOrganization } from '@/routes/organizations';
import { index as received } from '@/routes/received';
import { create as newSecret, index as secrets } from '@/routes/secrets';
import { index as transfers } from '@/routes/transfers';
export function Brand({ large = false }: { large?: boolean }) {
    return (
        <Link
            href={home()}
            className={cn(
                'inline-flex shrink-0 items-center gap-2 font-heading text-xl font-bold tracking-tight text-foreground hover:text-foreground md:gap-2.5 md:text-2xl',
                large && 'gap-3 text-3xl md:gap-3 md:text-3xl',
            )}
        >
            <BrandMark size={large ? 32 : 24} />
            <span>{t('Filemax')}</span>
            <BrandDecoration large={large} />
        </Link>
    );
}
/** The Filemax mark. It keeps its own blue, even on pages in an organization's brand color. */
function BrandMark({ size }: { size: number }) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            aria-hidden="true"
        >
            <rect x="2" y="2" width="20" height="20" rx="5" fill="#2140E0" />
            <path
                d="M12 17V8M8.5 11.5 12 8l3.5 3.5"
                stroke="white"
                strokeWidth="2.2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}
/** "Sent with" and a small Filemax logo, at the foot of every page a recipient opens. */
export function FooterCredit({ verb = t('Sent with') }: { verb?: string }) {
    return (
        <span className="inline-flex items-center gap-1.5">
            {verb}{' '}
            <span className="inline-flex items-center gap-1 font-heading text-[13px] font-bold tracking-tight text-foreground">
                <BrandMark size={14} />
                Filemax
            </span>
        </span>
    );
}
export function Shell({
    children,
    active = 'new',
    recipient = false,
    recipientAccount = false,
    footer = t('Sent with'),
    footerNote,
    branding = null,
}: {
    children: ReactNode;
    active?:
        | 'new'
        | 'transfers'
        | 'secrets'
        | 'new-secret'
        | 'drops'
        | 'new-drop'
        | 'organization'
        | 'account';
    recipient?: boolean;
    recipientAccount?: boolean;
    /** The recipient footer's credit, before the Filemax logo. */
    footer?: string;
    /** A line after the credit, like a holiday greeting. */
    footerNote?: string;
    /** On recipient pages, the organization the link was sent from. Personal links pass none. */
    branding?: Branding | null;
}) {
    const user = usePage<SharedProps>().props.auth.user;
    const brandColor = recipient ? branding?.color : null;
    // Dialogs render outside this tree, so the brand color goes on the root element too.
    useEffect(() => {
        if (!brandColor) return;
        const root = document.documentElement;
        root.style.setProperty('--brand', brandColor);
        root.dataset.brand = '';
        return () => {
            root.style.removeProperty('--brand');
            delete root.dataset.brand;
        };
    }, [brandColor]);

    // The header's primary action creates what the current section lists, and hides on its own form.
    const action =
        recipient ||
        active === 'new' ||
        active === 'new-secret' ||
        active === 'new-drop'
            ? null
            : active === 'secrets'
              ? { href: newSecret(), label: t('New secret') }
              : active === 'drops'
                ? { href: newDrop(), label: t('New Drop') }
                : { href: home(), label: t('New transfer') };
    const nav = useRef<HTMLElement>(null);
    // Below md the links can overflow narrow phones; keep the active one in view without scrolling the page.
    useEffect(() => {
        const link = nav.current?.querySelector('[aria-current="page"]');
        if (nav.current && link) {
            nav.current.scrollLeft +=
                link.getBoundingClientRect().right -
                nav.current.getBoundingClientRect().right;
        }
    }, [active]);
    const navLinkClass = (current: boolean) =>
        cn(
            'flex shrink-0 items-center border-b-2 border-transparent px-3 text-xs font-medium whitespace-nowrap text-muted-foreground focus-visible:-outline-offset-2 md:text-sm',
            current && 'border-primary font-semibold text-primary',
        );
    return (
        <div
            className={cn(
                'flex min-h-svh flex-col',
                recipient && 'bg-background md:bg-muted',
            )}
            data-brand={brandColor ? '' : undefined}
            style={
                brandColor
                    ? ({ '--brand': brandColor } as CSSProperties)
                    : undefined
            }
        >
            <header
                className={cn(
                    'relative flex min-h-14 shrink-0 flex-wrap items-center justify-between gap-x-3 border-b bg-background px-5 md:h-16 md:flex-nowrap md:gap-5 md:px-8',
                    !recipient && 'pt-3 md:pt-0',
                    recipient &&
                        !recipientAccount &&
                        'md:border-0 md:bg-transparent',
                )}
            >
                <Brand />
                {!recipient && user?.email_verified_at && (
                    <OrganizationSwitcher />
                )}
                {!recipient && (
                    <nav
                        ref={nav}
                        aria-label={t('Main navigation')}
                        className="order-last -mx-5 flex h-12 w-[calc(100%+2.5rem)] [scrollbar-width:none] items-stretch justify-center-safe gap-1 overflow-x-auto px-5 md:order-none md:mx-0 md:h-full md:w-auto md:min-w-0 md:px-0 lg:absolute lg:left-1/2 lg:-translate-x-1/2 lg:overflow-visible [&::-webkit-scrollbar]:hidden"
                    >
                        <Link
                            className={navLinkClass(active === 'new')}
                            href={home()}
                            aria-current={active === 'new' ? 'page' : undefined}
                        >
                            {t('New transfer')}
                        </Link>
                        <Link
                            className={navLinkClass(active === 'transfers')}
                            href={transfers()}
                            aria-current={
                                active === 'transfers' ? 'page' : undefined
                            }
                        >
                            {t('My transfers')}
                        </Link>
                        <Link
                            className={navLinkClass(
                                active === 'secrets' || active === 'new-secret',
                            )}
                            href={secrets()}
                            aria-current={
                                active === 'secrets' || active === 'new-secret'
                                    ? 'page'
                                    : undefined
                            }
                        >
                            {t('Secrets')}
                        </Link>
                        <Link
                            className={navLinkClass(
                                active === 'drops' || active === 'new-drop',
                            )}
                            href={drops()}
                            aria-current={
                                active === 'drops' || active === 'new-drop'
                                    ? 'page'
                                    : undefined
                            }
                        >
                            {t('Drops')}
                        </Link>
                    </nav>
                )}
                <div className="flex items-center gap-2 md:gap-4">
                    {action && (
                        <Link
                            href={action.href}
                            aria-label={action.label}
                            className={buttonVariants({
                                size: 'icon-sm',
                                className: 'md:h-10 md:w-auto md:px-4',
                            })}
                        >
                            <HugeiconsIcon
                                icon={Add01Icon}
                                size={16}
                                aria-hidden="true"
                            />
                            <span className="hidden md:inline">
                                {action.label}
                            </span>
                        </Link>
                    )}
                    {recipient && !recipientAccount
                        ? branding && (
                              <RecipientOrganization branding={branding} />
                          )
                        : user && (
                              <Popover>
                                  <PopoverTrigger
                                      className="flex items-center gap-2.5 text-muted-foreground"
                                      aria-label={t(':name, account menu', {
                                          name: user.name,
                                      })}
                                  >
                                      <span
                                          className={cn(
                                              'hidden md:inline',
                                              action && 'md:hidden',
                                          )}
                                      >
                                          {user.name.split(' ')[0]}
                                      </span>
                                      <Avatar
                                          name={user.name}
                                          url={user.avatar_url}
                                      />
                                  </PopoverTrigger>
                                  <PopoverContent
                                      align="end"
                                      className="w-54 gap-3 p-5"
                                  >
                                      <PopoverHeader>
                                          <strong>{user.name}</strong>
                                          <span
                                              className="truncate text-muted-foreground"
                                              title={user.email}
                                          >
                                              {user.email}
                                          </span>
                                      </PopoverHeader>
                                      {user.email_verified_at && (
                                          <Link
                                              href={settings()}
                                              className="flex items-center gap-2"
                                          >
                                              <HugeiconsIcon
                                                  icon={Settings01Icon}
                                                  size={18}
                                                  aria-hidden="true"
                                              />
                                              {t('Settings')}
                                          </Link>
                                      )}
                                      <Link
                                          href={logout()}
                                          method="post"
                                          as="button"
                                          className="flex items-center gap-2 border-t pt-3"
                                      >
                                          <HugeiconsIcon
                                              icon={Logout01Icon}
                                              size={18}
                                              aria-hidden="true"
                                          />
                                          {t('Sign out')}
                                      </Link>
                                  </PopoverContent>
                              </Popover>
                          )}
                </div>
            </header>
            {children}
            {recipient && (
                <RecipientFooter
                    branding={branding}
                    verb={footer}
                    note={footerNote}
                />
            )}
        </div>
    );
}
/** The foot of a recipient page: the organization's line and website, then the Filemax credit. */
export function RecipientFooter({
    branding,
    verb,
    note,
}: {
    branding: Branding | null;
    verb?: string;
    note?: string;
}) {
    const host = branding?.footer_url
        ?.replace(/^https:\/\//, '')
        .replace(/\/$/, '');
    return (
        <footer className="flex min-h-12 flex-col items-center gap-1 px-5 py-3 text-center text-xs text-muted-foreground">
            {(branding?.footer_text || host) && (
                <span className="wrap-anywhere">
                    {branding?.footer_text}
                    {branding?.footer_text && host && ' · '}
                    {host && (
                        <a
                            href={branding?.footer_url ?? undefined}
                            className="font-semibold text-primary underline hover:text-primary/90"
                            rel="noopener"
                        >
                            {host}
                        </a>
                    )}
                </span>
            )}
            <span>
                <FooterCredit verb={verb} />
                {note && `. ${note}`}
            </span>
            <LanguageSwitch />
        </footer>
    );
}
/** For guests on public pages, whose browser picked the language; it's remembered in a cookie. Accounts change it in Settings. */
export function LanguageSwitch() {
    const { auth, locale } = usePage<SharedProps>().props;
    if (auth.user) {
        return null;
    }
    return (
        <div
            role="group"
            aria-label="Language · Lingua"
            className="inline-flex items-center gap-0.5 text-xs"
        >
            <HugeiconsIcon
                icon={Globe02Icon}
                size={14}
                className="mr-1"
                aria-hidden="true"
            />
            {languages.map((language, index) => (
                <Fragment key={language.value}>
                    {index > 0 && (
                        <span className="text-slate-400" aria-hidden="true">
                            ·
                        </span>
                    )}
                    <button
                        type="button"
                        lang={language.value}
                        aria-pressed={locale === language.value}
                        className="inline-flex min-h-11 cursor-pointer items-center px-1.5 font-semibold text-primary underline underline-offset-3 hover:text-blue-900 aria-pressed:cursor-default aria-pressed:text-slate-900 aria-pressed:no-underline"
                        onClick={() =>
                            locale !== language.value &&
                            router.put(
                                updateLocale.url(),
                                { locale: language.value },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {language.label}
                    </button>
                </Fragment>
            ))}
        </div>
    );
}
/** Top right on recipient pages: the full logo, or the icon and name. */
export function RecipientOrganization({ branding }: { branding: Branding }) {
    if (branding.wordmark_url) {
        return (
            <img
                src={branding.wordmark_url}
                alt={branding.name}
                className="h-4.5 w-auto max-w-[45vw] object-contain md:h-6 md:max-w-60"
            />
        );
    }
    return (
        <span className="flex min-w-0 items-center gap-2 md:gap-2.5">
            <OrganizationMark
                name={branding.name}
                logoUrl={branding.logo_url}
                className="size-6 rounded-md text-xs md:size-8 md:rounded-lg md:text-sm"
            />
            <span className="truncate text-xs font-semibold text-foreground md:text-sm">
                {branding.name}
            </span>
        </span>
    );
}
/** Switches My transfers between what you sent and what people sent you through your Drops. */
export function TransferTabs({
    current,
    newCount,
}: {
    current: 'sent' | 'received';
    newCount: number;
}) {
    const tabClass = (active: boolean) =>
        cn(
            '-mb-px inline-flex min-h-11 items-center gap-2 border-b-2 border-transparent px-3 text-sm font-medium text-muted-foreground transition-colors duration-160 ease-out hover:text-foreground',
            active &&
                'border-primary font-semibold text-primary hover:text-primary',
        );
    return (
        <nav
            aria-label={t('Sent or received')}
            className="mb-5 flex gap-1 border-b"
        >
            <Link
                href={transfers()}
                className={tabClass(current === 'sent')}
                aria-current={current === 'sent' ? 'page' : undefined}
            >
                {t('Sent')}
            </Link>
            <Link
                href={received()}
                className={tabClass(current === 'received')}
                aria-current={current === 'received' ? 'page' : undefined}
            >
                {t('Received')}
                {newCount > 0 && (
                    <NewBadge>{t(':count new', { count: newCount })}</NewBadge>
                )}
            </Link>
        </nav>
    );
}
export function NewBadge({ children = t('New') }: { children?: ReactNode }) {
    return (
        <span className="inline-flex h-5 shrink-0 items-center rounded-full border border-blue-200 bg-blue-50 px-2 text-xs font-semibold text-primary">
            {children}
        </span>
    );
}
export function AuthLayout({
    title,
    description,
    children,
    footer,
}: {
    title: string;
    description: string;
    children: ReactNode;
    footer?: ReactNode;
}) {
    const status = usePage<SharedProps>().props.status;
    return (
        <main className="flex min-h-svh flex-col items-center justify-center gap-8 bg-muted px-5 py-8">
            <Brand large />
            <section className="flex w-full max-w-sm flex-col gap-6 rounded-xl border bg-background p-7 md:p-9">
                <div className="flex flex-col gap-1.5">
                    <h1 className="text-2xl">{title}</h1>
                    <p className="text-muted-foreground">{description}</p>
                </div>
                {status && (
                    <p
                        className="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-slate-700"
                        role="status"
                    >
                        {status === 'verification-link-sent'
                            ? t(
                                  'A new verification link has been sent to your email.',
                              )
                            : status}
                    </p>
                )}
                {children}
            </section>
            <AuthFooter>{footer}</AuthFooter>
        </main>
    );
}
export function AuthFooter({ children }: { children: ReactNode }) {
    return (
        <footer className="flex max-w-sm flex-col items-center gap-2 text-center text-sm text-muted-foreground">
            {children && <p>{children}</p>}
            <LanguageSwitch />
        </footer>
    );
}
export function ErrorMessage({
    children,
    id,
}: {
    children?: ReactNode;
    id?: string;
}) {
    return children ? (
        <p
            id={id}
            className="text-sm wrap-anywhere text-destructive"
            role="alert"
        >
            {children}
        </p>
    ) : null;
}
export function PasswordBadge({ compact = false }: { compact?: boolean }) {
    return (
        <span
            className={cn(
                'inline-flex w-fit items-center gap-1.5 rounded-full bg-muted font-semibold text-slate-700',
                compact ? 'px-2.5 py-1 text-xs' : 'min-h-7 px-3 text-sm',
            )}
            title={t('Recipients need the password to open the link.')}
        >
            <HugeiconsIcon icon={LockKeyIcon} size={13} aria-hidden="true" />
            {compact ? t('Password') : t('Password protected')}
        </span>
    );
}
/** An organization's logo, or its first letter. Personal shows a person, since it is nobody but you. */
export function OrganizationMark({
    name,
    logoUrl = null,
    personal = false,
    className,
}: {
    name: string;
    logoUrl?: string | null;
    personal?: boolean;
    className?: string;
}) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'inline-flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-900 text-sm font-bold text-white',
                personal && 'rounded-full bg-muted text-foreground',
                className,
            )}
        >
            {personal ? (
                <HugeiconsIcon icon={UserIcon} className="size-[56%]" />
            ) : logoUrl ? (
                <img src={logoUrl} alt="" className="size-full object-cover" />
            ) : (
                name.trim().charAt(0).toUpperCase()
            )}
        </span>
    );
}
function OrganizationSwitcher() {
    const { organizations } = usePage<SharedProps>().props.auth;
    const current = organizations.find((organization) => organization.current);

    if (!current) return null;

    return (
        <Popover>
            <PopoverTrigger
                aria-label={t('Organization: :name. Switch organization', {
                    name: current.name,
                })}
                className="mr-auto inline-flex h-9 shrink-0 items-center gap-2 rounded-md border border-input bg-background px-2.5 text-sm font-semibold text-foreground hover:bg-muted"
            >
                <OrganizationMark
                    name={current.name}
                    logoUrl={current.logo_url}
                    personal={current.personal}
                    className="size-5 rounded-[5px] text-[11px]"
                />
                <span className="hidden max-w-40 truncate md:inline">
                    {current.name}
                </span>
                <HugeiconsIcon
                    icon={ArrowDown01Icon}
                    size={14}
                    className="text-muted-foreground"
                    aria-hidden="true"
                />
            </PopoverTrigger>
            <PopoverContent
                align="start"
                sideOffset={8}
                className="w-[min(18.75rem,calc(100vw-1.5rem))] gap-1 p-2"
            >
                <span className="px-2 pt-1.5 pb-1 text-xs text-muted-foreground">
                    {t('Send and see links as')}
                </span>
                {organizations.map((organization) => (
                    <Link
                        key={organization.id}
                        href={switchOrganization(organization.id)}
                        preserveState={false}
                        disabled={organization.current}
                        as="button"
                        aria-current={organization.current ? 'true' : undefined}
                        className={cn(
                            'flex w-full items-center gap-3 rounded-md p-2 text-left hover:bg-muted',
                            organization.current && 'bg-primary/5',
                        )}
                    >
                        <OrganizationMark
                            name={organization.name}
                            logoUrl={organization.logo_url}
                            personal={organization.personal}
                        />
                        <span className="flex min-w-0 flex-1 flex-col">
                            <strong className="truncate text-sm">
                                {organization.name}
                            </strong>
                            <span className="text-xs text-muted-foreground">
                                {organization.personal
                                    ? t('Only you')
                                    : `${organization.role === 'admin' ? t('Admin') : t('Member')} · ${tChoice(':count member|:count members', organization.members_count)}`}
                            </span>
                        </span>
                        {organization.current && (
                            <HugeiconsIcon
                                icon={Tick02Icon}
                                size={18}
                                className="text-primary"
                                aria-hidden="true"
                            />
                        )}
                    </Link>
                ))}
                {!current.personal && current.role === 'admin' && (
                    <Link
                        href={organizationSettings()}
                        className="mt-1 flex items-center gap-2.5 border-t px-2 pt-3 pb-2 text-foreground hover:text-foreground"
                    >
                        <HugeiconsIcon
                            icon={Settings01Icon}
                            size={18}
                            aria-hidden="true"
                        />
                        <span className="truncate">
                            {t(':name settings', { name: current.name })}
                        </span>
                    </Link>
                )}
            </PopoverContent>
        </Popover>
    );
}
/** Marks a transfer only signed-in members of its organization can download. */
export function MembersBadge() {
    return (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground">
            <HugeiconsIcon icon={UserGroupIcon} size={13} aria-hidden="true" />
            {t('Members only')}
        </span>
    );
}

/** "Show QR code": the link as a QR code in a dialog, so it opens on a phone in one scan. */
export function QrCodeDialog({
    url,
    description,
    trigger,
    children,
}: {
    url: string;
    description: string;
    trigger: ReactElement;
    children: ReactNode;
}) {
    const displayUrl = url.replace(/^https?:\/\//, '');
    return (
        <Dialog>
            <DialogTrigger render={trigger}>{children}</DialogTrigger>
            <DialogContent className="max-w-85 justify-items-center px-6 pt-12 pb-6 text-center">
                <DialogHeader className="gap-1.5">
                    <DialogTitle className="text-xl leading-tight font-bold tracking-tight">
                        {t('Scan with a phone camera')}
                    </DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <QRCodeSVG
                    value={url}
                    size={200}
                    marginSize={4}
                    fgColor="currentColor"
                    role="img"
                    aria-label={t('QR code for :url', { url: displayUrl })}
                />
                <p className="text-xs wrap-anywhere text-muted-foreground">
                    {displayUrl}
                </p>
            </DialogContent>
        </Dialog>
    );
}

const subscribeToNothing = () => () => {};

export function CopyLink({
    url,
    noun = 'link',
    hint,
    onCopied,
    shareable = false,
    hiddenLabel,
}: {
    url: string;
    noun?: 'link' | 'key' | 'token';
    hint?: ReactNode;
    onCopied?: () => void;
    /** Adds Share (where the browser has a share sheet) and Show QR code beside Copy. */
    shareable?: boolean;
    /** Replaces the visible label with one for screen readers, where a heading already names the link. */
    hiddenLabel?: string;
}) {
    const [copied, setCopied] = useState(false);
    const [error, setError] = useState('');
    // Read after hydration: the server never has navigator.share.
    const canShare = useSyncExternalStore(
        subscribeToNothing,
        () => shareable && 'share' in navigator,
        () => false,
    );
    const id = { link: 'share-link', key: 'secret-key', token: 'api-token' }[
        noun
    ];
    const words = {
        link: () => ({
            label: t('Link'),
            copy: t('Copy link'),
            share: t('Share link'),
            copied: t('Link copied to clipboard'),
            copyError: t(
                'Copy is unavailable. Select the link and copy it manually.',
            ),
            shareError: t('Sharing is unavailable. Copy the link instead.'),
        }),
        key: () => ({
            label: t('Key'),
            copy: t('Copy key'),
            share: t('Share key'),
            copied: t('Key copied to clipboard'),
            copyError: t(
                'Copy is unavailable. Select the key and copy it manually.',
            ),
            shareError: t('Sharing is unavailable. Copy the key instead.'),
        }),
        token: () => ({
            label: t('Token'),
            copy: t('Copy token'),
            share: t('Share token'),
            copied: t('Token copied to clipboard'),
            copyError: t(
                'Copy is unavailable. Select the token and copy it manually.',
            ),
            shareError: t('Sharing is unavailable. Copy the token instead.'),
        }),
    }[noun]();
    async function copy() {
        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
            setError('');
            onCopied?.();
        } catch {
            setError(words.copyError);
        }
    }
    async function share() {
        setError('');
        try {
            await navigator.share({ url });
        } catch (shareError) {
            // Closing the share sheet rejects with AbortError: nothing went wrong.
            if (
                !(shareError instanceof DOMException) ||
                shareError.name !== 'AbortError'
            ) {
                setError(words.shareError);
            }
        }
    }
    return (
        <div className="flex flex-col gap-2">
            <label
                className={hiddenLabel ? 'sr-only' : 'text-sm font-semibold'}
                htmlFor={id}
            >
                {hiddenLabel ??
                    (noun === 'link' ? t('Share this link') : words.label)}
            </label>
            <div className="flex flex-wrap gap-2 md:flex-nowrap">
                <input
                    id={id}
                    readOnly
                    value={url}
                    className={cn(
                        shareable
                            ? 'basis-full md:flex-1 md:basis-auto'
                            : 'basis-48 md:flex-1',
                        noun === 'key' && 'font-mono tracking-wide',
                        noun === 'link' && 'text-sm',
                        noun === 'token' && 'font-mono text-sm',
                    )}
                    aria-describedby={hint ? `${id}-hint` : undefined}
                    onFocus={(event) => event.target.select()}
                />
                <Button
                    type="button"
                    variant={noun === 'key' ? 'outline' : 'default'}
                    onClick={copy}
                    className={cn('px-4', shareable && 'flex-1 md:flex-none')}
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
                    {copied ? t('Copied') : words.copy}
                </Button>
                {canShare && (
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label={words.share}
                        title={words.share}
                        onClick={share}
                    >
                        <HugeiconsIcon
                            icon={Share01Icon}
                            size={18}
                            aria-hidden="true"
                        />
                    </Button>
                )}
                {shareable && (
                    <QrCodeDialog
                        url={url}
                        description={t('The link opens on the phone.')}
                        trigger={
                            <Button
                                variant="outline"
                                size="icon"
                                aria-label={t('Show QR code')}
                                title={t('Show QR code')}
                            />
                        }
                    >
                        <HugeiconsIcon
                            icon={QrCodeIcon}
                            size={18}
                            aria-hidden="true"
                        />
                    </QrCodeDialog>
                )}
            </div>
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
            <span role="status" className="sr-only">
                {copied ? words.copied : ''}
            </span>
            <ErrorMessage>{error}</ErrorMessage>
        </div>
    );
}
export function RadioPill({
    children,
    ...props
}: Omit<ComponentProps<'input'>, 'type' | 'className'> & {
    children: ReactNode;
}) {
    return (
        <label className="inline-flex h-10 cursor-pointer items-center rounded-full border border-input px-3 has-checked:border-primary has-checked:bg-primary/5 has-checked:font-semibold has-checked:text-primary has-checked:ring-1 has-checked:ring-primary has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary has-disabled:cursor-not-allowed">
            <input type="radio" className="sr-only" {...props} />
            {children}
        </label>
    );
}
export function FileRow({
    name,
    size,
    children,
    variant = 'default',
    thumbnail,
}: {
    name: string;
    size: number;
    children?: ReactNode;
    variant?: 'default' | 'upload' | 'owner' | 'recipient';
    /** Shown in place of the file-type icon. */
    thumbnail?: ReactNode;
}) {
    const extension = name.split('.').pop()?.toLowerCase() ?? '';
    const icon = ['mp4', 'mov', 'avi', 'webm', 'mkv'].includes(extension)
        ? Video01Icon
        : [
                'png',
                'jpg',
                'jpeg',
                'heic',
                'gif',
                'webp',
                'psd',
                'ai',
                'svg',
            ].includes(extension)
          ? Image01Icon
          : ['zip', '7z', 'rar', 'tar', 'gz'].includes(extension)
            ? FileZipIcon
            : File01Icon;
    return (
        <div
            className={cn(
                'flex min-h-14 min-w-0 items-center gap-3 border-b border-slate-100',
                variant === 'upload' && 'border-0',
                variant === 'recipient' && 'min-h-15 md:min-h-14',
            )}
        >
            {thumbnail ?? (
                <span
                    className={cn(
                        'inline-flex size-8 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground',
                        (variant === 'upload' || variant === 'owner') &&
                            'bg-blue-50 text-primary',
                    )}
                >
                    <HugeiconsIcon icon={icon} size={19} aria-hidden="true" />
                </span>
            )}
            <span
                className={cn(
                    'flex min-w-0 flex-1 flex-col',
                    variant === 'owner' &&
                        'md:flex-row md:items-center md:gap-3',
                )}
            >
                <span
                    className={cn(
                        'truncate font-medium',
                        variant === 'owner' && 'md:flex-1',
                    )}
                    title={name}
                >
                    {name}
                </span>
                <small
                    className={cn(
                        'text-xs text-muted-foreground',
                        variant === 'owner' && 'shrink-0 md:text-sm',
                    )}
                >
                    {bytes(size)}
                </small>
            </span>
            {children}
        </div>
    );
}

/**
 * A folder's subfolders as rows that open in place, then its files. Render it inside a <ul>:
 * each folder is an <li> holding a nested <ul>, and renderFile returns an <li>.
 */
export function FolderTree<T>({
    node,
    fileKey,
    renderFile,
    folderActions,
    defaultOpen,
    variant = 'default',
}: {
    node: FolderNode<T>;
    fileKey: (file: T) => string;
    renderFile: (file: T) => ReactNode;
    /** Trailing content of a folder row: a status, a zip download, a count. */
    folderActions?: (folder: FolderNode<T>) => ReactNode;
    defaultOpen?: (folder: FolderNode<T>) => boolean;
    variant?: 'default' | 'upload' | 'owner';
}) {
    return (
        <>
            {node.folders.map((folder) => (
                <Collapsible
                    key={folder.path}
                    defaultOpen={defaultOpen?.(folder)}
                    render={<li />}
                >
                    <div
                        className={cn(
                            'flex min-h-14 min-w-0 items-center gap-3 border-b border-slate-100',
                            variant === 'upload' && 'border-0',
                        )}
                    >
                        <CollapsibleTrigger className="group flex min-w-0 flex-1 cursor-pointer items-center gap-2.5 self-stretch rounded-md text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                            <HugeiconsIcon
                                icon={ArrowRight01Icon}
                                size={16}
                                strokeWidth={2}
                                className="shrink-0 text-muted-foreground transition-transform duration-160 ease-out group-data-panel-open:rotate-90 motion-reduce:transition-none"
                                aria-hidden="true"
                            />
                            <span
                                className={cn(
                                    'inline-flex size-8 shrink-0 items-center justify-center rounded-md bg-blue-50 text-primary',
                                )}
                            >
                                <HugeiconsIcon
                                    icon={Folder01Icon}
                                    size={19}
                                    aria-hidden="true"
                                />
                            </span>
                            <span
                                className={cn(
                                    'flex min-w-0 flex-1 flex-col',
                                    variant === 'owner' &&
                                        'md:flex-row md:items-center md:gap-3',
                                )}
                            >
                                <span
                                    className={cn(
                                        'truncate font-medium',
                                        variant === 'owner' && 'md:flex-1',
                                    )}
                                    title={folder.name}
                                >
                                    {folder.name}
                                </span>
                                <small
                                    className={cn(
                                        'text-xs text-muted-foreground',
                                        variant === 'owner' &&
                                            'shrink-0 md:text-sm',
                                    )}
                                >
                                    {plural(folder.count)} ·{' '}
                                    {bytes(folder.size)}
                                </small>
                            </span>
                        </CollapsibleTrigger>
                        {folderActions?.(folder)}
                    </div>
                    <CollapsibleContent
                        render={<ul />}
                        className="pl-4 md:pl-7"
                    >
                        <FolderTree
                            node={folder}
                            fileKey={fileKey}
                            renderFile={renderFile}
                            folderActions={folderActions}
                            defaultOpen={defaultOpen}
                            variant={variant}
                        />
                    </CollapsibleContent>
                </Collapsible>
            ))}
            {node.files.map((file) => (
                <Fragment key={fileKey(file)}>{renderFile(file)}</Fragment>
            ))}
        </>
    );
}

export type Paginated<T> = {
    data: T[];
    links: { prev: string | null; next: string | null };
    meta: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
};
const pageLinkClass = cn(
    buttonVariants({ variant: 'ghost', size: 'sm' }),
    'min-w-9 px-2.5 font-medium text-muted-foreground',
);
const pageBoundaryClass = cn(
    pageLinkClass,
    'min-h-11 gap-1.5 border-input px-3 text-foreground disabled:border-input md:min-h-9 md:border-transparent md:px-2.5 md:text-muted-foreground md:disabled:border-transparent',
);
export function Pagination({
    page,
    navigation,
}: {
    page: Paginated<unknown>;
    navigation: Omit<ComponentProps<typeof Link>, 'href'>;
}) {
    return (
        <nav
            aria-label={t('Pagination')}
            className="mt-5 flex flex-wrap items-center justify-between gap-3"
        >
            <p className="hidden text-sm text-muted-foreground md:block">
                {tx('Showing :range of :total', {
                    range: (
                        <span className="font-semibold text-foreground tabular-nums">
                            {page.meta.from}–{page.meta.to}
                        </span>
                    ),
                    total: (
                        <span className="font-semibold text-foreground tabular-nums">
                            {page.meta.total}
                        </span>
                    ),
                })}
            </p>
            <div className="flex w-full items-center justify-between gap-2 md:w-auto md:flex-wrap md:justify-start md:gap-1">
                {page.links.prev ? (
                    <Link
                        {...navigation}
                        href={page.links.prev}
                        className={pageBoundaryClass}
                    >
                        <HugeiconsIcon
                            icon={ArrowLeft01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {t('Previous')}
                    </Link>
                ) : (
                    <Button
                        variant="ghost"
                        size="sm"
                        className={cn(
                            pageBoundaryClass,
                            'disabled:bg-transparent disabled:opacity-40',
                        )}
                        disabled
                    >
                        <HugeiconsIcon
                            icon={ArrowLeft01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                        {t('Previous')}
                    </Button>
                )}
                <p
                    className="text-sm whitespace-nowrap text-muted-foreground tabular-nums md:hidden"
                    aria-live="polite"
                >
                    {tx('Page :page of :pages', {
                        page: (
                            <span className="font-semibold text-foreground">
                                {page.meta.current_page}
                            </span>
                        ),
                        pages: (
                            <span className="font-semibold text-foreground">
                                {page.meta.last_page}
                            </span>
                        ),
                    })}
                </p>
                {page.meta.links.slice(1, -1).map((link, position) =>
                    link.url ? (
                        <Link
                            {...navigation}
                            key={position}
                            href={link.url}
                            aria-label={t('Page :page', { page: link.label })}
                            aria-current={link.active ? 'page' : undefined}
                            className={cn(
                                pageLinkClass,
                                'hidden md:inline-flex',
                                link.active &&
                                    'bg-foreground text-background hover:bg-foreground hover:text-background',
                            )}
                        >
                            {link.label}
                        </Link>
                    ) : (
                        <span
                            key={position}
                            className="hidden px-2 text-muted-foreground md:inline"
                            aria-label={t('More pages')}
                        >
                            …
                        </span>
                    ),
                )}
                {page.links.next ? (
                    <Link
                        {...navigation}
                        href={page.links.next}
                        className={pageBoundaryClass}
                    >
                        {t('Next')}
                        <HugeiconsIcon
                            icon={ArrowRight01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                    </Link>
                ) : (
                    <Button
                        variant="ghost"
                        size="sm"
                        className={cn(
                            pageBoundaryClass,
                            'disabled:bg-transparent disabled:opacity-40',
                        )}
                        disabled
                    >
                        {t('Next')}
                        <HugeiconsIcon
                            icon={ArrowRight01Icon}
                            size={16}
                            aria-hidden="true"
                        />
                    </Button>
                )}
            </div>
        </nav>
    );
}
