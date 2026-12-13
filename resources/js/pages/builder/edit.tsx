import type { BuilderDocument } from '@/builder/components';
import type { SiteDesign } from '@/builder/theme';
import { DraftCanvas } from '@/builder/draft-canvas';
import type { PageSummary, SavedPage, SiteSummary } from '@/builder/types';
import { index as aiEdits } from '@/routes/page-edits';
import { draft, edit, preview, revisions } from '@/routes/pages';
import { show } from '@/routes/sites';

type Props = {
    site: SiteSummary;
    page: SavedPage;
    document: BuilderDocument;
    design: SiteDesign;
    pages: PageSummary[];
};

export default function Editor({ site, page, document, design, pages }: Props) {
    const params = { site: site.id, page: page.id };

    return (
        <DraftCanvas
            key={page.id}
            title={page.title}
            workspaceName={site.name}
            pages={pages.map((item) => ({
                title: item.title,
                slug: item.slug,
                href: edit.url({ site: site.id, page: item.id }),
                current: item.id === page.id,
            }))}
            initialData={document}
            design={design}
            initialVersion={page.draft_version}
            saveUrl={draft.url(params)}
            backUrl={show.url(site.id)}
            backLabel="Back to website pages"
            previewUrl={preview.url(params)}
            aiEditsUrl={aiEdits.url(params)}
            revisionsUrl={revisions.url(params)}
        />
    );
}
