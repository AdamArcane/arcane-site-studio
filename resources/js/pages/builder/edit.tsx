import type { BuilderDocument } from '@/builder/components';
import { DraftCanvas } from '@/builder/draft-canvas';
import type { PageSummary, SiteSummary } from '@/builder/types';
import { draft, preview } from '@/routes/pages';
import { show } from '@/routes/sites';

type Props = {
    site: SiteSummary;
    page: PageSummary & { draft_version: number };
    document: BuilderDocument;
};

export default function Editor({ site, page, document }: Props) {
    const params = { site: site.id, page: page.id };

    return (
        <DraftCanvas
            key={page.id}
            title={page.title}
            initialData={document}
            initialVersion={page.draft_version}
            saveUrl={draft.url(params)}
            backUrl={show.url(site.id)}
            backLabel={site.name}
            previewUrl={preview.url(params)}
        />
    );
}
