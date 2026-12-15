import { Head } from '@inertiajs/react';
import { Render } from '@puckeditor/core';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { themeStyle } from '@/builder/theme';
import type { SiteDesign } from '@/builder/theme';
import type { SiteSummary } from '@/builder/types';
import { AppHeaderBackLink } from '@/components/app-header-back-link';
import { show } from '@/routes/sites';

export default function Preview({
    site,
    page,
    document,
    design,
}: {
    site: SiteSummary;
    page: { title: string };
    document: BuilderDocument;
    design: SiteDesign;
}) {
    return (
        <>
            <Head title={page.title} />
            <header className="flex h-12 items-center border-b bg-background px-4 text-foreground">
                <AppHeaderBackLink href={show(site.id)} label={site.name} />
            </header>
            <main
                className="site-standalone-preview"
                style={{
                    ...themeStyle(design.theme),
                    minHeight: 'calc(100dvh - 3rem)',
                }}
            >
                {document.content.length || design.chrome ? (
                    <Render
                        config={builderConfig(design, document)}
                        data={document}
                    />
                ) : (
                    <p className="p-8">This page has no sections yet.</p>
                )}
            </main>
        </>
    );
}
