import { Form, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { PlusComingSoon } from '@/components/plus-coming-soon';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit as editBilling } from '@/routes/billing';
import { check, destroy, store } from '@/routes/site-domain';

export type CustomDomain = {
    allowed: boolean;
    upgrade: boolean;
    target: string;
    domain: {
        hostname: string;
        status: 'pending' | 'securing' | 'active';
        problem: string | null;
        txtName: string;
        txtValue: string;
    } | null;
};

const statuses = {
    pending: 'Waiting for DNS',
    securing: 'Setting up HTTPS',
    active: 'Connected',
};

export function CustomDomainSection({
    siteId,
    customDomain: { allowed, upgrade, target, domain },
    liveUrl,
}: {
    siteId: number;
    customDomain: CustomDomain;
    /** The address visitors use now, or null while the website is not live. */
    liveUrl: string | null;
}) {
    return (
        <section className="space-y-4 rounded-xl border bg-card p-5">
            <h2 className="font-serif text-2xl tracking-tight">
                Custom domain
            </h2>
            {!allowed && domain && (
                <p className="text-sm text-muted-foreground">
                    Custom domains are off for this website. Visitors to this
                    domain are sent to the hosted address.
                </p>
            )}
            {upgrade && (
                <div className="space-y-3">
                    <p className="text-sm wrap-anywhere">
                        {liveUrl
                            ? `Your website is live at ${new URL(liveUrl).host}. Use your own domain instead with Plus.`
                            : 'Use your own domain for this website with Plus.'}
                    </p>
                    <PlusComingSoon />
                    <Button asChild>
                        <Link href={editBilling()}>See Plus</Link>
                    </Button>
                </div>
            )}
            {!domain && allowed && (
                <Form {...store.form(siteId)} className="grid max-w-lg gap-2">
                    {({ errors, processing }) => (
                        <>
                            <Label htmlFor="hostname">Domain you own</Label>
                            <Input
                                id="hostname"
                                name="hostname"
                                required
                                maxLength={300}
                                placeholder="www.example.com"
                                autoCapitalize="none"
                                autoCorrect="off"
                                spellCheck={false}
                                inputMode="url"
                                aria-describedby="hostname-help"
                            />
                            <p
                                id="hostname-help"
                                className="text-sm text-muted-foreground"
                            >
                                Use a name starting with www. if you can. Not
                                every DNS provider can connect a bare domain
                                such as example.com.
                            </p>
                            <InputError message={errors.hostname} />
                            <Button className="w-fit" disabled={processing}>
                                Connect domain
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {domain && (
                <>
                    <div>
                        <p className="font-medium wrap-anywhere">
                            {domain.hostname}
                        </p>
                        <p
                            className="text-sm text-muted-foreground"
                            role="status"
                        >
                            {statuses[domain.status]}
                        </p>
                    </div>
                    {allowed && domain.status !== 'active' && (
                        <div className="space-y-3">
                            <p className="text-sm">
                                Add these two records where you manage this
                                domain’s DNS, then check again.
                            </p>
                            <DnsRecord
                                type="CNAME"
                                name={domain.hostname}
                                value={target}
                            />
                            <DnsRecord
                                type="TXT"
                                name={domain.txtName}
                                value={domain.txtValue}
                            />
                            <p className="text-sm text-muted-foreground">
                                Some providers add your domain to the name for
                                you. For a bare domain, use an ALIAS or
                                flattened CNAME record, or connect www. and
                                forward the bare domain to it.
                            </p>
                        </div>
                    )}
                    {domain.problem && allowed && (
                        <p className="text-sm" role="alert">
                            {domain.problem}
                        </p>
                    )}
                    <div className="flex flex-wrap items-start gap-2">
                        {allowed && domain.status !== 'active' && (
                            <Form {...check.form(siteId)}>
                                {({ processing }) => (
                                    <Button disabled={processing}>
                                        {processing ? 'Checking…' : 'Check now'}
                                    </Button>
                                )}
                            </Form>
                        )}
                        <Form
                            {...destroy.form(siteId)}
                            onBefore={() =>
                                window.confirm(
                                    `Disconnect ${domain.hostname}? Your website stays at its hosted address.`,
                                )
                            }
                        >
                            {({ processing }) => (
                                <Button variant="outline" disabled={processing}>
                                    Disconnect
                                </Button>
                            )}
                        </Form>
                    </div>
                </>
            )}
        </section>
    );
}

function DnsRecord({
    type,
    name,
    value,
}: {
    type: string;
    name: string;
    value: string;
}) {
    return (
        <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 rounded-lg border bg-background p-3 text-sm">
            <dt className="text-muted-foreground">Type</dt>
            <dd>{type}</dd>
            <dt className="text-muted-foreground">Name</dt>
            <dd className="font-mono break-all select-all">{name}</dd>
            <dt className="text-muted-foreground">Value</dt>
            <dd className="font-mono break-all select-all">{value}</dd>
        </dl>
    );
}
