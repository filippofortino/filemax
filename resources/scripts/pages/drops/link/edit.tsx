import { ArrowLeft01Icon } from '@hugeicons/core-free-icons';
import { HugeiconsIcon } from '@hugeicons/react';
import { Form, Head, Link } from '@inertiajs/react';
import { DropLinkForm } from '@/components/drop-link-form';
import { ErrorMessage, Shell } from '@/components/filemax';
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
import { t } from '@/lib/i18n';
import type { DropLink } from '@/lib/types';
import { index } from '@/routes/drops';
import { destroy } from '@/routes/drops/link';
type Props = {
    link: DropLink;
    organizations: { id: string; name: string }[];
    dropDomain: string;
};

export default function EditDropLink({
    link,
    organizations,
    dropDomain,
}: Props) {
    const turnOffText = t(
        'Deletes the link and these settings. Files you’ve received stay in Received. :address stays reserved for you for 90 days.',
        { address: `${dropDomain}/${link.handle}` },
    );

    return (
        <Shell active="drops">
            <Head title={t('Drop link settings')} />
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
                            ...link,
                            organization_id: link.organization.id,
                        }}
                        organizations={organizations}
                        dropDomain={dropDomain}
                        link={link}
                    />
                    <section
                        aria-labelledby="link-off"
                        className="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-background p-5 md:px-10"
                    >
                        <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
                            <h2
                                id="link-off"
                                className="font-sans text-base font-semibold tracking-normal"
                            >
                                {t('Turn off Drop link')}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {turnOffText}
                            </p>
                        </div>
                        <Dialog>
                            <DialogTrigger
                                render={<Button variant="destructive" />}
                            >
                                {t('Turn off')}
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>
                                        {t('Turn off your Drop link?')}
                                    </DialogTitle>
                                    <DialogDescription>
                                        {turnOffText}
                                    </DialogDescription>
                                </DialogHeader>
                                <Form
                                    action={destroy()}
                                    className="flex flex-col gap-4"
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
                                                    {t('Keep it on')}
                                                </DialogClose>
                                                <Button
                                                    type="submit"
                                                    variant="destructive"
                                                    disabled={processing}
                                                >
                                                    {t('Turn off')}
                                                </Button>
                                            </DialogFooter>
                                        </>
                                    )}
                                </Form>
                            </DialogContent>
                        </Dialog>
                    </section>
                </div>
            </main>
        </Shell>
    );
}
