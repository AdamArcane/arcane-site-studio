import type { BuilderDocument } from '@/builder/components';
import type { PagePublication } from '@/builder/publish-page-dialog';
import type { SiteDesign } from '@/builder/theme';
import { DraftCanvas } from '@/builder/draft-canvas';
import type { Rewriting } from '@/builder/field-rewrite';
import type { SavedPage, SiteSummary } from '@/builder/types';
import {
    checks,
    draft,
    edit,
    preview,
    publish,
    revisions,
} from '@/routes/pages';
import { show } from '@/routes/sites';
import type { Menus } from '@/builder/menu-fields';

type Props = {
    site: SiteSummary;
    menus: Menus;
    page: SavedPage & {
        seo_title: string | null;
        seo_description: string | null;
        show_in_header: boolean;
        show_in_footer: boolean;
    };
    document: BuilderDocument;
    design: SiteDesign;
    pages: SavedPage[];
    rewriting: Rewriting | null;
    publication: Omit<PagePublication, 'pageId' | 'pages' | 'publishUrl'>;
};

export default function Editor({
    site,
    menus,
    page,
    document,
    design,
    pages,
    publication,
    rewriting,
}: Props) {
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
            rewriting={rewriting}
            initialVersion={page.draft_version}
            saveUrl={draft.url(params)}
            checksUrl={checks.url(params)}
            publication={{
                ...publication,
                pageId: page.id,
                pages,
                publishUrl: publish.url(params),
            }}
            pageSettings={{ siteId: site.id, siteName: site.name, page, menus }}
            backUrl={show.url(site.id)}
            backLabel="Back to website pages"
            previewUrl={preview.url(params)}
            assistantPage={params}
            revisionsUrl={revisions.url(params)}
        />
    );
}
