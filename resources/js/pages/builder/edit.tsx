import { Head, Link } from '@inertiajs/react';
import { Puck } from '@puckeditor/core';
import { useRef, useState } from 'react';
import { config } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import type { PageSummary, SiteSummary } from '@/builder/types';
import { Button } from '@/components/ui/button';
import { draft, preview } from '@/routes/pages';
import { show } from '@/routes/sites';
import '@puckeditor/core/puck.css';

type Props = {
    site: SiteSummary;
    page: PageSummary & { draft_version: number };
    document: BuilderDocument;
};

export default function Editor({ site, page, document }: Props) {
    return (
        <DraftEditor
            key={page.id}
            site={site}
            page={page}
            document={document}
        />
    );
}

const editorOverrides = { headerActions: () => <></> };

function DraftEditor({ site, page, document: initialData }: Props) {
    const params = { site: site.id, page: page.id };
    const version = useRef(page.draft_version);
    const currentData = useRef(initialData);
    const saving = useRef(false);
    const [isSaving, setIsSaving] = useState(false);
    const [status, setStatus] = useState('');

    async function save() {
        if (saving.current) {
            return;
        }

        saving.current = true;
        setIsSaving(true);
        setStatus('Saving draft…');

        try {
            const cookie = window.document.cookie
                .split('; ')
                .find((entry) => entry.startsWith('XSRF-TOKEN='));
            const token = decodeURIComponent(
                cookie?.slice('XSRF-TOKEN='.length) ?? '',
            );
            const response = await fetch(draft.url(params), {
                method: 'PUT',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    document: currentData.current,
                    version: version.current,
                }),
            });

            const result = await response.json();
            if (!response.ok) {
                setStatus(result.message ?? 'Draft could not be saved.');
                return;
            }

            version.current = result.version;
            setStatus('Draft saved.');
        } catch {
            setStatus(
                'Could not confirm the save. Check your connection and try again.',
            );
        } finally {
            saving.current = false;
            setIsSaving(false);
        }
    }

    return (
        <>
            <Head title={`Edit ${page.title}`} />
            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 border-b px-4 py-3 text-sm">
                <Link href={show(site.id)} className="font-medium underline">
                    {site.name}
                </Link>
                <a
                    href={preview.url(params)}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="underline"
                >
                    Preview saved draft
                </a>
                <Button
                    type="button"
                    size="sm"
                    disabled={isSaving}
                    onClick={save}
                >
                    Save draft
                </Button>
                <p role="status" className="text-muted-foreground">
                    {status}
                </p>
            </div>
            <Puck
                config={config}
                data={initialData}
                headerTitle={page.title}
                overrides={editorOverrides}
                onChange={(data) => {
                    currentData.current = data;
                }}
                height="calc(100dvh - 3.5rem)"
            />
        </>
    );
}
