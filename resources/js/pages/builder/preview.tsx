import { Head } from '@inertiajs/react';
import { Render } from '@puckeditor/core';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { themeStyle } from '@/builder/theme';
import type { SiteDesign } from '@/builder/theme';

export default function Preview({
    page,
    document,
    design,
}: {
    page: { title: string };
    document: BuilderDocument;
    design: SiteDesign;
}) {
    return (
        <main
            className="site-standalone-preview"
            style={themeStyle(design.theme)}
        >
            <Head title={page.title} />
            {document.content.length || design.chrome ? (
                <Render config={builderConfig(design)} data={document} />
            ) : (
                <p className="p-8">This page has no sections yet.</p>
            )}
        </main>
    );
}
