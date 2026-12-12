import { Form, Head, Link } from '@inertiajs/react';
import { Render } from '@puckeditor/core';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import type { SiteDesign } from '@/builder/theme';
import type { SavedPage, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { index, restore } from '@/routes/page-edits';

type Props = {
    site: SiteSummary;
    page: SavedPage;
    revision: { id: number; version: number };
    document: BuilderDocument;
    design: SiteDesign;
};

export default function Revision({
    site,
    page,
    revision,
    document,
    design,
}: Props) {
    const params = { site: site.id, page: page.id };

    return (
        <main className="mx-auto w-full max-w-4xl space-y-6 p-5 sm:p-10">
            <Head title={`Version ${revision.version} · ${page.title}`} />
            <header className="space-y-3">
                <Link
                    href={index(params)}
                    className="text-sm text-muted-foreground underline"
                >
                    AI edits and revision history
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Version {revision.version}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {page.title} · Saved version {page.draft_version}
                </p>
            </header>
            <div className="overflow-hidden rounded-xl border bg-white text-[#292325]">
                {document.content.length ? (
                    <Render config={builderConfig(design)} data={document} />
                ) : (
                    <p className="p-8">This version has no sections.</p>
                )}
            </div>
            <Form
                {...restore.form({ ...params, revision: revision.id })}
                className="space-y-3"
            >
                {({ errors, processing }) => (
                    <>
                        <input
                            type="hidden"
                            name="version"
                            value={page.draft_version}
                        />
                        <p className="text-sm text-muted-foreground">
                            Restoring replaces the saved page sections and keeps
                            the current draft in revision history.
                        </p>
                        <InputError message={errors.version} />
                        <Button disabled={processing} type="submit">
                            Restore this version
                        </Button>
                    </>
                )}
            </Form>
        </main>
    );
}
