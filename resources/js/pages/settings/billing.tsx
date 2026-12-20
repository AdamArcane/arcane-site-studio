import { Form, Head, usePage, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { terms } from '@/routes';
import {
    cancel as cancelPlan,
    checkout as buy,
    edit,
    portal,
} from '@/routes/billing';

type Interval = 'monthly' | 'yearly';

type Website = {
    id: number;
    name: string;
    suspended: boolean;
    included: boolean;
    ninjaStatus: string | null;
    ninjaInterval: Interval | null;
    ninjaCanCancel: boolean;
    ninjaNeedsReview: boolean;
    subscription: {
        interval: Interval | null;
        pastDue: boolean;
        endsAt: string | null;
        paidUntil?: string | null;
    } | null;
    usage: Record<
        keyof typeof usageLabels,
        { remaining: number; limit: number; resetsAt: string | null }
    > | null;
};

const usageLabels = {
    message: 'Assistant messages',
    edit: 'Page edits',
    rewrite: 'Text suggestions',
    generation: 'Page generations',
} as const;

type Props = {
    prices: Partial<Record<Interval, { amount: number; currency: string }>>;
    provider: 'stripe' | 'invoice_ninja';
    canManage: boolean;
    checkout: number | null;
    websites: Website[];
};

const periods: Record<Interval, string> = {
    monthly: 'month',
    yearly: 'year',
};

/** Stripe counts in the currency's smallest unit, which differs by currency. */
function money({ amount, currency }: { amount: number; currency: string }) {
    const format = new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
    });
    const digits = format.resolvedOptions().maximumFractionDigits ?? 2;
    const value = amount / 10 ** digits;

    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
        minimumFractionDigits: Number.isInteger(value) ? 0 : digits,
    }).format(value);
}

function date(value: string) {
    return new Date(value).toLocaleDateString(undefined, {
        dateStyle: 'long',
    });
}

export default function Billing({
    prices,
    provider,
    canManage,
    checkout,
    websites,
}: Props) {
    const { errors, legalPages } = usePage().props;
    const offers = (Object.keys(periods) as Interval[]).flatMap((interval) => {
        const price = prices[interval];

        return price
            ? [{ interval, label: `${money(price)}/${periods[interval]}` }]
            : [];
    });
    // The renewal terms are for a purchase, so they need something to buy.
    const canBuy =
        offers.length > 0 &&
        websites.some(
            (website) =>
                !website.subscription &&
                !website.included &&
                !website.suspended,
        );
    const waiting = websites.some(
        (website) => website.id === checkout && !website.subscription,
    );

    return (
        <>
            <Head title="Plan and billing" />

            <h1 className="sr-only">Plan and billing</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Plan and billing"
                    description="An account can have one Free website; upgrade it to add another. Plus is bought for one website at a time. It adds your own domain, a monthly AI allowance and visitor confirmation emails, and removes the Arcane Sites badge."
                />

                {waiting && <Waiting />}
                <InputError message={errors.billing} role="alert" />

                {websites.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        You have no websites yet.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {websites.map((website) => (
                            <li key={website.id} className="space-y-3 p-4">
                                <div className="flex items-start justify-between gap-3">
                                    <p className="min-w-0 font-medium wrap-anywhere">
                                        {website.name}
                                    </p>
                                    <Badge
                                        variant={
                                            website.subscription ||
                                            website.included
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {website.subscription ||
                                        website.included
                                            ? 'Plus'
                                            : 'Free'}
                                    </Badge>
                                </div>
                                <Plan website={website} offers={offers} />
                                {website.ninjaCanCancel && (
                                    <Form {...cancelPlan.form(website.id)}>
                                        {({ processing }) => (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Cancel renewal
                                            </Button>
                                        )}
                                    </Form>
                                )}
                                {website.ninjaNeedsReview && (
                                    <p
                                        className="text-sm text-muted-foreground"
                                        role="status"
                                    >
                                        Billing is being reviewed. Contact
                                        support if this continues.
                                    </p>
                                )}
                                <Usage usage={website.usage} />
                            </li>
                        ))}
                    </ul>
                )}

                {canBuy && (
                    <p className="text-sm text-muted-foreground">
                        {provider === 'invoice_ninja'
                            ? 'Plus renews until you cancel it. Enable automatic payments during checkout if offered.'
                            : 'Plus renews automatically until you cancel it.'}
                        {legalPages && (
                            <>
                                {' '}
                                <a href={terms.url()} className="underline">
                                    Terms
                                </a>
                            </>
                        )}
                    </p>
                )}

                {canManage && (
                    <div className="space-y-2 border-t pt-5">
                        <Form {...portal.form()}>
                            {({ processing }) => (
                                <Button variant="outline" disabled={processing}>
                                    Manage billing
                                </Button>
                            )}
                        </Form>
                        <p className="text-sm text-muted-foreground">
                            Change your card, download invoices or cancel a
                            plan. This opens{' '}
                            {provider === 'invoice_ninja'
                                ? 'the billing portal'
                                : 'Stripe'}
                            .
                        </p>
                    </div>
                )}
            </div>
        </>
    );
}

