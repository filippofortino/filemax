import {
    Cancel01Icon,
    Tick02Icon,
    Unlink01Icon,
} from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Head, Link } from '@inertiajs/react';
import { Brand } from '@/components/filemax';
import { buttonVariants } from '@/components/ui/button';
import { t, tx } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
const login = (
    <code className="rounded-md bg-muted px-1 font-mono text-sm whitespace-nowrap text-foreground">
        filemax login
    </code>
);

const screens = () => ({
    'signed-in': {
        icon: Tick02Icon,
        title: t('You’re signed in'),
        body: t(
            'The Filemax CLI can now act as you. Go back to your terminal; you can close this tab.',
        ),
    },
    cancelled: {
        icon: Cancel01Icon,
        title: t('Sign-in cancelled'),
        body: tx(
            'The CLI didn’t get access. You can close this tab, or run :command to try again.',
            { command: login },
        ),
    },
    broken: {
        icon: Unlink01Icon,
        title: t('This sign-in link doesn’t work'),
        body: tx(
            'It’s incomplete or was changed. Run :command again and use the page it opens.',
            { command: login },
        ),
    },
});

/** Where the browser ends up after "filemax login": the CLI's answer, or a link it can't use. */
export default function CliStatus({
    reason,
}: {
    reason: keyof ReturnType<typeof screens>;
}) {
    const screen = screens()[reason];
    return (
        <main className="flex min-h-svh flex-col items-center justify-center gap-8 bg-muted px-5 py-8 md:p-10">
            <Head title={screen.title}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <Brand large />
            <section className="flex w-full max-w-lg min-w-0 flex-col items-center gap-4 rounded-xl border bg-background px-5 py-7 text-center md:px-10 md:py-11">
                <span
                    className={cn(
                        'inline-flex size-16 shrink-0 items-center justify-center rounded-full',
                        reason === 'signed-in'
                            ? 'bg-primary/10 text-primary'
                            : 'bg-muted text-muted-foreground',
                    )}
                >
                    <HugeiconsIcon
                        icon={screen.icon}
                        size={28}
                        strokeWidth={2}
                        aria-hidden="true"
                    />
                </span>
                <h1>{screen.title}</h1>
                <p className="max-w-sm text-base text-muted-foreground">
                    {screen.body}
                </p>
                {reason === 'broken' && (
                    <Link
                        href={home()}
                        className={cn(
                            buttonVariants({ variant: 'outline', size: 'lg' }),
                            'mt-2',
                        )}
                    >
                        {t('Back to Filemax')}
                    </Link>
                )}
            </section>
        </main>
    );
}
