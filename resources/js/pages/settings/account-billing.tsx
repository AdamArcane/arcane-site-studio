import { Form, Head, Link, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { accountCheckout, edit, keepSite, portal } from '@/routes/billing';

type Props = {
    plan: 'free' | 'plus';
    siteLimit: number;
    activeSites: number;
    overLimit: {
        deadline: string | null;
        keptSiteId: number;
        websites: { id: number; name: string }[];
    } | null;
    endsAt: string | null;
    canManage: boolean;
    intervals: string[];
    status: string | null;
    checkoutEnabled: boolean;
    awaitingPayment: boolean;
    awaitingCancellation: boolean;
};

export default function AccountBilling({
    plan,
    siteLimit,
    activeSites,
    overLimit,
    endsAt,
    canManage,
    intervals,
    status,
    checkoutEnabled,
    awaitingPayment,
    awaitingCancellation,
}: Props) {
    const { errors } = usePage().props;

    return (
        <>
            <Head title="Plan and billing" />
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Plan and billing"
                    description="One plan for all your websites."
                />
                {awaitingPayment && (
                    <Waiting
                        message="If you just paid, your plan updates here as soon as the payment is confirmed."
                        timedOutMessage="Still waiting for your payment to be confirmed. Refresh in a few minutes. Your plan will update once it arrives."
                    />
                )}
                {awaitingCancellation && (
                    <Waiting
                        message="Your cancellation was received. This page updates in a moment."
                        timedOutMessage="Your cancellation was received but has not appeared here yet. Refresh in a few minutes."
                    />
                )}
                <section className="space-y-3 rounded-lg border p-4">
                    <div className="flex items-center justify-between">
                        <h2 className="font-medium">Your current plan</h2>
                        <Badge>{plan === 'plus' ? 'Plus' : 'Free'}</Badge>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {activeSites} of {siteLimit} active websites
                    </p>
                    <progress
                        className="h-2 w-full accent-primary"
                        max={siteLimit}
                        value={Math.min(activeSites, siteLimit)}
                        aria-label="Active website slots used"
                    />
                    {plan === 'plus' && endsAt && status === 'cancelled' && (
                        <p className="text-sm" role="status">
                            Your Plus subscription is cancelled and will not
                            renew. You keep Plus until{' '}
                            {new Date(endsAt).toLocaleDateString()}.
                        </p>
                    )}
                    {plan === 'plus' && endsAt && status !== 'cancelled' && (
                        <p className="text-sm text-muted-foreground">
                            Paid access through{' '}
                            {new Date(endsAt).toLocaleDateString()}.
                        </p>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={dashboard()}>Manage websites</Link>
                    </Button>
                </section>
                {overLimit && <KeepWebsite {...overLimit} />}
                <div className="grid gap-3 sm:grid-cols-2">
                    <section className="space-y-2 rounded-lg border p-4">
                        <h2 className="font-semibold">Free</h2>
                        <p className="font-medium">1 active website</p>
                        <ul className="list-disc space-y-1 pl-4 text-sm text-muted-foreground">
                            <li>Visual website builder</li>
                            <li>Hosted website address</li>
                            <li>Starter AI allowance</li>
                        </ul>
                    </section>
                    <section className="space-y-2 rounded-lg border p-4">
                        <h2 className="font-semibold">Plus</h2>
                        <p className="font-medium">Up to 3 active websites</p>
                        <ul className="list-disc space-y-1 pl-4 text-sm text-muted-foreground">
                            <li>Custom domains</li>
                            <li>Shared monthly AI and storage</li>
                            <li>Visitor confirmation emails</li>
                            <li>Custom CSS and no Arcane Sites badge</li>
                        </ul>
                    </section>
                </div>
                <InputError message={errors.billing} role="alert" />
                {status === 'past_due' && (
                    <p role="alert" className="text-sm text-destructive">
                        Your latest payment is overdue. Manage billing to keep
                        your Plus plan.
                    </p>
                )}
                {intervals.length > 0 && (
                    <Form
                        {...accountCheckout.form()}
                        className="flex flex-wrap gap-2"
                    >
                        {({ processing }) =>
                            intervals.map((interval) => (
                                <Button
                                    key={interval}
                                    name="interval"
                                    value={interval}
                                    disabled={processing}
                                >
                                    {interval === 'monthly'
                                        ? 'Get Plus monthly'
                                        : 'Get Plus annually'}
                                </Button>
                            ))
                        }
                    </Form>
                )}
                {!checkoutEnabled && !canManage && (
                    <p className="text-sm text-muted-foreground">
                        Subscription checkout is not available yet.
                    </p>
                )}
                {canManage && (
                    <Form {...portal.form()}>
                        {({ processing }) => (
                            <Button variant="outline" disabled={processing}>
                                Manage billing
                            </Button>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}

/** Shown while the account has more active websites than the plan includes. */
function KeepWebsite({
    deadline,
    keptSiteId,
    websites,
}: NonNullable<Props['overLimit']>) {
    return (
        <Form
            {...keepSite.form()}
            options={{ preserveScroll: true }}
            className="rounded-lg border border-destructive/50 p-4"
        >
            {({ processing, errors }) => (
                <fieldset className="space-y-3">
                    <legend className="sr-only">Website to keep online</legend>
                    <h2 className="font-medium">Choose a website to keep</h2>
                    <p className="text-sm" role="status">
                        {deadline
                            ? `All your websites stay online until ${new Date(deadline).toLocaleDateString()}.`
                            : 'Your websites stay online for at least 30 days.'}{' '}
                        After that, only the one chosen here stays online. The
                        others are archived, not deleted. Get Plus to keep up to
                        three.
                    </p>
                    <div className="space-y-1">
                        {websites.map((website) => (
                            <label
                                key={website.id}
                                className="flex min-h-11 items-center gap-3 text-sm"
                            >
                                <input
                                    type="radio"
                                    name="site"
                                    value={website.id}
                                    defaultChecked={website.id === keptSiteId}
                                    className="size-4 shrink-0 accent-primary"
                                />
                                <span className="min-w-0 wrap-anywhere">
                                    {website.name}
                                </span>
                            </label>
                        ))}
                    </div>
                    <InputError message={errors.site} role="alert" />
                    <Button disabled={processing}>Save choice</Button>
                </fieldset>
            )}
        </Form>
    );
}

const WAIT_MS = 120000;

/** Payments and cancellations are confirmed by webhook, which can land after the owner returns. */
function Waiting({
    message,
    timedOutMessage,
}: {
    message: string;
    timedOutMessage: string;
}) {
    const [timedOut, setTimedOut] = useState(false);
    const { stop } = usePoll(
        3000,
        {
            only: [
                'plan',
                'siteLimit',
                'activeSites',
                'overLimit',
                'endsAt',
                'status',
                'intervals',
                'canManage',
                'awaitingPayment',
                'awaitingCancellation',
            ],
        },
        { autoStart: !timedOut },
    );

    useEffect(() => {
        const timeout = window.setTimeout(() => {
            stop();
            setTimedOut(true);
        }, WAIT_MS);

        return () => window.clearTimeout(timeout);
    }, [stop]);

    return (
        <p
            className="rounded-lg border bg-background p-3 text-sm"
            role="status"
        >
            {timedOut ? timedOutMessage : message}
        </p>
    );
}

AccountBilling.layout = {
    breadcrumbs: [{ title: 'Plan and billing', href: edit() }],
};
