import { Clock01Icon, Unlink01Icon } from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Head } from '@inertiajs/react';
import { Shell } from '@/components/filemax';
import { t } from '@/lib/i18n';
import type { Branding } from '@/lib/types';
export default function Unavailable({
    reason,
    branding = null,
}: {
    reason: 'expired' | 'deleted' | 'unavailable' | 'link';
    /** Missing for an unknown link, which belongs to no organization. */
    branding?: Branding | null;
}) {
    const explanation =
        reason === 'expired'
            ? t('This transfer reached the expiry chosen by its sender.')
            : reason === 'deleted'
              ? t('This transfer was removed by its sender.')
              : t('This transfer is unavailable or the link is incorrect.');
    const isLink = reason === 'link';
    return (
        <Shell recipient branding={branding} footer={isLink ? '' : undefined}>
            <Head title={t('Link unavailable')}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <main className="flex flex-1 items-center justify-center px-5 py-6 md:px-10 md:pb-2">
                <section className="flex w-full max-w-lg min-w-0 flex-col items-center gap-4 text-center md:rounded-xl md:border md:bg-background md:px-10 md:py-11">
                    <span className="inline-flex size-16 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                        <HugeiconsIcon
                            icon={isLink ? Unlink01Icon : Clock01Icon}
                            size={28}
                            strokeWidth={2}
                            aria-hidden="true"
                        />
                    </span>
                    <h1>
                        {isLink
                            ? t('This link isn’t accepting files right now')
                            : t('This link is no longer available')}
                    </h1>
                    <p className="max-w-sm text-base text-muted-foreground">
                        {isLink
                            ? t(
                                  'It may be paused, or the address may be mistyped. If someone asked you for files, check the link with them.',
                              )
                            : `${explanation} ${t('Ask whoever sent it to share the files again.')}`}
                    </p>
                </section>
            </main>
        </Shell>
    );
}
