import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { apply, edit, index } from '@/routes/proposals';
import { show as showSite } from '@/routes/sites';

type Props = {
    site: SiteSummary;
    proposal: {
        id: number;
        status: ProposalStatus;
        version: number;
        brief: string;
    };
    pages: { title: string; slug: string; replaces: string | null }[];
};

export default function ReviewProposal({ site, proposal, pages }: Props) {
    const isGenerating =
        proposal.status === 'queued' || proposal.status === 'generating';
    const { start, stop } = usePoll(
        2500,
        { only: ['proposal', 'pages'] },
        { autoStart: false },
    );
    const params = { site: site.id, proposal: proposal.id };

    useEffect(() => {
        if (isGenerating) {
            start();
        }

        return stop;
    }, [isGenerating, start, stop]);

    return (
        <main className="mx-auto w-full max-w-4xl space-y-6 p-5 sm:p-10">
            <Head title="Review proposal" />
            <header className="space-y-3">
                <Link
                    href={index(site.id)}
                    className="text-sm text-muted-foreground underline"
                >
                    All proposals
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Website proposal
                </h1>
                <p role="status" className="text-sm font-medium">
                    {proposalStatus[proposal.status]}
                </p>
            </header>
            {isGenerating && (
                <p>
                    Pages will appear here when they’re ready. You can return to
                    this proposal at any time.
                </p>
            )}
            {proposal.status === 'failed' && (
                <div className="space-y-3">
                    <p>
                        Generation failed. Your website drafts are unchanged.
                        You can submit a new proposal.
                    </p>
                    <Button asChild variant="outline">
                        <Link href={index(site.id)}>Try again</Link>
                    </Button>
                </div>
            )}
            {proposal.status === 'applied' && (
                <div className="space-y-3">
                    <p>
                        The proposed pages were saved to your website as drafts.
                    </p>
                    <Button asChild>
                        <Link href={showSite(site.id)}>View website pages</Link>
                    </Button>
                </div>
            )}
            {proposal.status === 'ready' && (
                <section className="space-y-4">
                    <h2 className="text-xl font-semibold">Proposed pages</h2>
                    <p className="text-sm text-muted-foreground">
                        Open each page in Puck and save any edits. Applying this
                        proposal writes all the changes shown below to your
                        website drafts.
                    </p>
                    <ul className="space-y-3">
                        {pages.map((page, position) => (
                            <li
                                key={page.slug}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                            >
                                <div className="min-w-0">
                                    <h3 className="font-semibold wrap-anywhere">
                                        {page.title}
                                    </h3>
                                    <p className="text-sm wrap-anywhere text-muted-foreground">
                                        /{page.slug}
                                    </p>
                                    <p className="mt-1 text-sm">
                                        {page.replaces
                                            ? `Replaces the draft for ${page.replaces}`
                                            : 'Adds a new page'}
                                    </p>
                                </div>
                                <Button asChild variant="outline">
                                    <Link
                                        href={edit({
                                            ...params,
                                            index: position,
                                        })}
                                        aria-label={`Review ${page.title} in Puck`}
                                    >
                                        Review in Puck
                                    </Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <Form {...apply.form(params)} className="space-y-2">
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="version"
                                    value={proposal.version}
                                />
                                <InputError message={errors.version} />
                                <Button disabled={processing}>
                                    Apply proposed pages
                                </Button>
                            </>
                        )}
                    </Form>
                </section>
            )}
            <details className="rounded-xl border p-4">
                <summary className="cursor-pointer font-medium">
                    Business brief
                </summary>
                <p className="mt-3 text-sm wrap-anywhere whitespace-pre-wrap">
                    {proposal.brief}
                </p>
            </details>
        </main>
    );
}
