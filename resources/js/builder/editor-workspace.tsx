import { Link } from '@inertiajs/react';
import { Puck, usePuck } from '@puckeditor/core';
import {
    ArrowLeft,
    ArrowUpRight,
    Check,
    CloudUpload,
    Eye,
    FileText,
    FolderOpen,
    History,
    Languages,
    Layers3,
    Monitor,
    PanelLeft,
    PanelsTopLeft,
    Plus,
    Redo2,
    Search,
    SlidersHorizontal,
    Smartphone,
    Sparkles,
    Tablet,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import './editor-workspace.css';

export type EditorPage = {
    title: string;
    slug: string;
    href: string;
    current: boolean;
};

type Props = {
    title: string;
    workspaceName: string;
    pages: EditorPage[];
    backUrl: string;
    backLabel: string;
    previewUrl?: string;
    mediaUrl: string;
    themeUrl: string;
    publishingUrl: string;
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
    { name: 'Assets', icon: FolderOpen },
    { name: 'Theme', icon: SlidersHorizontal },
    { name: 'Languages', icon: Languages },
] as const;

const devices = [
    { name: 'Desktop', icon: Monitor },
    { name: 'Tablet', icon: Tablet },
    { name: 'Phone', icon: Smartphone },
] as const;

export function EditorWorkspace({
    title,
    workspaceName,
    pages,
    backUrl,
    backLabel,
    previewUrl,
    mediaUrl,
    themeUrl,
    publishingUrl,
    aiEditsUrl,
    revisionsUrl,
    saveLabel = 'Save draft',
    onNavigate,
    onSave,
    isSaving,
    status,
}: Props) {
    const [tool, setTool] = useState<(typeof rail)[number]['name']>('Pages');
    const [device, setDevice] =
        useState<(typeof devices)[number]['name']>('Desktop');
    const [panel, setPanel] = useState<'tools' | 'canvas' | 'inspector'>(
        'canvas',
    );
    const { appState, selectedItem, config, dispatch, history } = usePuck();
    const previewing = appState.ui.previewMode === 'interactive';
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
                    <span className="editor-brand">
                        <PanelsTopLeft size={17} /> Arcane Sites
                    </span>
                    <span className="editor-project" title={workspaceName}>
                        {workspaceName}
                    </span>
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
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="editor-export"
                        disabled
                        title="Export is coming later"
                    >
                        <ArrowUpRight />
                        Export <span className="editor-soon">Soon</span>
                    </Button>
                    <Button
                        asChild
                        size="sm"
                        variant="outline"
                        className="editor-publish"
                    >
                        <Link href={publishingUrl} onBefore={onNavigate}>
                            <CloudUpload />
                            Publishing
                        </Link>
                    </Button>
                </div>
            </header>
            <div className="editor-toolbar">
                <div className="editor-context">
                    <button
                        type="button"
                        className="editor-icon editor-mobile-toggle"
                        aria-label="Toggle tools"
                        aria-pressed={panel === 'tools'}
                        onClick={() =>
                            setPanel(panel === 'tools' ? 'canvas' : 'tools')
                        }
                    >
                        <PanelLeft size={16} />
                    </button>
                    <FileText size={15} className="editor-context-icon" />
                    <span className="editor-title" title={title}>
                        {title}
                    </span>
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
                <aside className="editor-sidebar" aria-label="Builder tools">
                    <nav className="editor-rail" aria-label="Workspace tools">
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
                            <p>Workspace</p>
                            <h2 id="editor-tool-title">
                                {tool === 'Add' ? 'Add blocks' : tool}
                            </h2>
                        </div>
                        {tool === 'Pages' && (
                            <PageNavigation
                                pages={pages}
                                onNavigate={onNavigate}
                            />
                        )}
                        {tool === 'Layers' && <Puck.Outline />}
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
                        {tool === 'Assets' && (
                            <div className="space-y-3 p-4 text-sm">
                                <p>
                                    Upload images, then select them in any block
                                    with a library image field.
                                </p>
                                <Button asChild variant="outline" size="sm">
                                    <Link href={mediaUrl} onBefore={onNavigate}>
                                        Media library
                                    </Link>
                                </Button>
                            </div>
                        )}
                        {tool === 'Theme' && (
                            <div className="space-y-3 p-4 text-sm">
                                <p>
                                    Choose the colors and fonts shared by every
                                    page.
                                </p>
                                <Button asChild variant="outline" size="sm">
                                    <Link href={themeUrl} onBefore={onNavigate}>
                                        Edit site theme
                                    </Link>
                                </Button>
                            </div>
                        )}
                        {tool === 'Languages' && (
                            <p className="editor-placeholder">
                                Page translations{' '}
                                <span className="editor-soon">Soon</span>
                            </p>
                        )}
                    </section>
                </aside>

                <main className="editor-canvas" aria-label="Page canvas">
                    <div className="editor-artboard" data-device={device}>
                        <Puck.Preview />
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
                            <h2>{selection || 'Page content'}</h2>
                        </div>
                    </div>
                    <div className="editor-inspector-tabs">
                        <span>Content</span>
                        <button
                            type="button"
                            disabled
                            title="Style controls are coming later"
                        >
                            Style <span className="editor-soon">Soon</span>
                        </button>
                        <button
                            type="button"
                            disabled
                            title="Section settings are coming later"
                        >
                            Settings <span className="editor-soon">Soon</span>
                        </button>
                    </div>
                    {selection ? (
                        <Puck.Fields />
                    ) : (
                        <p className="editor-placeholder">
                            Select a section on the canvas or in Layers to edit
                            its content.
                        </p>
                    )}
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
