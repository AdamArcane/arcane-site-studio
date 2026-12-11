import type { BuilderDocument } from '@/builder/components';
import { DraftCanvas } from '@/builder/draft-canvas';
import type { PageSummary, SiteSummary } from '@/builder/types';
import { draft, edit, preview } from '@/routes/pages';
import { show } from '@/routes/sites';

type Props = {
    site: SiteSummary;
    page: PageSummary & { draft_version: number };
    document: BuilderDocument;
    pages: PageSummary[];
};

export default function Editor({ site, page, document, pages }: Props) {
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
            initialVersion={page.draft_version}
            saveUrl={draft.url(params)}
            backUrl={show.url(site.id)}
            backLabel="Website pages"
            previewUrl={preview.url(params)}
        />
    );
}
