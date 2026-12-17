import { Head, router } from '@inertiajs/react';
import { Puck } from '@puckeditor/core';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { BuilderDocument } from '@/builder/components';
import { RewriteContext } from '@/builder/field-rewrite';
import type { Rewriting } from '@/builder/field-rewrite';
import { editorConfig } from '@/builder/inspector-fields';
import type { PageSettingsValues } from '@/builder/page-settings';
import { fetchPageIssues } from '@/builder/readiness';
import type { Issue } from '@/builder/readiness';
import { SiteMediaProvider } from '@/builder/site-media';
import { prepareTextBodies, saveTextBodies } from '@/builder/text-body';
import type { SiteDesign } from '@/builder/theme';
import type { AssistantPage } from './assistant-panel';
import { editorOverrides, EditorWorkspace } from './editor-workspace';
import type { EditorPage } from './editor-workspace';
import { PublishPageDialog } from './publish-page-dialog';
import type { PagePublication, PublishSetup } from './publish-page-dialog';
import { ResponseError, sendJson } from './send-json';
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
    assistantPage?: AssistantPage;
    rewriting?: Rewriting | null;
    revisionsUrl?: string;
    saveLabel?: string;
    publication?: PagePublication;
    pageSettings?: PageSettingsValues;
    checksUrl?: string;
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
    assistantPage,
    rewriting,
    revisionsUrl,
    saveLabel,
    publication,
    pageSettings,
    checksUrl,
}: Props) {
    const [allowance, setAllowance] = useState(rewriting?.allowance ?? null);
    const config = useMemo(() => editorConfig(design), [design]);
    const editorData = useMemo(
        () => prepareTextBodies(initialData),
        [initialData],
    );
    const currentData = useRef(editorData);
    const savedContent = useRef(JSON.stringify(editorData.content));
    const pendingSave = useRef<Promise<boolean> | null>(null);
    const retryDraft = useRef<{
        document: BuilderDocument;
        version: number;
        restorePoint: boolean;
    }>(null);
    // The next save keeps the draft it replaces as its own revision.
    const restorePoint = useRef(false);
    const saveTimer = useRef<number | undefined>(undefined);
    const version = useRef(initialVersion);
    const publishButton = useRef<HTMLButtonElement>(null);
    const livePageLink = useRef<HTMLAnchorElement>(null);
    const [dirty, setDirty] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [isPublishing, setIsPublishing] = useState(false);
    const [status, setStatus] = useState('Ready to edit');
    const [saveError, setSaveError] = useState(false);
    const [savedVersion, setSavedVersion] = useState(initialVersion);
    const [live, setLive] = useState(publication);
    const [setupOpen, setSetupOpen] = useState(false);
    const [publishError, setPublishError] = useState<string>();
    const publishing = useRef(false);
    const [issues, setIssues] = useState<Issue[]>([]);
    const [focusBlock, setFocusBlock] = useState<{ id: string }>();

    useEffect(() => {
        if (!publication) {
            return;
        }

        function protectDraft(event: BeforeUnloadEvent) {
            if (
                savedContent.current !==
                JSON.stringify(currentData.current.content)
            ) {
                event.preventDefault();
                event.returnValue = '';
            }
        }

        window.addEventListener('beforeunload', protectDraft);
        return () => {
            window.removeEventListener('beforeunload', protectDraft);
            window.clearTimeout(saveTimer.current);
        };
    }, [publication]);

    function hasUnsavedChanges() {
        return (
            savedContent.current !== JSON.stringify(currentData.current.content)
        );
    }

    function saveOne() {
        if (pendingSave.current) {
            return pendingSave.current;
        }

        const attempt = retryDraft.current ?? {
            document: currentData.current,
            version: version.current,
            restorePoint: restorePoint.current,
        };
        restorePoint.current = false;
        setIsSaving(true);
        setSaveError(false);
        setStatus('Saving draft…');

        pendingSave.current = sendJson<{ version: number }>(saveUrl, 'PUT', {
            document: saveTextBodies(attempt.document),
            version: attempt.version,
            ...(publication && { autosave: true }),
            ...(attempt.restorePoint && { restore_point: true }),
        })
            .then((result) => {
                retryDraft.current = null;
                version.current = result.version;
                setSavedVersion(result.version);
                savedContent.current = JSON.stringify(attempt.document.content);
                setDirty(hasUnsavedChanges());
                setStatus(
                    hasUnsavedChanges() ? 'Unsaved changes' : 'Draft saved',
                );
                return true;
            })
            .catch((error: unknown) => {
                retryDraft.current =
                    error instanceof ResponseError ? null : attempt;
                setSaveError(true);
                setStatus(
                    error instanceof ResponseError
                        ? error.message
                        : 'Could not confirm the save. Check your connection and retry.',
                );
                return false;
            })
            .finally(() => {
                pendingSave.current = null;
                setIsSaving(false);
            });

        return pendingSave.current;
    }

    async function saveDraft() {
        window.clearTimeout(saveTimer.current);

        if (!publication) {
            return saveOne();
        }

        // Await an in-flight autosave before checking the current draft again.
        while (
            pendingSave.current ||
            retryDraft.current ||
            hasUnsavedChanges()
        ) {
            if (!(await saveOne())) {
                return false;
            }
        }

        return true;
    }

    const assistantDraft = {
        save: async () => ((await saveDraft()) ? version.current : null),
        commit: async (document: BuilderDocument, keepPrevious: boolean) => {
            restorePoint.current = keepPrevious;
            currentData.current = document;
            setDirty(hasUnsavedChanges());

            return saveDraft();
        },
    };

    async function publishPage(setup?: PublishSetup, confirmed = false) {
        if (!live || publishing.current) {
            return;
        }

        if (!live.domain) {
            setPublishError('A hosting domain must be configured to publish.');
            return;
        }

        publishing.current = true;
        setFocusBlock(undefined);
        setIsPublishing(true);
        setPublishError(undefined);

        try {
            if (!(await saveDraft())) {
                setPublishError(
                    'The latest edits could not be saved. Retry the draft save before publishing.',
                );
                return;
            }

            if (!confirmed) {
                const found = checksUrl ? await fetchPageIssues(checksUrl) : [];
                setIssues(found);
                if (found.length || live.requiresSetup || live.makeHomepage) {
                    setSetupOpen(true);
                    return;
                }
            }

            const result = await sendJson<{
                version: number;
                draft_version: number;
                url: string;
            }>(live.publishUrl, 'POST', {
                version: live.version,
                draft_version: version.current,
                make_homepage: live.makeHomepage ?? false,
                ...setup,
            });
            setLive({
                ...live,
                version: result.version,
                publishedVersion: result.draft_version,
                url: result.url,
                requiresSetup: false,
                makeHomepage: false,
            });
            router.flushByCacheTags(`site:${design.siteId}`);
            setSetupOpen(false);
        } catch (error: unknown) {
            setPublishError(
                error instanceof ResponseError
                    ? error.message
                    : 'Could not confirm publication. Check your connection and reload to see the current status.',
            );
        } finally {
            publishing.current = false;
            setIsPublishing(false);
        }
    }

    function changeDraft(data: BuilderDocument) {
        if (
            JSON.stringify(currentData.current.content) ===
            JSON.stringify(data.content)
        ) {
            return;
        }
        currentData.current = data;
        const unsaved = hasUnsavedChanges();
        setDirty(unsaved);
        if (!pendingSave.current) {
            if (!unsaved && !retryDraft.current) {
                setSaveError(false);
            }
            setStatus(unsaved ? 'Unsaved changes' : 'Ready to edit');
        }
        if (publication) {
            window.clearTimeout(saveTimer.current);
            saveTimer.current = window.setTimeout(() => void saveDraft(), 1000);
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
            <RewriteContext.Provider
                value={
                    rewriting && assistantPage
                        ? {
                              page: assistantPage,
                              allowance,
                              setAllowance,
                              onNavigate: confirmNavigation,
                          }
                        : null
                }
            >
                <Puck
                    config={config}
                    data={editorData}
                    dnd={{ enableDragHandle: true }}
                    overrides={editorOverrides}
                    onChange={changeDraft}
                >
                    <EditorWorkspace
                        focusBlock={focusBlock}
                        title={title}
                        editorLabel={editorLabel}
                        workspaceName={workspaceName}
                        pages={pages}
                        backUrl={backUrl}
                        backLabel={backLabel}
                        previewUrl={previewUrl}
                        assistant={
                            assistantPage && {
                                page: assistantPage,
                                draft: assistantDraft,
                            }
                        }
                        pageSettings={
                            pageSettings && {
                                ...pageSettings,
                                onSaved: (saved) =>
                                    setLive(
                                        (current) =>
                                            current && { ...current, ...saved },
                                    ),
                            }
                        }
                        revisionsUrl={revisionsUrl}
                        saveLabel={
                            live
                                ? isPublishing
                                    ? 'Publishing…'
                                    : 'Publish page'
                                : saveLabel
                        }
                        publishButton={live ? publishButton : undefined}
                        liveUrl={live?.url}
                        livePageLink={livePageLink}
                        actionDisabled={
                            live
                                ? isPublishing ||
                                  (live.publishedVersion === savedVersion &&
                                      !dirty &&
                                      !isSaving)
                                : isSaving
                        }
                        onRetrySave={
                            publication && saveError
                                ? () => void saveDraft()
                                : undefined
                        }
                        publishError={setupOpen ? undefined : publishError}
                        onNavigate={confirmNavigation}
                        onSave={
                            live
                                ? () => void publishPage()
                                : () => void saveDraft()
                        }
                        status={
                            live?.url && !dirty && !isSaving && !saveError
                                ? live.publishedVersion === savedVersion
                                    ? 'Published'
                                    : 'Draft changes'
                                : status
                        }
                    />
                </Puck>
            </RewriteContext.Provider>
            {live && (
                <PublishPageDialog
                    publication={live}
                    pageTitle={title}
                    makeHomepage={live.makeHomepage}
                    open={setupOpen}
                    onOpenChange={(open) => {
                        if (!publishing.current) setSetupOpen(open);
                    }}
                    busy={isPublishing}
                    issues={issues}
                    onFix={(blockId) => {
                        setSetupOpen(false);
                        setFocusBlock({ id: blockId });
                    }}
                    error={publishError && saveError ? status : publishError}
                    onCloseAutoFocus={() => {
                        if (!focusBlock) {
                            (
                                livePageLink.current ?? publishButton.current
                            )?.focus();
                        }
                    }}
                    onSubmit={(setup) => void publishPage(setup, true)}
                />
            )}
        </SiteMediaProvider>
    );
}
