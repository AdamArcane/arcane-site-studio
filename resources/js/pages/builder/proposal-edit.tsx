import type { BuilderDocument } from '@/builder/components';
import type { SiteDesign } from '@/builder/theme';
import { DraftCanvas } from '@/builder/draft-canvas';
import type { SiteSummary } from '@/builder/types';
import { draft, edit, show } from '@/routes/proposals';

type Props = {
    site: SiteSummary;
    proposal: { id: number; version: number };
    page: { index: number; title: string };
    document: BuilderDocument;
    design: SiteDesign;
    pages: { title: string; slug: string }[];
};

export default function ProposalEditor({
    site,
    proposal,
    page,
    document,
    design,
    pages,
}: Props) {
    const params = { site: site.id, proposal: proposal.id };

    return (
        <DraftCanvas
            key={`${proposal.id}-${page.index}`}
            title={page.title}
            workspaceName={site.name}
            pages={pages.map((item, index) => ({
                ...item,
                href: edit.url({ ...params, index }),
                current: index === page.index,
            }))}
            initialData={document}
            design={design}
            initialVersion={proposal.version}
            saveUrl={draft.url({ ...params, index: page.index })}
            backUrl={show.url(params)}
            backLabel="Back to proposal"
        />
    );
}
