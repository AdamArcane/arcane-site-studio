import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { edit } from '@/routes/billing';

type Props = {
    plan: 'free' | 'plus';
    siteLimit: number;
    activeSites: number;
    endsAt: string | null;
};

export default function AccountBilling({
    plan,
    siteLimit,
    activeSites,
    endsAt,
}: Props) {
    return (
        <>
            <Head title="Plan and billing" />
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Plan and billing"
                    description="One plan for all your websites."
                />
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
                    {plan === 'plus' && endsAt && (
                        <p className="text-sm text-muted-foreground">
                            Paid access through{' '}
                            {new Date(endsAt).toLocaleDateString()}.
                        </p>
                    )}
                    {activeSites > siteLimit && (
                        <p role="alert" className="text-sm text-destructive">
                            Your account is over its website limit. Archive
                            extra websites or upgrade before adding more.
                        </p>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={dashboard()}>Manage websites</Link>
                    </Button>
                </section>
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
                <p className="text-sm text-muted-foreground">
                    Self-service subscription checkout is not available yet.
                </p>
            </div>
        </>
    );
}

AccountBilling.layout = {
    breadcrumbs: [{ title: 'Plan and billing', href: edit() }],
};
