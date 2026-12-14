import { Head } from '@inertiajs/react';
import { Puck } from '@puckeditor/core';
import { useMemo, useRef, useState } from 'react';
import type { BuilderDocument } from '@/builder/components';
import { editorConfig } from '@/builder/inspector-fields';
import { SiteMediaProvider } from '@/builder/site-media';
import { prepareTextBodies, saveTextBodies } from '@/builder/text-body';
import type { SiteDesign } from '@/builder/theme';
import type { AiEditPage } from './ai-edits-panel';
import { editorOverrides, EditorWorkspace } from './editor-workspace';
import type { EditorPage } from './editor-workspace';
import '@puckeditor/core/puck.css';

type Props = {
    title: string;
    editorLabel?: string;
    workspaceName: string;
    pages: EditorPage[];
    initialData: BuilderDocument;
    design: SiteDesign;
    initialVersion: number;
    saveUrl: string;
    backUrl: string;
    backLabel: string;
    previewUrl?: string;
    aiEditPage?: AiEditPage;
    revisionsUrl?: string;
    saveLabel?: string;
};

export function DraftCanvas({
    title,
    editorLabel = 'Page editor',
    workspaceName,
    pages,
    initialData,
    design,
    initialVersion,
    saveUrl,
    backUrl,
    backLabel,
    previewUrl,
    aiEditPage,
    revisionsUrl,
    saveLabel,
}: Props) {
    const config = useMemo(() => editorConfig(design), [design]);
    const editorData = useMemo(
        () => prepareTextBodies(initialData),
        [initialData],
    );
    const currentData = useRef(editorData);
    const savedContent = useRef(JSON.stringify(editorData.content));
    const saving = useRef(false);
    const [isSaving, setIsSaving] = useState(false);
    const [status, setStatus] = useState('Ready to edit');
    const [savedVersion, setSavedVersion] = useState(initialVersion);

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
                    document: saveTextBodies(document),
                    version: savedVersion,
                }),
            });

            const result = await response.json();
            if (!response.ok) {
                setStatus(result.message ?? 'Draft could not be saved.');
                return;
            }

            setSavedVersion(result.version);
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
            <Head title={`${title} · ${editorLabel}`} />
            <Puck
                config={config}
                data={editorData}
                dnd={{ enableDragHandle: true }}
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
                    editorLabel={editorLabel}
                    workspaceName={workspaceName}
                    pages={pages}
                    backUrl={backUrl}
                    backLabel={backLabel}
                    previewUrl={previewUrl}
                    aiEditPage={aiEditPage}
                    savedVersion={savedVersion}
                    revisionsUrl={revisionsUrl}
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