function Plan({
    website,
    offers,
}: {
    website: Website;
    offers: { interval: Interval; label: string }[];
}) {
    const { subscription } = website;

    if (subscription) {
        const offer = offers.find(
            (candidate) => candidate.interval === subscription.interval,
        );

        return (
            <div className="space-y-1 text-sm text-muted-foreground">
                <p>
                    {subscription.endsAt
                        ? `Cancelled. Plus stays on until ${date(subscription.endsAt)}.`
                        : `Renews automatically${offer ? ` at ${offer.label}` : ''}.`}
                </p>
                {subscription.paidUntil && !subscription.endsAt && (
                    <p>Paid through {date(subscription.paidUntil)}.</p>
                )}
                {subscription.pastDue && (
                    <p className="text-destructive" role="alert">
                        The last payment failed. Update your card under Manage
                        billing to keep Plus.
                    </p>
                )}
            </div>
        );
    }

    if (website.included) {
        return (
            <p className="text-sm text-muted-foreground">
                Included with this website at no charge.
            </p>
        );
    }

    if (website.suspended) {
        return (
            <p className="text-sm text-muted-foreground">
                This website is suspended, so it cannot be upgraded.
            </p>
        );
    }

    if (website.ninjaCanCancel && website.ninjaStatus !== 'pending') {
        return (
            <p className="text-sm text-muted-foreground">
                Check your outstanding invoice in Manage billing before starting
                a new plan.
            </p>
        );
    }

    if (website.ninjaCanCancel && website.ninjaInterval) {
        offers = offers.filter(
            (offer) => offer.interval === website.ninjaInterval,
        );
    }

    if (offers.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Plus cannot be bought right now.
            </p>
        );
    }

    return (
        <Form {...buy.form(website.id)} className="flex flex-wrap gap-2">
            {({ processing }) =>
                offers.map((offer) => (
                    <Button
                        key={offer.interval}
                        name="interval"
                        value={offer.interval}
                        variant={
                            offer.interval === 'monthly' ? 'default' : 'outline'
                        }
                        disabled={processing}
                        aria-label={`Get Plus for ${website.name} at ${offer.label}`}
                    >
                        {website.ninjaCanCancel
                            ? 'Resume checkout'
                            : 'Get Plus'}
                        , {offer.label}
                    </Button>
                ))
            }
        </Form>
    );
}

function Usage({ usage }: { usage: Website['usage'] }) {
    if (!usage) {
        return null;
    }
    // Plus resets monthly. A Free allowance is once per account.
    const resetsAt = usage.message.resetsAt;

    return (
        <div className="space-y-1 border-t pt-3 text-sm">
            <p className="font-medium">
                {resetsAt ? 'AI left this month' : 'Free AI left'}
            </p>
            <dl className="space-y-1 text-muted-foreground">
                {Object.entries(usageLabels).map(([kind, label]) => {
                    const { remaining, limit } =
                        usage[kind as keyof typeof usageLabels];

                    return (
                        <div key={kind} className="flex justify-between gap-3">
                            <dt>{label}</dt>
                            <dd className="tabular-nums">
                                {remaining} of {limit}
                            </dd>
                        </div>
                    );
                })}
            </dl>
            {resetsAt && (
                <p className="text-muted-foreground">
                    Resets on{' '}
                    {new Date(resetsAt).toLocaleDateString(undefined, {
                        dateStyle: 'long',
                        timeZone: 'UTC',
                    })}
                    .
                </p>
            )}
        </div>
    );
}

/** Stripe confirms a payment by webhook, which can land after the owner returns. */
function Waiting() {
    const { stop } = usePoll(3000, { only: ['websites', 'canManage'] });

    useEffect(() => {
        const timeout = window.setTimeout(stop, 60000);

        return () => window.clearTimeout(timeout);
    }, [stop]);

    return (
        <p
            className="rounded-lg border bg-background p-3 text-sm"
            role="status"
        >
            Your plan updates here as soon as billing confirms the payment.
        </p>
    );
}

Billing.layout = {
    breadcrumbs: [{ title: 'Plan and billing', href: edit() }],
};
