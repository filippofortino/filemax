import { ArrowLeft01Icon } from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Head, Link, usePage } from '@inertiajs/react';
import { DropLinkForm, type DropLinkValues } from '@/components/drop-link-form';
import { Shell } from '@/components/filemax';
import { suggestedHandle } from '@/lib/drop';
import { t } from '@/lib/i18n';
import type { SharedProps } from '@/lib/types';
import { index } from '@/routes/drops';
type Props = {
    organizations: { id: string; name: string }[];
    defaults: Omit<
        DropLinkValues,
        'handle' | 'instructions' | 'file_types' | 'extensions'
    >;
    dropDomain: string;
};

export default function CreateDropLink({
    organizations,
    defaults,
    dropDomain,
}: Props) {
    const user = usePage<SharedProps>().props.auth.user;

    return (
        <Shell active="drops">
            <Head title={t('Turn on your Drop link')} />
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
                    <DropLinkForm
                        initial={{
                            ...defaults,
                            handle: suggestedHandle(user?.name ?? ''),
                            instructions: null,
                            file_types: [],
                            extensions: [],
                        }}
                        organizations={organizations}
                        dropDomain={dropDomain}
                    />
                </div>
            </main>
        </Shell>
    );
}
