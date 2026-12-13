import { Link } from '@inertiajs/react';
import { ActionBar, Puck, usePuck } from '@puckeditor/core';
import type { Overrides } from '@puckeditor/core';
import {
    ArrowLeft,
    ArrowUpRight,
    Check,
    Eye,
    FileText,
    History,
    Layers3,
    PanelLeft,
    Pencil,
    Plus,
    Redo2,
    Search,
    SlidersHorizontal,
    Sparkles,
    Undo2,
    X,
} from 'lucide-react';
import { useContext, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { BlockInspector } from './block-inspector';
import type { InspectorTab } from './block-inspector';
import { OpenBlockInspector } from './block-placeholder';
import { PreviewScreen, screenOptions } from './block-presentation';
import type { SiteTheme } from './theme';
import './editor-workspace.css';

export type EditorPage = {
    title: string;
    slug: string;
    href: string;
    current: boolean;
};

type Props = {
    title: string;
    editorLabel: string;
    workspaceName: string;
    pages: EditorPage[];
    backUrl: string;
    backLabel: string;
    previewUrl?: string;
    theme: SiteTheme;
    aiEditsUrl?: string;
    revisionsUrl?: string;
    saveLabel?: string;
    onNavigate: () => boolean;
    onSave: () => void;
    isSaving: boolean;
    status: string;
};

const rail = [
    { name: 'Pages', icon: FileText },
    { name: 'Layers', icon: Layers3 },
    { name: 'Add', icon: Plus },
] as const;

const devices = [
    { name: 'Desktop', ...screenOptions[0] },
    { name: 'Tablet', ...screenOptions[1] },
    { name: 'Phone', ...screenOptions[2] },
] as const;

export const editorOverrides = {
    iframe: function CanvasFrame({ children, document }) {
        useEffect(() => {
            if (!document) {
                return;
            }

            function requireDragHandle(event: PointerEvent) {
                const target = event.target;
                if (
                    target &&
                    'closest' in target &&
                    typeof target.closest === 'function' &&
                    target.closest('[data-puck-component]') &&
                    !target.closest(
                        '[data-puck-drag-handle], [data-puck-overlay-portal]',
                    )
                ) {
                    // Puck attaches a drag sensor to the block as well as its grip.
                    event.stopPropagation();
                }
            }

            document.addEventListener('pointerdown', requireDragHandle, true);
            return () => {
                document.removeEventListener(
                    'pointerdown',
                    requireDragHandle,
                    true,
                );
            };
        }, [document]);

        return <>{children}</>;
    },
    actionBar: function BlockActions({
        label,
        parentAction,
        children,
        dragHandle,
    }) {
        const openInspector = useContext(OpenBlockInspector);
        const editLabel = `Edit ${label ?? 'block'}`;

        return (
            <ActionBar>
                <ActionBar.Group>
                    {parentAction}
                    {label && (
                        <div className="editor-action-block-label">
                            <ActionBar.Label label={label} />
                        </div>
                    )}
                </ActionBar.Group>
                <ActionBar.Group>
                    {openInspector && (
                        <div onPointerDown={(event) => event.preventDefault()}>
                            <ActionBar.Action
                                label={editLabel}
                                aria-label={editLabel}
                                onClick={() => openInspector()}
                            >
                                <Pencil size={16} aria-hidden="true" />
                            </ActionBar.Action>
                        </div>
                    )}
                    {children}
                </ActionBar.Group>
                {dragHandle && <ActionBar.Group>{dragHandle}</ActionBar.Group>}
            </ActionBar>
        );
    },
} satisfies Partial<Overrides>;

export function EditorWorkspace({
    title,
    editorLabel,
    workspaceName,
    pages,
    backUrl,
    backLabel,
    previewUrl,
    theme,
    aiEditsUrl,
    revisionsUrl,
    saveLabel = 'Save draft',
    onNavigate,
    onSave,
    isSaving,
    status,
}: Props) {
    const [tool, setTool] = useState<(typeof rail)[number]['name']>('Layers');
    const [device, setDevice] =
        useState<(typeof devices)[number]['name']>('Desktop');
    const [panel, setPanel] = useState<'tools' | 'canvas' | 'inspector'>(
        'canvas',
    );
    const [inspectorTab, setInspectorTab] = useState<InspectorTab>('Content');
    const toolHeading = useRef<HTMLHeadingElement>(null);
    const inspectorHeading = useRef<HTMLHeadingElement>(null);
    const inspectorToggle = useRef<HTMLButtonElement>(null);
    const {
        appState,
        selectedItem,
        config,
        dispatch,
        getSelectorForId,
        history,
    } = usePuck();
    const previewing = appState.ui.previewMode === 'interactive';
    const emptyDraft = !previewing && appState.data.content.length === 0;
    const selection =
        selectedItem &&
        (config.components[selectedItem.type]?.label ?? selectedItem.type);

    function appendSection(componentType: string) {
        dispatch({
            type: 'insert',
            componentType,
            destinationIndex: appState.data.content.length,
            destinationZone: 'root:default-zone',
        });
        setPanel('canvas');
    }

    function togglePreview() {
        dispatch({
            type: 'setUi',
            ui: { previewMode: previewing ? 'edit' : 'interactive' },
        });
        setPanel('canvas');
    }

    function openBlockInspector(contentBlockId?: string) {
        if (contentBlockId) {
            const itemSelector = getSelectorForId(contentBlockId);
            if (!itemSelector) {
                return;
            }
            dispatch({ type: 'setUi', ui: { itemSelector } });
            setInspectorTab('Content');
        }
        setPanel('inspector');
        requestAnimationFrame(() => inspectorHeading.current?.focus());
    }

    return (
        <div
            className="editor-workspace"
            data-panel={panel}
            data-preview={previewing}
        >
            <header className="editor-top">
                <div className="editor-identity">
                    <Link
                        href={backUrl}
                        onBefore={onNavigate}
                        aria-label={backLabel}
                        title={backLabel}
                        className="editor-icon"
                    >
                        <ArrowLeft size={17} />
                    </Link>
                    <div className="min-w-0">
                        <p className="editor-project" title={workspaceName}>
                            {workspaceName}
                        </p>
                        <h1 className="editor-title" title={title}>
                            {title}
                        </h1>
                    </div>
                </div>
                <div className="editor-actions">
                    <p role="status" className="editor-status">
                        {status}
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={togglePreview}
                        aria-pressed={previewing}
                    >
                        <Eye />
                        {previewing ? 'Edit canvas' : 'Preview'}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        onClick={onSave}
                        disabled={isSaving}
                        className="editor-save"
                    >
                        <Check />
                        {saveLabel}
                    </Button>
                </div>
            </header>
            <div className="editor-toolbar">
                <div className="editor-context">
                    <button
                        type="button"
                        className="editor-icon editor-mobile-toggle"
                        aria-label="Toggle page tools"
                        aria-pressed={panel === 'tools'}
                        onClick={() =>
                            setPanel(panel === 'tools' ? 'canvas' : 'tools')
                        }
                    >
                        <PanelLeft size={16} />
                    </button>
                    <FileText size={15} className="editor-context-icon" />
                    <span className="truncate">{editorLabel}</span>
                </div>
                <div
                    className="editor-devices"
                    role="group"
                    aria-label="Canvas viewport"
                >
                    {devices.map(({ name, icon: Icon }) => (
                        <button
                            type="button"
                            key={name}
                            aria-label={name}
                            aria-pressed={device === name}
                            title={name}
                            onClick={() => {
                                setDevice(name);
                                setPanel('canvas');
                            }}
                        >
                            <Icon size={15} />
                            <span>{name}</span>
                        </button>
                    ))}
                </div>
                <div className="editor-utilities">
                    {aiEditsUrl && (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={aiEditsUrl}
                                onBefore={onNavigate}
                                aria-label="AI edits"
                                title="AI edits"
                            >
                                <Sparkles />
                                <span className="hidden sm:inline">
                                    AI edits
                                </span>
                            </Link>
                        </Button>
                    )}
                    {revisionsUrl && (
                        <Link
                            href={revisionsUrl}
                            onBefore={onNavigate}
                            className="editor-icon"
                            aria-label="Revision history"
                            title="Revision history"
                        >
                            <History size={16} />
                        </Link>
                    )}
                    {previewUrl && (
                        <a
                            href={previewUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="editor-icon"
                            aria-label="Open saved preview"
                            title="Open saved preview"
                        >
                            <ArrowUpRight size={16} />
                        </a>
                    )}
                    <button
                        type="button"
                        className="editor-icon editor-history"
                        aria-label="Undo"
                        title="Undo"
                        disabled={!history.hasPast || previewing}
                        onClick={history.back}
                    >
                        <Undo2 size={16} />
                    </button>
                    <button
                        type="button"
                        className="editor-icon editor-history"
                        aria-label="Redo"
                        title="Redo"
                        disabled={!history.hasFuture || previewing}
                        onClick={history.forward}
                    >
                        <Redo2 size={16} />
                    </button>
                    <button
                        ref={inspectorToggle}
                        type="button"
                        className="editor-icon editor-mobile-toggle"
                        aria-label="Toggle inspector"
                        aria-pressed={panel === 'inspector'}
                        onClick={() =>
                            setPanel(
                                panel === 'inspector' ? 'canvas' : 'inspector',
                            )
                        }
                    >
                        <SlidersHorizontal size={16} />
                    </button>
                </div>
            </div>

            <div className="editor-body">
                <aside
                    className="editor-sidebar"
                    aria-label="Page editing tools"
                >
                    <nav className="editor-rail" aria-label="Page tools">
                        {rail.map(({ name, icon: Icon }) => (
                            <button
                                type="button"
                                key={name}
                                aria-pressed={tool === name}
                                onClick={() => setTool(name)}
                            >
                                <Icon size={18} />
                                {name}
                            </button>
                        ))}
                    </nav>
                    <section
                        className="editor-tool-panel"
                        aria-labelledby="editor-tool-title"
                    >
                        <div className="editor-panel-header">
                            <h2
                                id="editor-tool-title"
                                ref={toolHeading}
                                tabIndex={-1}
                            >
                                {tool === 'Add'
                                    ? 'Add blocks'
                                    : tool === 'Pages'
                                      ? 'Switch page'
                                      : tool}
                            </h2>
                        </div>
                        {tool === 'Pages' && (
                            <PageNavigation
                                pages={pages}
                                onNavigate={onNavigate}
                            />
                        )}
                        {tool === 'Layers' &&
                            (emptyDraft ? (
                                <p className="editor-placeholder">
                                    Page blocks will appear here as you add
                                    them.
                                </p>
                            ) : (
                                <Puck.Outline />
                            ))}
                        {tool === 'Add' && (
                            <>
                                <div className="editor-draggable-blocks">
                                    <Puck.Components />
                                </div>
                                <ul className="editor-tap-blocks">
                                    {Object.entries(config.components).map(
                                        ([type, component]) => (
                                            <li key={type}>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        appendSection(type)
                                                    }
                                                >
                                                    <Plus size={16} />{' '}
                                                    {component.label ?? type}
                                                </button>
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </>
                        )}
                    </section>
                </aside>

                <main className="editor-canvas" aria-label="Page canvas">
                    <div
                        className="editor-artboard"
                        data-device={device}
                        data-empty={emptyDraft}
                    >
                        {emptyDraft && (
                            <div className="grid justify-items-center gap-3 border-b bg-background p-6 text-center">
                                <p className="font-medium">
                                    Start with your first block
                                </p>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => {
                                        setTool('Add');
                                        setPanel('tools');
                                        requestAnimationFrame(() =>
                                            toolHeading.current?.focus(),
                                        );
                                    }}
                                >
                                    <Plus aria-hidden="true" />
                                    Add blocks
                                </Button>
                            </div>
                        )}
                        <PreviewScreen.Provider
                            value={
                                devices.find(({ name }) => name === device)
                                    ?.key ?? null
                            }
                        >
                            <OpenBlockInspector.Provider
                                value={openBlockInspector}
                            >
                                <Puck.Preview />
                            </OpenBlockInspector.Provider>
                        </PreviewScreen.Provider>
                    </div>
                </main>

                <aside
                    className="editor-inspector"
                    aria-label="Section inspector"
                >
                    <div className="editor-panel-header editor-inspector-header">
                        <SlidersHorizontal size={17} />
                        <div>
                            <p>Inspector</p>
                            <h2 ref={inspectorHeading} tabIndex={-1}>
                                {selection || 'Page content'}
                            </h2>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="editor-inspector-close"
                            aria-label="Close inspector"
                            onClick={() => {
                                setPanel('canvas');
                                inspectorToggle.current?.focus();
                            }}
                        >
                            <X aria-hidden="true" />
                            Close
                        </Button>
                    </div>
                    <BlockInspector
                        theme={theme}
                        tab={inspectorTab}
                        onTabChange={setInspectorTab}
                    />
                </aside>
            </div>
        </div>
    );
}

function PageNavigation({
    pages,
    onNavigate,
}: {
    pages: EditorPage[];
    onNavigate: () => boolean;
}) {
    const [query, setQuery] = useState('');
    const normalized = query.trim().toLowerCase();
    const visible = pages.filter(
        ({ title, slug }) =>
            title.toLowerCase().includes(normalized) ||
            slug.toLowerCase().includes(normalized),
    );

    return (
        <nav className="editor-pages" aria-label="Pages">
            <label className="editor-search">
                <Search size={14} aria-hidden />
                <input
                    type="search"
                    value={query}
                    placeholder="Find a page…"
                    aria-label="Find a page"
                    onChange={(event) => setQuery(event.target.value)}
                />
            </label>
            {visible.length === 0 ? (
                <p className="editor-placeholder">No matching pages.</p>
            ) : (
                <ul>
                    {visible.map(({ title, slug, href, current }) => (
                        <li key={href}>
                            <Link
                                href={href}
                                onBefore={onNavigate}
                                aria-current={current ? 'page' : undefined}
                            >
                                <FileText size={15} aria-hidden />
                                <span>
                                    <strong>{title}</strong>
                                    <small>/{slug}</small>
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </nav>
    );
}
