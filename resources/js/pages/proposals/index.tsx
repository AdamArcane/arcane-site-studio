import { Head, Link } from '@inertiajs/react';
import { WebsiteWizard } from './wizard';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import { show } from '@/routes/proposals';
import { show as showSite } from '@/routes/sites';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';

import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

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
        <WorkspacePage compact>
            <Head title="Generate pages" />
            <WorkspaceHeader
                title="Generate pages"
                back={{ href: showSite(site.id), label: site.name }}
            />
            {generationAvailable ? (
                <WebsiteWizard
                    siteId={site.id}
                    siteName={site.name}
                    requestKey={requestKey}
                />
            ) : (
                <p role="status" className="rounded-xl border p-4 text-sm">
                    AI generation is unavailable until an OpenAI API key is
                    configured.
                </p>
            )}
            {proposals.data.length > 0 && (
                <section className="space-y-4">
                    <h2 className="font-serif text-2xl tracking-tight">
                        Previous proposals
                    </h2>
                    <ul className="divide-y rounded-xl border bg-card">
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
        </WorkspacePage>
    );
}
