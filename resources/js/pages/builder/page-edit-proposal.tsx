import type { BuilderDocument } from '@/builder/components';
import type { SiteDesign } from '@/builder/theme';
import { DraftCanvas } from '@/builder/draft-canvas';
import type { SavedPage, SiteSummary } from '@/builder/types';
import { draft, show } from '@/routes/page-edits';

type Props = {
    site: SiteSummary;
    page: SavedPage;
    proposal: { id: number; version: number };
    document: BuilderDocument;
    design: SiteDesign;
};

export default function PageEditProposal({
    site,
    page,
    proposal,
    document,
    design,
}: Props) {
    const params = { site: site.id, page: page.id, editProposal: proposal.id };
    const backUrl = show.url(params);

    return (
        <DraftCanvas
            key={proposal.id}
            title={page.title}
            editorLabel="Proposed edit"
            workspaceName={site.name}
            pages={[
                {
                    title: page.title,
                    slug: page.slug,
                    href: backUrl,
                    current: true,
                },
            ]}
            initialData={document}
            design={design}
            initialVersion={proposal.version}
            saveUrl={draft.url(params)}
            saveLabel="Save proposal"
            backUrl={backUrl}
            backLabel="Back to proposed edit"
        />
    );
}
