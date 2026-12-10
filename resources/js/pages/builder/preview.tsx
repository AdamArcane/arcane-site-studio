import { Head } from '@inertiajs/react';
import { Render } from '@puckeditor/core';
import { config } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';

export default function Preview({
    page,
    document,
}: {
    page: { title: string };
    document: BuilderDocument;
}) {
    return (
        <main className="min-h-screen bg-white text-[#292325]">
            <Head title={page.title} />
            {document.content.length ? (
                <Render config={config} data={document} />
            ) : (
                <p className="p-8">This page has no sections yet.</p>
            )}
        </main>
    );
}
