import { Render } from '@puckeditor/core';
import { useEffect, useMemo, useState } from 'react';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { SiteFooter, SiteHeader } from '@/builder/site-chrome';
import { queryValues, resolveQueryDocument } from '@/builder/query-values';
import type { QueryValues } from '@/builder/query-values';
import { themeStyle } from '@/builder/theme';
import type { RenderDesign } from '@/builder/theme';

export type PublishedPageData = {
    document: BuilderDocument;
    design: RenderDesign;
    badge: string | null;
    source: string | null;
};

/** Rendered by the server bundle and again in the browser, which must match. */
export function PublishedPage({ page }: { page: PublishedPageData }) {
    const { chrome, ...blocks } = page.design;
    // The server render and first browser render show each fallback, so they match.
    const [values, setValues] = useState<QueryValues>({});
    useEffect(() => setValues(queryValues(window.location.search)), []);
    const document = useMemo(
        () => resolveQueryDocument(page.document, values),
        [page.document, values],
    );

    return (
        <div
            className="site-standalone-preview"
            style={themeStyle(page.design.theme)}
        >
            {chrome && (
                <SiteHeader
                    chrome={chrome}
                    design={page.design}
                    editing={false}
                />
            )}
            <main>
                <Render
                    config={builderConfig(blocks, document)}
                    data={document}
                />
            </main>
            {chrome && (
                <SiteFooter
                    chrome={chrome}
                    design={page.design}
                    editing={false}
                />
            )}
            {page.badge && (
                <p className="site-badge">
                    <a href={page.badge}>Made with Arcane Sites</a>
                </p>
            )}
            {page.source && (
                <p className="site-badge">
                    <a href={page.source}>Website builder source</a>
                </p>
            )}
        </div>
    );
}
