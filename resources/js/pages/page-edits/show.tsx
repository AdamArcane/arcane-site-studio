import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';
import type { SavedPage, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { apply, edit, index } from '@/routes/page-edits';
import { edit as editPage, preview } from '@/routes/pages';

type Props = {
    site: SiteSummary;
    page: SavedPage;
    proposal: {
        id: number;
        instruction: string;
        status: ProposalStatus;
        source_version: number;
        version: number;
    };
};

export default function ReviewEdit({ site, page, proposal }: Props) {
    const pageParams = { site: site.id, page: page.id };
    const params = { ...pageParams, editProposal: proposal.id };
    const isGenerating =
        proposal.status === 'queued' || proposal.status === 'generating';
    const isStale = proposal.source_version !== page.draft_version;
    const { start, stop } = usePoll(
        2500,
        { only: ['proposal', 'page'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (isGenerating) {
            start();
        }

        return stop;
    }, [isGenerating, start, stop]);

    return (
        <main className="mx-auto w-full max-w-4xl space-y-6 p-5 sm:p-10">
            <Head title={`Review AI edit · ${page.title}`} />
            <header className="space-y-3">
                <Link
                    href={index(pageParams)}
                    className="text-sm text-muted-foreground underline"
                >
                    AI edits and revision history
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Review AI edit
                </h1>
                <p role="status" className="text-sm font-medium">
                    {proposalStatus[proposal.status]} · {page.title}
                </p>
            </header>
            <section className="space-y-2 rounded-xl border bg-card p-5">
                <h2 className="font-semibold">Your request</h2>
                <p className="text-sm wrap-anywhere whitespace-pre-wrap">
                    {proposal.instruction}
                </p>
            </section>
            {isGenerating && (
                <p>
                    You can return here to review the proposal when it’s ready.
                </p>
            )}
            {proposal.status === 'failed' && (
                <Button asChild variant="outline">
                    <Link href={index(pageParams)}>Request another edit</Link>
                </Button>
            )}
            {proposal.status === 'ready' && (
                <section className="space-y-4">
                    <p className="text-sm text-muted-foreground">
                        {isStale
                            ? `This proposal uses version ${proposal.source_version}. The saved draft is now at version ${page.draft_version}. Request a new edit to work from the current draft.`
                            : `This proposal uses saved version ${proposal.source_version}. Open it in Puck to review the changes and save any adjustments before applying.`}
                    </p>
                    <div className="flex flex-wrap gap-3">
                        <Button asChild variant="outline">
                            <Link href={edit(params)}>Review in Puck</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <a
                                href={preview.url(pageParams)}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Preview saved draft
                            </a>
                        </Button>
                    </div>
                    {isStale ? (
                        <Button asChild>
                            <Link href={index(pageParams)}>
                                Request a new edit
                            </Link>
                        </Button>
                    ) : (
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
                                        Apply to saved draft
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </section>
            )}
            {proposal.status === 'applied' && (
                <section className="space-y-3">
                    <p>The earlier draft is available in revision history.</p>
                    <Button asChild>
                        <Link href={editPage(pageParams)}>
                            Open page editor
                        </Link>
                    </Button>
                </section>
            )}
        </main>
    );
}
