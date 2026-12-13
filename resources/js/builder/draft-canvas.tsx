import { Head } from '@inertiajs/react';
import { Puck } from '@puckeditor/core';
import { useMemo, useRef, useState } from 'react';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { SiteMediaProvider } from '@/builder/site-media';
import type { SiteDesign } from '@/builder/theme';
import { index as publishing } from '@/routes/publications';
import { index as media } from '@/routes/site-media';
import { edit as theme } from '@/routes/site-theme';
import { editorOverrides, EditorWorkspace } from './editor-workspace';
import type { EditorPage } from './editor-workspace';
import '@puckeditor/core/puck.css';

type Props = {
    title: string;
    workspaceName: string;
    pages: EditorPage[];
    initialData: BuilderDocument;
    design: SiteDesign;
    initialVersion: number;
    saveUrl: string;
    backUrl: string;
    backLabel: string;
    previewUrl?: string;
    aiEditsUrl?: string;
    revisionsUrl?: string;
    saveLabel?: string;
};

export function DraftCanvas({
    title,
    workspaceName,
    pages,
    initialData,
    design,
    initialVersion,
    saveUrl,
    backUrl,
    backLabel,
    previewUrl,
    aiEditsUrl,
    revisionsUrl,
    saveLabel,
}: Props) {
    const config = useMemo(() => builderConfig(design), [design]);
    const version = useRef(initialVersion);
    const currentData = useRef(initialData);
    const savedContent = useRef(JSON.stringify(initialData.content));
    const saving = useRef(false);
    const [isSaving, setIsSaving] = useState(false);
    const [status, setStatus] = useState('Ready to edit');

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
            setStatus(
                savedContent.current ===
                    JSON.stringify(currentData.current.content)
                    ? 'Draft saved.'
                    : 'Unsaved changes',
            );
        } catch {
            setStatus(
                'Could not confirm the save. Check your connection and try again.',
            );
        } finally {
            saving.current = false;
            setIsSaving(false);
        }
    }

    function confirmNavigation() {
        return (
            savedContent.current ===
                JSON.stringify(currentData.current.content) ||
            window.confirm('Leave this editor and discard unsaved changes?')
        );
    }

    return (
        <SiteMediaProvider key={design.siteId} design={design}>
            <Head title={`Edit ${title}`} />
            <Puck
                config={config}
                data={initialData}
                overrides={editorOverrides}
                onChange={(data) => {
                    currentData.current = data;
                    if (!saving.current) {
                        const dirty =
                            savedContent.current !==
                            JSON.stringify(data.content);
                        setStatus((previous) => {
                            if (dirty) {
                                return 'Unsaved changes';
                            }

                            return previous === 'Unsaved changes'
                                ? 'Ready to edit'
                                : previous;
                        });
                    }
                }}
            >
                <EditorWorkspace
                    title={title}
                    workspaceName={workspaceName}
                    pages={pages}
                    backUrl={backUrl}
                    backLabel={backLabel}
                    previewUrl={previewUrl}
                    aiEditsUrl={aiEditsUrl}
                    revisionsUrl={revisionsUrl}
                    mediaUrl={media.url(design.siteId)}
                    themeUrl={theme.url(design.siteId)}
                    theme={design.theme}
                    publishingUrl={publishing.url(design.siteId)}
                    saveLabel={saveLabel}
                    onNavigate={confirmNavigation}
                    onSave={save}
                    isSaving={isSaving}
                    status={status}
                />
            </Puck>
        </SiteMediaProvider>
    );
}
