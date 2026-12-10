import type { BuilderDocument } from '@/builder/components';
import { DraftCanvas } from '@/builder/draft-canvas';
import type { SiteSummary } from '@/builder/types';
import { draft, show } from '@/routes/proposals';

type Props = {
    site: SiteSummary;
    proposal: { id: number; version: number };
    page: { index: number; title: string };
    document: BuilderDocument;
};

export default function ProposalEditor({
    site,
    proposal,
    page,
    document,
}: Props) {
    const params = { site: site.id, proposal: proposal.id };

    return (
        <DraftCanvas
            key={`${proposal.id}-${page.index}`}
            title={page.title}
            initialData={document}
            initialVersion={proposal.version}
            saveUrl={draft.url({ ...params, index: page.index })}
            backUrl={show.url(params)}
            backLabel="Back to proposal"
        />
    );
}
