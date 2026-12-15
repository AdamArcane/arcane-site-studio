import { Form, Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';
import type { Paginated, SavedPage, SiteSummary } from '@/builder/types';
import { AiAllowance } from '@/components/ai-allowance';
import type { Allowance } from '@/components/ai-allowance';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { revision, show, store } from '@/routes/page-edits';
import { edit } from '@/routes/pages';

import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

type Props = {
    site: SiteSummary;
    page: SavedPage;
    generationAvailable: boolean;
    requestKey: string;
    allowance: Allowance;
    proposals: Paginated<{
        id: number;
        instruction: string;
        status: ProposalStatus;
        source_version: number;
    }>;
    revisions: Paginated<{ id: number; version: number }>;
};

export default function PageEdits({
    site,
    page,
    generationAvailable,
    requestKey,
    allowance,
    proposals,
    revisions,
}: Props) {
    const params = { site: site.id, page: page.id };

    return (
        <WorkspacePage compact>
            <Head title={`AI edits · ${page.title}`} />
            <WorkspaceHeader
                title="AI edits"
                back={{ href: edit(params), label: 'Back to editor' }}
            >
                <p className="text-sm">
                    {page.title} · Saved version {page.draft_version}
                </p>
            </WorkspaceHeader>

            {generationAvailable ? (
                <Form
                    {...store.form(params)}
                    className="space-y-3 rounded-xl border bg-card p-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="request_key"
                                value={requestKey}
                            />
                            <input
                                type="hidden"
                                name="version"
                                value={page.draft_version}
                            />
                            <Label htmlFor="instruction">
                                What would you like to change?
                            </Label>
                            <p
                                id="instruction-hint"
                                className="text-sm text-muted-foreground"
                            >
                                OpenAI receives your request and the saved page
                                sections. You can review the proposed changes in
                                the editor before applying them.
                            </p>
                            <textarea
                                id="instruction"
                                name="instruction"
                                aria-describedby="instruction-hint"
                                className="block min-h-28 w-full rounded-md border bg-background p-3 focus-visible:outline-2 focus-visible:outline-ring"
                                placeholder="Shorten the headline and make the call to action clearer."
                                maxLength={4000}
                                required
                            />
                            <InputError
                                message={errors.instruction ?? errors.version}
                            />
                            <AiAllowance
                                allowance={allowance}
                                unit="AI page edit"
                            />
                            <Button
                                disabled={
                                    processing || allowance?.remaining === 0
                                }
                            >
                                Request edit
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <p role="status" className="rounded-xl border p-4 text-sm">
                    AI editing requires an OpenAI API key.
                </p>
            )}

            <section className="space-y-3">
                <h2 className="font-serif text-2xl tracking-tight">
                    Edit requests
                </h2>
                {proposals.data.length > 0 ? (
                    <ul className="divide-y rounded-xl border bg-card">
                        {proposals.data.map((proposal) => (
                            <li key={proposal.id} className="space-y-1 p-4">
                                <Link
                                    href={show({
                                        ...params,
                                        editProposal: proposal.id,
                                    })}
                                    className="line-clamp-2 font-medium wrap-anywhere underline"
                                >
                                    {proposal.instruction}
                                </Link>
                                <p className="text-sm text-muted-foreground">
                                    {proposalStatus[proposal.status]} · Based on
                                    version {proposal.source_version}
                                </p>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        No edit requests yet.
                    </p>
                )}
                <Pagination {...proposals} />
            </section>

            <section className="space-y-3">
                <h2 className="font-serif text-2xl tracking-tight">
                    Revision history
                </h2>
                {revisions.data.length > 0 ? (
                    <ul className="divide-y rounded-xl border bg-card">
                        {revisions.data.map((item) => (
                            <li key={item.id} className="p-4">
                                <Link
                                    href={revision({
                                        ...params,
                                        revision: item.id,
                                    })}
                                    className="font-medium underline"
                                >
                                    Preview version {item.version}
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        The previous draft will appear here when you apply an AI
                        edit.
                    </p>
                )}
                <Pagination {...revisions} />
            </section>
        </WorkspacePage>
    );
}

PageEdits.layout = siteToolLayout;
