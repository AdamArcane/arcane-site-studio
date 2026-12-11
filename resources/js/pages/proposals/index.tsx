import { Form, Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { show, store } from '@/routes/proposals';
import { show as showSite } from '@/routes/sites';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';

type Props = {
    site: SiteSummary;
    requestKey: string;
    generationAvailable: boolean;
    proposals: Paginated<{
        id: number;
        status: ProposalStatus;
        created_at: string;
    }>;
};

export default function Proposals({
    site,
    requestKey,
    generationAvailable,
    proposals,
}: Props) {
    return (
        <main className="mx-auto w-full max-w-4xl space-y-8 p-5 sm:p-10">
            <Head title="Generate pages" />
            <header className="space-y-3">
                <Link
                    href={showSite(site.id)}
                    className="text-sm text-muted-foreground underline"
                >
                    {site.name}
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Generate pages
                </h1>
            </header>
            {generationAvailable ? (
                <Form
                    {...store.form(site.id)}
                    className="space-y-3 rounded-xl border bg-card p-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="request_key"
                                value={requestKey}
                            />
                            <Label htmlFor="brief">Business brief</Label>
                            <p
                                id="brief-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Describe your business, customers, services, and
                                the pages you want. Your brief and website name
                                are sent to OpenAI to generate the proposal.
                            </p>
                            <textarea
                                id="brief"
                                name="brief"
                                aria-describedby="brief-hint"
                                className="block min-h-40 w-full rounded-md border bg-background p-3 focus-visible:outline-2 focus-visible:outline-ring"
                                minLength={20}
                                maxLength={4000}
                                required
                            />
                            <InputError message={errors.brief} />
                            <Button disabled={processing}>
                                Generate proposal
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <p role="status" className="rounded-xl border p-4 text-sm">
                    AI generation is unavailable until an OpenAI API key is
                    configured.
                </p>
            )}
            {proposals.data.length > 0 && (
                <section className="space-y-4">
                    <h2 className="text-xl font-semibold">
                        Previous proposals
                    </h2>
                    <ul className="divide-y rounded-xl border">
                        {proposals.data.map((proposal) => (
                            <li
                                key={proposal.id}
                                className="flex flex-wrap items-center justify-between gap-2 p-4"
                            >
                                <Link
                                    href={show({
                                        site: site.id,
                                        proposal: proposal.id,
                                    })}
                                    className="font-medium underline"
                                >
                                    Proposal {proposal.id}
                                </Link>
                                <span className="text-sm text-muted-foreground">
                                    {proposalStatus[proposal.status]}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <Pagination {...proposals} />
                </section>
            )}
        </main>
    );
}
