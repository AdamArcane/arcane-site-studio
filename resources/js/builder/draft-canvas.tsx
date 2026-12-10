import { Head, Link } from '@inertiajs/react';
import { Puck } from '@puckeditor/core';
import { useRef, useState } from 'react';
import { config } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { Button } from '@/components/ui/button';
import '@puckeditor/core/puck.css';

const editorOverrides = { headerActions: () => <></> };

type Props = {
    title: string;
    initialData: BuilderDocument;
    initialVersion: number;
    saveUrl: string;
    backUrl: string;
    backLabel: string;
    previewUrl?: string;
};

export function DraftCanvas({
    title,
    initialData,
    initialVersion,
    saveUrl,
    backUrl,
    backLabel,
    previewUrl,
}: Props) {
    const version = useRef(initialVersion);
    const currentData = useRef(initialData);
    const savedContent = useRef(JSON.stringify(initialData.content));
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

        const document = currentData.current;
        try {
            const cookie = window.document.cookie
                .split('; ')
                .find((entry) => entry.startsWith('XSRF-TOKEN='));
            const token = decodeURIComponent(
                cookie?.slice('XSRF-TOKEN='.length) ?? '',
            );
            const response = await fetch(saveUrl, {
                method: 'PUT',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    document,
                    version: version.current,
                }),
            });

            const result = await response.json();
            if (!response.ok) {
                setStatus(result.message ?? 'Draft could not be saved.');
                return;
            }

            version.current = result.version;
            savedContent.current = JSON.stringify(document.content);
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
            <Head title={`Edit ${title}`} />
            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 border-b px-4 py-3 text-sm">
                <Link
                    href={backUrl}
                    className="font-medium underline"
                    onBefore={() =>
                        savedContent.current ===
                            JSON.stringify(currentData.current.content) ||
                        window.confirm(
                            'Leave this editor and discard unsaved changes?',
                        )
                    }
                >
                    {backLabel}
                </Link>
                {previewUrl && (
                    <a
                        href={previewUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="underline"
                    >
                        Preview saved draft
                    </a>
                )}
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
                headerTitle={title}
                overrides={editorOverrides}
                onChange={(data) => {
                    currentData.current = data;
                }}
                height="calc(100dvh - 3.5rem)"
            />
        </>
    );
}
