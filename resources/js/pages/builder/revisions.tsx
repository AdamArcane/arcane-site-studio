import { Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import { revisionSources } from '@/builder/revision-source';
import type { RevisionEntry } from '@/builder/revision-source';
import type { Paginated, SavedPage, SiteSummary } from '@/builder/types';
import { Button } from '@/components/ui/button';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { revision } from '@/routes/page-edits';
import { edit, preview } from '@/routes/pages';

import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

type Props = {
    site: SiteSummary;
    page: SavedPage;
    revisions: Paginated<RevisionEntry>;
};

export default function Revisions({ site, page, revisions }: Props) {
    const params = { site: site.id, page: page.id };

    return (
        <WorkspacePage compact>
            <Head title={`Revision history · ${page.title}`} />
            <WorkspaceHeader
                title="Revision history"
                back={{ href: edit(params), label: 'Back to editor' }}
            >
                <p className="text-sm">{page.title}</p>
            </WorkspaceHeader>
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                <p className="font-semibold">
                    Current draft · Version {page.draft_version}
                </p>
                <Button asChild variant="outline">
                    <a
                        href={preview.url(params)}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        Preview current draft
                    </a>
                </Button>
            </div>
            {revisions.data.length ? (
                <ul className="divide-y rounded-xl border bg-card">
                    {revisions.data.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-center justify-between gap-3 p-4"
                        >
                            <div>
                                <p className="font-semibold">
                                    Version {item.version}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {item.source
                                        ? revisionSources[item.source]
                                        : 'Earlier revision'}
                                    {' · '}
                                    <time dateTime={item.created_at}>
                                        {new Date(
                                            item.created_at,
                                        ).toLocaleString()}
                                    </time>
                                </p>
                            </div>
                            <Button asChild variant="outline">
                                <Link
                                    href={revision({
                                        ...params,
                                        revision: item.id,
                                    })}
                                    aria-label={`Review version ${item.version}`}
                                >
                                    Review
                                </Link>
                            </Button>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Earlier versions will appear after you save changes to the
                    draft.
                </p>
            )}
            <Pagination {...revisions} />
        </WorkspacePage>
    );
}

Revisions.layout = siteToolLayout;
