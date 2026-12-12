import { Form, Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';
import type { Paginated, SavedPage, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { revision, show, store } from '@/routes/page-edits';
import { edit } from '@/routes/pages';

type Props = {
    site: SiteSummary;
    page: SavedPage;
    generationAvailable: boolean;
    requestKey: string;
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
    proposals,
    revisions,
}: Props) {
    const params = { site: site.id, page: page.id };

    return (
        <main className="mx-auto w-full max-w-4xl space-y-8 p-5 sm:p-10">
            <Head title={`AI edits · ${page.title}`} />
            <header className="space-y-3">
                <Link
                    href={edit(params)}
                    className="text-sm text-muted-foreground underline"
                >
                    Back to editor
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">AI edits</h1>
                <p className="text-sm text-muted-foreground">
                    {page.title} · Saved version {page.draft_version}
                </p>
            </header>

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
                            <Button disabled={processing}>Request edit</Button>
                        </>
                    )}
                </Form>
            ) : (
                <p role="status" className="rounded-xl border p-4 text-sm">
                    AI editing requires an OpenAI API key.
                </p>
            )}

            <section className="space-y-3">
                <h2 className="text-xl font-semibold">Edit requests</h2>
                {proposals.data.length > 0 ? (
                    <ul className="divide-y rounded-xl border">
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
                <h2 className="text-xl font-semibold">Revision history</h2>
                {revisions.data.length > 0 ? (
                    <ul className="divide-y rounded-xl border">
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
        </main>
    );
}
