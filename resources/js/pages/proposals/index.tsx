import { Head, Link } from '@inertiajs/react';
import { PageSelection } from '@/builder/page-selection';
import { Pagination } from '@/builder/pagination';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';
import type { Paginated, SiteSummary } from '@/builder/types';
import { AiAllowance } from '@/components/ai-allowance';
import type { Allowance } from '@/components/ai-allowance';
import { Button } from '@/components/ui/button';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { show } from '@/routes/proposals';
import { settings } from '@/routes/sites';

type Props = {
    site: SiteSummary & { website_brief: string | null };
    requestKey: string;
    generationAvailable: boolean;
    allowance: Allowance;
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
    allowance,
    proposals,
}: Props) {
    const brief = site.website_brief;
    const excerptLength = 280;
    const editBriefUrl = `${settings.url(site.id)}#website-brief`;
    const submissionBlock = !generationAvailable
        ? 'AI generation is unavailable until an OpenAI API key is configured.'
        : !brief
          ? 'Save your website details before generating pages.'
          : allowance?.remaining === 0
            ? 'No website generations are left.'
            : null;

    return (
        <WorkspacePage compact>
            <Head title="Generate pages" />
            <WorkspaceHeader title="Generate pages" />
            <section
                className="space-y-3 rounded-xl border bg-card p-5 sm:p-7"
                aria-labelledby="generation-brief"
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2
                        id="generation-brief"
                        className="font-serif text-2xl tracking-tight"
                    >
                        Website brief
                    </h2>
                    <Button asChild variant="outline">
                        <Link href={editBriefUrl}>
                            {brief
                                ? 'Edit website details'
                                : 'Add website details'}
                        </Link>
                    </Button>
                </div>
                {brief ? (
                    <>
                        <p className="text-sm wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                            {brief.length > excerptLength
                                ? `${brief.slice(0, excerptLength).trimEnd()}…`
                                : brief}
                        </p>
                        {brief.length > excerptLength && (
                            <details className="space-y-2 text-sm text-muted-foreground">
                                <summary className="w-fit cursor-pointer font-medium text-primary">
                                    Read full brief
                                </summary>
                                <p className="wrap-anywhere whitespace-pre-wrap">
                                    {brief}
                                </p>
                            </details>
                        )}
                        {generationAvailable && (
                            <p className="text-xs text-muted-foreground">
                                Your website name, brief, and page selections
                                are sent to OpenAI when you generate pages.
                            </p>
                        )}
                    </>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Choose a site type and add a description in Website
                        settings to generate pages.
                    </p>
                )}
            </section>
            <PageSelection
                key={site.id}
                siteId={site.id}
                requestKey={requestKey}
                submissionBlock={submissionBlock}
                note={
                    <AiAllowance
                        allowance={allowance}
                        unit="website generation"
                    />
                }
            />
            {proposals.data.length > 0 && (
                <section className="space-y-4">
                    <h2 className="font-serif text-2xl tracking-tight">
                        Generation history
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
                                    Generation {proposal.id}
                                </Link>
                                <span className="text-sm text-muted-foreground">
                                    {proposal.status === 'applied'
                                        ? 'Saved as drafts'
                                        : proposalStatus[proposal.status]}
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

Proposals.layout = siteToolLayout;
