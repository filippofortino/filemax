import { Form, Head, usePage } from '@inertiajs/react';
import {
    AuthLayout,
    ErrorMessage,
    OrganizationMark,
    RadioPill,
} from '@/components/filemax';
import { Button, buttonVariants } from '@/components/ui/button';
import type { SharedProps } from '@/lib/types';
import { cn } from '@/lib/utils';
import { store } from '@/routes/cli/authorize';

const expiries = [
    { value: '30', label: '30 days' },
    { value: '90', label: '90 days' },
    { value: '365', label: '1 year' },
    { value: 'never', label: 'No expiry' },
] as const;

export default function AuthorizeCli({
    link,
    cancelUrl,
}: {
    link: { challenge: string; port: number; state: string; name: string };
    cancelUrl: string;
}) {
    const { user, organizations } = usePage<SharedProps>().props.auth;

    return (
        <AuthLayout
            title="Sign in to the Filemax CLI"
            description={`“${link.name}” wants to act as ${user?.email ?? 'you'}. Only allow it if you just ran “filemax login”.`}
        >
            <Head title="Sign in to the CLI" />
            <Form action={store()} className="flex flex-col gap-5">
                {({ errors, processing }) => (
                    <>
                        {Object.entries(link).map(([key, value]) => (
                            <input
                                key={key}
                                type="hidden"
                                name={key}
                                value={value}
                            />
                        ))}
                        <fieldset className="flex flex-col gap-2">
                            <legend className="mb-2.5 text-sm font-semibold">
                                Organizations
                            </legend>
                            {organizations.map((organization) => (
                                <label
                                    key={organization.id}
                                    className="flex cursor-pointer items-center gap-3 rounded-lg border border-input p-3 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary"
                                >
                                    <OrganizationMark
                                        name={organization.name}
                                        logoUrl={organization.logo_url}
                                        personal={organization.personal}
                                    />
                                    <span className="flex-1 font-semibold">
                                        {organization.name}
                                    </span>
                                    <input
                                        type="checkbox"
                                        name="organization_ids[]"
                                        value={organization.id}
                                        defaultChecked
                                    />
                                </label>
                            ))}
                            <p className="text-sm text-muted-foreground">
                                The CLI gets one token for each, and you switch
                                with “filemax org:switch”.
                            </p>
                            <ErrorMessage>
                                {errors.organization_ids ??
                                    errors['organization_ids.0']}
                            </ErrorMessage>
                        </fieldset>
                        <fieldset>
                            <legend className="mb-2.5 text-sm font-semibold">
                                Access
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                <RadioPill
                                    name="access"
                                    value="full"
                                    defaultChecked
                                >
                                    Full access
                                </RadioPill>
                                <RadioPill name="access" value="read">
                                    Read only
                                </RadioPill>
                            </div>
                            <ErrorMessage>{errors.access}</ErrorMessage>
                        </fieldset>
                        <fieldset>
                            <legend className="mb-2.5 text-sm font-semibold">
                                Expires
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                {expiries.map((option) => (
                                    <RadioPill
                                        key={option.value}
                                        name="expires_in_days"
                                        value={option.value}
                                        defaultChecked={option.value === '90'}
                                    >
                                        {option.label}
                                    </RadioPill>
                                ))}
                            </div>
                            <ErrorMessage>
                                {errors.expires_in_days}
                            </ErrorMessage>
                        </fieldset>
                        <div className="flex flex-col gap-2">
                            <Button
                                type="submit"
                                size="lg"
                                disabled={processing}
                            >
                                {processing ? 'Signing in…' : 'Allow access'}
                            </Button>
                            <a
                                href={cancelUrl}
                                className={cn(
                                    buttonVariants({
                                        variant: 'outline',
                                        size: 'lg',
                                    }),
                                )}
                            >
                                Cancel
                            </a>
                        </div>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
